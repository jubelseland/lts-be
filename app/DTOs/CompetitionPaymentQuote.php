<?php

namespace App\DTOs;

use App\Models\PaymentFeePolicy;

final readonly class CompetitionPaymentQuote
{
    public function __construct(
        public PaymentFeePolicy $policy,
        public PaymentFeeBreakdown $breakdown,
    ) {}

    /** @return array<string, int|string|null> */
    public function toPaymentAttributes(): array
    {
        return [
            'payer_fee_amount' => $this->breakdown->payerFeeAmount,
            'mdr_amount' => $this->breakdown->mdrAmount,
            'platform_fee_amount' => $this->breakdown->platformFeeAmount,
            'receiver_net_amount' => $this->breakdown->receiverNetAmount,
            'mdr_basis_points' => $this->breakdown->mdrBasisPoints,
            'payer_share_basis_points' => $this->breakdown->payerShareBasisPoints,
            'payment_fee_policy_id' => $this->policy->exists ? (string) $this->policy->getKey() : null,
            'payment_fee_policy_version' => $this->policy->exists ? $this->policy->version : null,
        ];
    }
}
