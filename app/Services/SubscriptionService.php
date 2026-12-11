<?php

namespace App\Services;

use App\Enums\BillingCycle;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SubscriptionService
{
    private const array SNAPSHOT_FIELDS = ['plan_id', 'billing_cycle', 'month_count', 'period_starts_on', 'active_until', 'trial_ends_on'];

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
            ->get();
    }

    /**
     * Subscribe a new SSB. A plan with trial days starts the trial today; without one the SSB has no
     * active period until its first invoice is paid.
     */
    public function start(Tenant $tenant, SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount = 1): TenantSubscription
    {
        $trialEndsOn = $plan->trial_days > 0 ? $this->today()->addDays($plan->trial_days - 1) : null;

        $subscription = $this->create($tenant, $plan, $cycle, $monthCount, $trialEndsOn, $trialEndsOn, 'started', null);
        app(SubscriptionInvoiceService::class)->issueRenewalIfDue($subscription);

        return $subscription;
    }

    /** Give a plan to an SSB that has none. An end date grants that time free of charge. */
    public function assign(
        Tenant $tenant,
        SubscriptionPlan $plan,
        BillingCycle $cycle,
        int $monthCount,
        ?CarbonImmutable $activeUntil,
        PlatformUser $actor,
    ): TenantSubscription {
        if ($activeUntil !== null) {
            $this->assertNotInThePast($activeUntil);
        } elseif ($plan->price($cycle, $monthCount) < 1) {
            throw ValidationException::withMessages(['active_until' => 'Paket ini belum berharga. Isi harga paket atau beri tanggal masa aktif.']);
        }

        return DB::transaction(function () use ($tenant, $plan, $cycle, $monthCount, $activeUntil, $actor): TenantSubscription {
            $subscription = $this->create($tenant, $plan, $cycle, $monthCount, $activeUntil, null, 'assigned', $actor);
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
                $value instanceof BillingCycle => $value->value,
                default => $value,
            };
        }

        return $snapshot;
    }

    private function create(
        Tenant $tenant,
        SubscriptionPlan $plan,
        BillingCycle $cycle,
        int $monthCount,
        ?CarbonImmutable $activeUntil,
        ?CarbonImmutable $trialEndsOn,
        string $action,
        ?PlatformUser $actor,
    ): TenantSubscription {
        $months = $cycle->months($monthCount);

        return DB::transaction(function () use ($tenant, $plan, $cycle, $months, $activeUntil, $trialEndsOn, $action, $actor): TenantSubscription {
            Tenant::query()->whereKey($tenant->getKey())->lockForUpdate()->firstOrFail();

            if (TenantSubscription::query()->where('tenant_id', $tenant->getKey())->exists()) {
                throw ValidationException::withMessages(['tenant_id' => 'SSB ini sudah memiliki langganan.']);
            }

            $subscription = TenantSubscription::query()->create([
                'tenant_id' => $tenant->getKey(),
                'plan_id' => $plan->getKey(),
                'billing_cycle' => $cycle,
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

    private function assertNotInThePast(CarbonImmutable $activeUntil): void
    {
        if ($activeUntil->toDateString() < $this->today()->toDateString()) {
            throw ValidationException::withMessages(['active_until' => 'Tanggal masa aktif tidak boleh sudah lewat.']);
        }
    }
}
