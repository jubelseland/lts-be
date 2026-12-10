<?php

namespace App\DTOs;

use App\Enums\PlatformFeeMode;

final readonly class PaymentFeeBreakdown
{
    public function __construct(
        public int $principalAmount,
        public int $grossAmount,
        public PlatformFeeMode $platformFeeMode,
        public int $platformFeeConfiguredValue,
        public int $platformFeeAmount,
        public int $mdrBasisPoints,
        public int $mdrAmount,
        public int $payerShareBasisPoints,
        public int $payerFeeAmount,
        public int $receiverBurdenAmount,
        public int $receiverNetAmount,
    ) {}

    public function totalCostAmount(): int
    {
        return $this->platformFeeAmount + $this->mdrAmount;
    }

    /** @return array<string, int|string> */
    public function toArray(): array
    {
        return [
            'principal_amount' => $this->principalAmount,
            'gross_amount' => $this->grossAmount,
            'platform_fee_mode' => $this->platformFeeMode->value,
            'platform_fee_configured_value' => $this->platformFeeConfiguredValue,
            'platform_fee_amount' => $this->platformFeeAmount,
            'mdr_basis_points' => $this->mdrBasisPoints,
            'mdr_amount' => $this->mdrAmount,
            'payer_share_basis_points' => $this->payerShareBasisPoints,
            'payer_fee_amount' => $this->payerFeeAmount,
            'receiver_burden_amount' => $this->receiverBurdenAmount,
            'receiver_net_amount' => $this->receiverNetAmount,
        ];
    }
}
