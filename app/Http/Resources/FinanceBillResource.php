<?php

namespace App\Http\Resources;

use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Student;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FinanceBill */
class FinanceBillResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $totalPaid = $this->totalPaid();
        $amountDue = (float) $this->amount_due;
        $student = $this->relationLoaded('student') ? $this->getRelation('student') : null;
        $billType = $this->relationLoaded('billType') ? $this->getRelation('billType') : null;

        return [
            'id' => (string) $this->id,
            'invoice_number' => $this->invoice_number,
            'tenant_id' => (string) $this->tenant_id,
            'student_id' => (string) $this->student_id,
            'bill_type_id' => (string) $this->bill_type_id,
            'title' => $this->title,
            'original_amount' => (float) $this->original_amount,
            'discount_amount' => (float) $this->discount_amount,
            'amount_due' => $amountDue,
            'total_paid' => $totalPaid,
            'outstanding_amount' => max($amountDue - $totalPaid, 0),
            'issued_at' => $this->issued_at?->toIso8601String(),
            'due_date' => $this->due_date?->format('Y-m-d'),
            'status' => StudentValueLabel::status($this->status),
            'status_code' => $this->status,
            'notes' => $this->notes,
            'receipt_available' => $this->status === 'paid',
            'receipt_url' => $this->status === 'paid' ? route('api.student.bills.receipt.pdf', ['bill' => $this->id]) : null,
            'download_url' => $this->status === 'paid' ? route('api.student.bills.receipt.pdf', ['bill' => $this->id]) : null,
            'student' => $student instanceof Student ? ['id' => (string) $student->id, 'name' => $student->name] : null,
            'bill_type' => $billType instanceof BillType ? ['id' => (string) $billType->id, 'name' => $billType->name, 'code' => $billType->code] : null,
            'payments' => $this->whenLoaded('payments', fn (): array => FinancePaymentResource::collection($this->payments)->resolve($request)),
            'payment_attempts' => $this->whenLoaded('paymentAttempts', fn (): array => FinancePaymentAttemptResource::collection($this->paymentAttempts)->resolve($request)),
        ];
    }

    private function totalPaid(): float
    {
        if ($this->getAttribute('payments_sum_amount_paid') !== null) {
            return (float) $this->getAttribute('payments_sum_amount_paid');
        }

        return $this->relationLoaded('payments') ? (float) $this->payments->sum('amount_paid') : 0.0;
    }
}
