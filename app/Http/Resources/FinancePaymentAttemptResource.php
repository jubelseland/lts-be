<?php

namespace App\Http\Resources;

use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FinancePaymentAttempt */
class FinancePaymentAttemptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'finance_bill_id' => (string) $this->finance_bill_id,
            'provider' => $this->provider,
            'channel' => $this->channel,
            'external_reference' => $this->external_reference,
            'idempotency_key' => $this->idempotency_key,
            'amount' => (float) $this->amount,
            'status' => StudentValueLabel::status($this->status),
            'status_code' => $this->status,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'payment_id' => $this->relationLoaded('payment') && $this->getRelation('payment') instanceof FinancePayment ? $this->getRelation('payment')->id : null,
        ];
    }
}
