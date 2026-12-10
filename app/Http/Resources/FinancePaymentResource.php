<?php

namespace App\Http\Resources;

use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Support\StudentValueLabel;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FinancePayment */
class FinancePaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $attempt = $this->relationLoaded('paymentAttempt') ? $this->getRelation('paymentAttempt') : null;
        $paymentMethod = $attempt instanceof FinancePaymentAttempt && $attempt->relationLoaded('paymentMethod')
            ? $attempt->getRelation('paymentMethod')
            : null;
        $bill = $this->relationLoaded('financeBill') ? $this->getRelation('financeBill') : null;
        $paidAt = $this->getAttribute('paid_at');
        $settledAt = $this->getAttribute('settled_at');

        return [
            'id' => (string) $this->id,
            'finance_bill_id' => (string) $this->finance_bill_id,
            'payment_attempt_id' => $this->getAttribute('payment_attempt_id') === null ? null : (string) $this->getAttribute('payment_attempt_id'),
            'amount_paid' => (float) $this->amount_paid,
            'fee_amount' => (float) $this->fee_amount,
            'paid_at' => $paidAt instanceof CarbonInterface ? $paidAt->toIso8601String() : null,
            'settled_at' => $settledAt instanceof CarbonInterface ? $settledAt->toIso8601String() : null,
            'status' => $attempt instanceof FinancePaymentAttempt ? StudentValueLabel::status($attempt->status) : null,
            'status_code' => $attempt instanceof FinancePaymentAttempt ? $attempt->status : null,
            'payment_method_id' => $attempt instanceof FinancePaymentAttempt ? (string) $attempt->payment_method_id : null,
            'payment_method' => $paymentMethod instanceof PaymentMethod ? [
                'id' => (string) $paymentMethod->id,
                'code' => $paymentMethod->code,
                'name' => $paymentMethod->name,
            ] : null,
            'external_reference' => $attempt instanceof FinancePaymentAttempt ? $attempt->external_reference : null,
            'invoice_number' => $bill instanceof FinanceBill ? $bill->invoice_number : null,
            'bill' => $bill instanceof FinanceBill ? [
                'id' => (string) $bill->id,
                'invoice_number' => $bill->invoice_number,
                'title' => $bill->title,
                'status' => StudentValueLabel::status($bill->status),
                'status_code' => $bill->status,
            ] : null,
        ];
    }
}
