<?php

namespace App\Services;

use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SubscriptionService
{
    private const array SNAPSHOT_FIELDS = ['plan_id', 'month_count', 'period_starts_on', 'active_until', 'trial_ends_on', 'next_plan_id', 'next_month_count', 'paid_changes'];

    private const array NO_SCHEDULED_CHANGE = ['next_plan_id' => null, 'next_month_count' => null];

    public function __construct(private readonly SubscriptionCalculator $calculator) {}

    /** The calendar date every subscription rule is measured against. */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(TenantTimezone::DEFAULT)->toDateString());
    }

    /**
     * Plans a new SSB can choose on the signup page. Empty outside SaaS mode, which hides the choice.
     *
     * @return Collection<int, SubscriptionPlan>
     */
    public function signupPlans(): Collection
    {
        if (! app(DeploymentModePolicy::class)->subscriptionBillingEnabled()) {
            return new Collection;
        }

        return SubscriptionPlan::query()
            ->where('is_active', true)
            ->where('is_public', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (SubscriptionPlan $plan): bool => $plan->cycles !== [])
            ->values();
    }

    /**
     * Subscribe a new SSB. A plan with trial days starts the trial today; without one the SSB has no
     * active period until its first invoice is paid.
     */
    public function start(Tenant $tenant, SubscriptionPlan $plan, int $months): TenantSubscription
    {
        $trialEndsOn = $plan->trial_days > 0 ? $this->today()->addDays($plan->trial_days - 1) : null;

        $subscription = $this->create($tenant, $plan, $months, $trialEndsOn, $trialEndsOn, 'started', null);
        app(SubscriptionInvoiceService::class)->issueRenewalIfDue($subscription);

        return $subscription;
    }

    /** Give a plan to an SSB that has none. An end date grants that time free of charge. */
    public function assign(
        Tenant $tenant,
        SubscriptionPlan $plan,
        int $months,
        ?CarbonImmutable $activeUntil,
        PlatformUser $actor,
    ): TenantSubscription {
        if ($activeUntil !== null) {
            $this->assertNotInThePast($activeUntil);
        } elseif ($plan->price($months) < 1) {
            throw ValidationException::withMessages(['active_until' => 'Paket ini belum berharga. Isi harga paket atau beri tanggal masa aktif.']);
        }

        return DB::transaction(function () use ($tenant, $plan, $months, $activeUntil, $actor): TenantSubscription {
            $subscription = $this->create($tenant, $plan, $months, $activeUntil, null, 'assigned', $actor);
            app(SubscriptionInvoiceService::class)->issueRenewalIfDue($subscription);

            return $subscription;
        });
    }

    /** Move the end of a trial or paid period further out. */
    public function extend(TenantSubscription $subscription, CarbonImmutable $activeUntil, PlatformUser $actor): TenantSubscription
    {
        $this->assertNotInThePast($activeUntil);

        return DB::transaction(function () use ($subscription, $activeUntil, $actor): TenantSubscription {
            $locked = TenantSubscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->active_until !== null && $activeUntil->toDateString() <= $locked->active_until->toDateString()) {
                throw ValidationException::withMessages(['active_until' => 'Tanggal baru harus setelah akhir masa aktif sekarang.']);
            }

            $before = $this->snapshot($locked);
            $isTrial = $locked->trial_ends_on !== null && $locked->trial_ends_on->toDateString() === $locked->active_until?->toDateString();

            $locked->fill([
                'period_starts_on' => $locked->period_starts_on ?? $this->today(),
                'active_until' => $activeUntil,
                'trial_ends_on' => $isTrial ? $activeUntil : $locked->trial_ends_on,
            ])->save();

            SubscriptionInvoice::query()->unsettled()->where('tenant_id', $locked->tenant_id)->update(['due_on' => $activeUntil->toDateString()]);
            $this->record($locked, 'extended', $before, $actor);

            return $locked;
        });
    }

    /**
     * Move to a plan or cycle paid ahead once its period has begun. Does nothing, and queries nothing,
     * while there is none due.
     */
    public function applyDueChanges(TenantSubscription $subscription): TenantSubscription
    {
        $today = $this->today()->toDateString();
        $isDue = fn (array $change): bool => $change['starts_on'] <= $today;

        if (collect($subscription->paid_changes)->contains($isDue) === false) {
            return $subscription;
        }

        DB::transaction(function () use ($subscription, $isDue): void {
            $locked = TenantSubscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();
            [$due, $waiting] = collect($locked->paid_changes)->partition($isDue);

            if ($due->isNotEmpty()) {
                $before = $this->snapshot($locked);
                $locked->fill([
                    'plan_id' => $due->last()['plan_id'],
                    'month_count' => $due->last()['month_count'],
                    'paid_changes' => $waiting->isEmpty() ? null : $waiting->values()->all(),
                ])->save();
                $this->record($locked, 'change_applied', $before, null);
            }

            $subscription->setRawAttributes($locked->getAttributes(), true);
        });

        return $subscription->load(['plan', 'nextPlan']);
    }

    /**
     * Change the plan or cycle of a running subscription. A higher price per month is an upgrade: it is billed now,
     * takes effect once paid, and its invoice is returned. Anything else is billed on the next invoice and
     * starts with that period, and choosing the plan and cycle already paid for drops a waiting change.
     */
    public function changePlan(
        TenantSubscription $subscription,
        SubscriptionPlan $plan,
        int $months,
        User | PlatformUser $actor,
    ): ?SubscriptionInvoice {
        if ($actor instanceof User && ($actor->tenant_id !== $subscription->tenant_id || ! $actor->hasRole('admin'))) {
            throw new AuthorizationException('Hanya admin SSB yang dapat mengganti paket.');
        }

        $this->assertCycleLength($months);

        return DB::transaction(function () use ($subscription, $plan, $months, $actor): ?SubscriptionInvoice {
            // Locks the invoice before the subscription, the same order a payment approval uses.
            SubscriptionInvoice::query()->unsettled()->where('tenant_id', $subscription->tenant_id)->lockForUpdate()->first();
            $locked = $this->applyDueChanges(
                TenantSubscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail(),
            );
            $paid = $locked->paidPlan();
            $keeps = $plan->is($paid) && $months === $locked->paidMonthCount();

            if (! $plan->is($locked->plan) && ! $plan->is($paid) && (! $plan->is_active || ($actor instanceof User && ! $plan->is_public))) {
                throw ValidationException::withMessages(['plan_id' => 'Paket ini tidak sedang ditawarkan.']);
            }

            if (! $keeps && $plan->price($months) < 1) {
                throw ValidationException::withMessages(['plan_id' => "Paket ini belum berharga untuk siklus {$months} bulan."]);
            }

            if ($keeps && $locked->next_plan_id !== null && $plan->cycles !== [] && ! $plan->offers($months)) {
                throw ValidationException::withMessages(['month_count' => "Siklus {$months} bulan sudah tidak ditawarkan. Pilih siklus lain."]);
            }

            $before = $this->snapshot($locked);
            $invoices = app(SubscriptionInvoiceService::class);

            if ($plan->isPricierThan($locked->plan)) {
                $invoice = $invoices->issueUpgrade($locked, $plan, $months);
                $locked->update(self::NO_SCHEDULED_CHANGE);
                $this->record($locked, 'upgrade_requested', $before, $actor);

                return $invoice;
            }

            $locked->update($keeps ? self::NO_SCHEDULED_CHANGE : ['next_plan_id' => $plan->getKey(), 'next_month_count' => $months]);
            $this->record($locked, 'change_scheduled', $before, $actor);
            $invoices->reissueOpen($locked);

            return null;
        });
    }

    /**
     * Paid days of the running period that are still unused, today included, and the length of that
     * period. Free days that come before it are not counted here.
     *
     * @return array{int, int}
     */
    public function unusedPeriod(TenantSubscription $subscription): array
    {
        $today = $this->today();
        $activeUntil = $subscription->active_until;
        $periodStart = $subscription->period_starts_on;

        $from = $periodStart !== null && $periodStart->toDateString() > $today->toDateString() ? $periodStart : $today;
        $remaining = $activeUntil !== null && $activeUntil->toDateString() >= $from->toDateString()
            ? $this->calculator->days($from, $activeUntil)
            : 0;
        $total = $activeUntil !== null && $periodStart !== null ? $this->calculator->days($periodStart, $activeUntil) : 0;

        return [$remaining, $total];
    }

    /**
     * Extra days an upgrade earns for what is left of the running period. A trial, and free days before a
     * paid period, carry over day for day.
     */
    public function upgradeBonusDays(TenantSubscription $subscription, int $newPrice, int $newPeriodDays): int
    {
        [$remaining, $total] = $this->unusedPeriod($subscription);

        if ($remaining === 0) {
            return 0;
        }

        if ($subscription->trial_ends_on !== null) {
            return $remaining;
        }

        $today = $this->today();
        $periodStart = $subscription->period_starts_on;
        $freeDays = $periodStart !== null && $periodStart->toDateString() > $today->toDateString()
            ? $this->calculator->days($today, $periodStart) - 1
            : 0;

        return $freeDays + $this->calculator->bonusDays($subscription->period_value, $total, $remaining, $newPrice, $newPeriodDays);
    }

    /** What the bonus would be if the upgrade were approved today. */
    public function estimatedBonusDays(TenantSubscription $subscription, SubscriptionPlan $plan, int $months): int
    {
        $today = $this->today();

        return $this->upgradeBonusDays(
            $subscription,
            $plan->price($months),
            $this->calculator->days($today, $this->calculator->periodEnd($today, $months)),
        );
    }

    /** @param array<string, mixed>|null $before */
    public function record(TenantSubscription $subscription, string $action, ?array $before, ?Model $actor): void
    {
        $subscription->histories()->create([
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor === null ? null : (string) $actor->getKey(),
            'action' => $action,
            'before' => $before,
            'after' => $this->snapshot($subscription),
        ]);
    }

    /** @return array<string, mixed> */
    public function snapshot(TenantSubscription $subscription): array
    {
        $snapshot = [];

        foreach (self::SNAPSHOT_FIELDS as $field) {
            $value = $subscription->getAttribute($field);

            $snapshot[$field] = match (true) {
                $value instanceof CarbonImmutable => $value->toDateString(),
                default => $value,
            };
        }

        return $snapshot;
    }

    private function create(
        Tenant $tenant,
        SubscriptionPlan $plan,
        int $months,
        ?CarbonImmutable $activeUntil,
        ?CarbonImmutable $trialEndsOn,
        string $action,
        ?PlatformUser $actor,
    ): TenantSubscription {
        $this->assertCycleLength($months);

        return DB::transaction(function () use ($tenant, $plan, $months, $activeUntil, $trialEndsOn, $action, $actor): TenantSubscription {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (TenantSubscription::query()->where('tenant_id', $tenant->getKey())->exists()) {
                throw ValidationException::withMessages(['tenant_id' => 'SSB ini sudah memiliki langganan.']);
            }

            $subscription = TenantSubscription::query()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_id' => $plan->getKey(),
                'month_count' => $months,
                'period_starts_on' => $activeUntil === null ? null : $this->today(),
                'active_until' => $activeUntil,
                'period_value' => 0,
                'trial_ends_on' => $trialEndsOn,
            ]);

            $this->record($subscription, $action, null, $actor);
            $tenant->setRelation('subscription', $subscription);

            return $subscription;
        });
    }

    private function assertCycleLength(int $months): void
    {
        if ($months < 1 || $months > SubscriptionPlan::MAX_CYCLE_MONTHS) {
            throw ValidationException::withMessages(['month_count' => 'Siklus harus antara 1 dan ' . SubscriptionPlan::MAX_CYCLE_MONTHS . ' bulan.']);
        }
    }

    private function assertNotInThePast(CarbonImmutable $activeUntil): void
    {
        if ($activeUntil->toDateString() < $this->today()->toDateString()) {
            throw ValidationException::withMessages(['active_until' => 'Tanggal masa aktif tidak boleh sudah lewat.']);
        }
    }
}
