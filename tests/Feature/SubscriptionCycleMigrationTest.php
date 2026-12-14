<?php

use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use Illuminate\Support\Facades\DB;

it('turns the old monthly and yearly prices into cycles without losing a chosen month count', function (): void {
    $migration = require database_path('migrations/2026_12_11_140000_replace_monthly_yearly_with_plan_cycles.php');
    $subscription = TenantSubscription::factory()->create(['month_count' => 3]);
    $planId = $subscription->plan_id;

    $migration->down();
    DB::table('subscription_plans')->where('id', $planId)->update(['monthly_price' => 500_000, 'yearly_price' => 1_500_000]);
    $migration->up();

    expect(SubscriptionPlan::query()->findOrFail($planId)->priceList())->toBe([1 => 500_000, 3 => 1_500_000, 12 => 1_500_000])
        ->and(SubscriptionPlan::query()->where('name', 'Basic')->firstOrFail()->cycles)->toBe([]);
});
