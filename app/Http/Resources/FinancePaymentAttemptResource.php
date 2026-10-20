<?php

namespace App\Http\Resources;

use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FinancePaymentAttempt */
class FinancePaymentAttemptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $bill = $this->relationLoaded('financeBill') ? $this->getRelation('financeBill') : null;
        $paymentMethod = $this->relationLoaded('paymentMethod') ? $this->getRelation('paymentMethod') : null;

        return [
            'id' => (string) $this->id,
            'finance_bill_id' => (string) $this->finance_bill_id,
            'invoice_number' => $bill instanceof FinanceBill ? $bill->invoice_number : null,
            'provider' => $this->provider,
            'payment_method_id' => (string) $this->payment_method_id,
            'payment_method' => $paymentMethod instanceof PaymentMethod ? [
                'id' => (string) $paymentMethod->id,
                'code' => $paymentMethod->code,
                'name' => $paymentMethod->name,
            ] : null,
            'external_reference' => $this->external_reference,
            'amount' => (float) $this->amount,
            'status' => StudentValueLabel::status($this->status),
            'status_code' => $this->status,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'payment_id' => $this->relationLoaded('payment') && $this->getRelation('payment') instanceof FinancePayment ? $this->getRelation('payment')->id : null,
        ];
    }
}
