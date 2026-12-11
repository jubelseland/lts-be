<?php

namespace Database\Factories;

use App\Enums\BillingCycle;
use App\Enums\SubscriptionFeature;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use App\Support\TenantTimezone;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubscriptionInvoice>
 */
class SubscriptionInvoiceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'number' => 'INV-SUB-' . now()->format('Ym') . '-' . Str::upper(Str::random(6)),
            'subscription_id' => TenantSubscription::factory(),
            'tenant_id' => fn (array $attributes): string => TenantSubscription::query()->findOrFail($attributes['subscription_id'])->tenant_id,
            'plan_id' => SubscriptionPlan::factory(),
            'type' => SubscriptionInvoiceType::Renewal,
            'status' => SubscriptionInvoiceStatus::Open,
            'plan_name' => 'Paket Uji',
            'plan_features' => array_column(SubscriptionFeature::cases(), 'value'),
            'billing_cycle' => BillingCycle::Monthly,
            'month_count' => 1,
            'price_amount' => 100_000,
            'mdr_basis_points' => 70,
            'payer_share_basis_points' => 0,
            'payer_fee_amount' => 0,
            'total_amount' => 100_000,
            'due_on' => now(TenantTimezone::DEFAULT)->toDateString(),
        ];
    }
}
