<?php

namespace App\Services;

use App\Enums\SubscriptionFeature;
use App\Enums\SubscriptionState;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPaymentProof;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * What an SSB may use right now. Everything is worked out from the subscription on each call, so an
 * approved payment opens access at once. An SSB without a subscription, and every SSB on a dedicated
 * deployment, is unmanaged: nothing is locked and every module is open. An SSB that cannot be billed,
 * because its plan has no price, stays active.
 */
final class SubscriptionAccess
{
    public function __construct(
        private readonly DeploymentModePolicy $modes,
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionInvoiceService $invoices,
    ) {}

    public function state(Tenant $tenant): SubscriptionState
    {
        $subscription = $this->managed($tenant);

        if ($subscription === null) {
            return SubscriptionState::Unmanaged;
        }

        $activeUntil = $subscription->active_until;
        $isPastEnd = $activeUntil === null || $this->subscriptions->today()->toDateString() > $activeUntil->toDateString();

        if ($isPastEnd) {
            if (! $this->invoices->canBill($subscription)) {
                return SubscriptionState::Active;
            }

            return $this->hasLapsed($activeUntil, $activeUntil === null ? null : $this->pendingProofSentAt($tenant))
                ? SubscriptionState::Locked
                : SubscriptionState::Grace;
        }

        return match (true) {
            $this->daysUntil($activeUntil) <= $this->settings()->subscription_reminder_days => SubscriptionState::Expiring,
            $subscription->trial_ends_on !== null => SubscriptionState::Trial,
            default => SubscriptionState::Active,
        };
    }

    /**
     * Ids of the subscribed SSBs under the names Platform uses for them. "ending" overlaps the others:
     * it is every SSB inside its reminder or grace days.
     *
     * @return array{active: list<string>, trial: list<string>, ending: list<string>, locked: list<string>}
     */
    public function tenantGroups(): array
    {
        $groups = ['active' => [], 'trial' => [], 'ending' => [], 'locked' => []];

        Tenant::query()
            ->whereHas('subscription')
            ->with(['subscription.plan', 'subscription.nextPlan'])
            ->chunkById(200, function (Collection $tenants) use (&$groups): void {
                foreach ($tenants as $tenant) {
                    $state = $this->state($tenant);

                    if ($state === SubscriptionState::Unmanaged) {
                        continue;
                    }

                    $groups[match (true) {
                        $state === SubscriptionState::Locked => 'locked',
                        $tenant->subscription->trial_ends_on !== null => 'trial',
                        default => 'active',
                    }][] = (string) $tenant->getKey();

                    if (in_array($state, [SubscriptionState::Expiring, SubscriptionState::Grace], true)) {
                        $groups['ending'][] = (string) $tenant->getKey();
                    }
                }
            });

        return $groups;
    }

    public function isLocked(Tenant $tenant): bool
    {
        return $this->state($tenant) === SubscriptionState::Locked;
    }

    /** Days from today to the last active day: 0 on that day and after it, null when there is no date. */
    public function daysLeft(Tenant $tenant): ?int
    {
        $activeUntil = $this->managed($tenant)?->active_until;

        return $activeUntil === null ? null : max(0, $this->daysUntil($activeUntil));
    }

    /**
     * The module list is kept on the current request, because a panel page asks about it once for
     * every menu item.
     */
    public function allows(Tenant $tenant, SubscriptionFeature $feature): bool
    {
        $key = 'subscription_features:' . $tenant->getKey();
        $features = request()->attributes->get($key);

        if ($features === null) {
            $features = $this->features($tenant);
            request()->attributes->set($key, $features);
        }

        return in_array($feature->value, $features, true);
    }

    /** @return list<string> Codes of the modules the SSB may use. */
    private function features(Tenant $tenant): array
    {
        $subscription = $this->managed($tenant);
        $features = array_filter(
            SubscriptionFeature::cases(),
            fn (SubscriptionFeature $feature): bool => $subscription === null || $subscription->plan->hasFeature($feature),
        );

        return array_values(array_map(fn (SubscriptionFeature $feature): string => $feature->value, $features));
    }

    /**
     * What the PWA needs to lock screens and hide modules. It carries no amounts, because students and
     * coaches read it too.
     *
     * @return array{managed: bool, state: string, locked: bool, days_left: ?int, active_until: ?string, features: list<string>}
     */
    public function summary(Tenant $tenant): array
    {
        $state = $this->state($tenant);
        $subscription = $this->managed($tenant);

        return [
            'managed' => $subscription !== null,
            'state' => $state->value,
            'locked' => $state === SubscriptionState::Locked,
            'days_left' => $this->daysLeft($tenant),
            'active_until' => $subscription?->active_until?->toDateString(),
            'features' => $this->features($tenant),
        ];
    }

    /**
     * Whether access has ended: today is past the grace days, and no proof was sent before then. A proof
     * sent in time keeps the SSB open however late it is verified.
     */
    public function hasLapsed(?CarbonImmutable $activeUntil, ?CarbonInterface $proofSentAt): bool
    {
        if ($activeUntil === null) {
            return true;
        }

        $lastOpenDay = $activeUntil->addDays($this->settings()->subscription_grace_days)->toDateString();

        if ($this->subscriptions->today()->toDateString() <= $lastOpenDay) {
            return false;
        }

        return $proofSentAt === null
            || CarbonImmutable::instance($proofSentAt)->setTimezone(TenantTimezone::DEFAULT)->toDateString() > $lastOpenDay;
    }

    private function managed(Tenant $tenant): ?TenantSubscription
    {
        $subscription = $this->modes->subscriptionBillingEnabled() ? $tenant->subscription : null;

        return $subscription === null ? null : $this->subscriptions->applyDueChanges($subscription);
    }

    private function pendingProofSentAt(Tenant $tenant): ?CarbonInterface
    {
        return SubscriptionPaymentProof::query()
            ->where('tenant_id', $tenant->getKey())
            ->where('status', SubscriptionPaymentProof::STATUS_PENDING)
            ->oldest()
            ->first()
            ?->created_at;
    }

    private function daysUntil(CarbonImmutable $date): int
    {
        return (int) $this->subscriptions->today()->diffInDays($date, false);
    }

    private function settings(): PlatformSetting
    {
        return PlatformSetting::current() ?? PlatformSetting::query()->findOrFail(1);
    }
}
