<?php

namespace Database\Factories;

use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Models\PaymentFeePolicy;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentFeePolicy>
 */
class PaymentFeePolicyFactory extends Factory
{
    protected $model = PaymentFeePolicy::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'purpose' => PaymentFeePurpose::StudentBill,
            'tenant_id' => Tenant::factory(),
            'platform_fee_mode' => PlatformFeeMode::Fixed,
            'platform_fee_fixed_amount' => 2_000,
            'platform_fee_basis_points' => 0,
            'estimated_mdr_basis_points' => 70,
            'payer_share_basis_points' => 10_000,
            'version' => 1,
        ];
    }

    public function percentageFee(int $basisPoints): static
    {
        return $this->state([
            'platform_fee_mode' => PlatformFeeMode::Percentage,
            'platform_fee_fixed_amount' => 0,
            'platform_fee_basis_points' => $basisPoints,
        ]);
    }

    public function payerShare(int $basisPoints): static
    {
        return $this->state(['payer_share_basis_points' => $basisPoints]);
    }
}
