<?php

namespace Database\Factories;

use App\Enums\SubscriptionInvoiceStatus;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\TenantSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SubscriptionPaymentProof>
 */
class SubscriptionPaymentProofFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'invoice_id' => SubscriptionInvoice::factory()->state(['status' => SubscriptionInvoiceStatus::PendingVerification]),
            'tenant_id' => fn (array $attributes): string => SubscriptionInvoice::query()->findOrFail($attributes['invoice_id'])->tenant_id,
            'proof_path' => 'subscription-payment-proofs/' . Str::uuid() . '.webp',
            'proof_original_name' => 'bukti.jpg',
            'proof_mime_type' => 'image/jpeg',
            'proof_file_size' => 1024,
            'status' => SubscriptionPaymentProof::STATUS_PENDING,
        ];
    }

    /** A pending proof for the next period of the given subscription. */
    public function forRenewal(TenantSubscription $subscription, int $price): static
    {
        return $this->state(fn (): array => [
            'invoice_id' => SubscriptionInvoice::factory()->state([
                'subscription_id' => $subscription->getKey(),
                'plan_id' => $subscription->plan_id,
                'billing_cycle' => $subscription->billing_cycle,
                'month_count' => $subscription->month_count,
                'status' => SubscriptionInvoiceStatus::PendingVerification,
                'price_amount' => $price,
                'total_amount' => $price,
            ]),
        ]);
    }
}
