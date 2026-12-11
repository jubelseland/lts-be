<?php

namespace Database\Factories;

use App\Enums\BillingCycle;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Support\TenantTimezone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantSubscription>
 */
class TenantSubscriptionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $today = now(TenantTimezone::DEFAULT);

        return [
            'tenant_id' => Tenant::factory(),
            'plan_id' => SubscriptionPlan::factory(),
            'billing_cycle' => BillingCycle::Monthly,
            'month_count' => 1,
            'period_starts_on' => $today->toDateString(),
            'active_until' => $today->addDays(29)->toDateString(),
            'period_value' => 100_000,
        ];
    }
}
