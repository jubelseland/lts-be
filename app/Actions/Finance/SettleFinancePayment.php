<?php

namespace App\Actions\Finance;

use App\Exceptions\ApiException;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

final class SettleFinancePayment
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function __invoke(User $user, string $attemptId): FinancePayment | FinancePaymentAttempt
    {
        if ($user->tenant_id === null || (! $user->hasRole('admin') && ! $user->hasPermission('finance_payment.record'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mencatat pembayaran', 403);
        }

        $payment = DB::transaction(function () use ($user, $attemptId): FinancePayment | FinancePaymentAttempt {
            $attempt = FinancePaymentAttempt::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($attemptId)
                ->lockForUpdate()
                ->first();

            if ($attempt === null) {
                throw new ApiException('RESOURCE_NOT_FOUND', 'Payment attempt tidak ditemukan', 404);
            }

            if ($attempt->status === 'paid') {
                return $attempt;
            }

            $bill = FinanceBill::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($attempt->finance_bill_id)
                ->lockForUpdate()
                ->firstOrFail();
            $paid = (float) $bill->payments()->sum('amount_paid');
            $amount = min((float) $attempt->amount, max((float) $bill->amount_due - $paid, 0));

            if ($amount <= 0) {
                throw new ApiException('BILL_ALREADY_PAID', 'Tagihan sudah lunas', 422);
            }

            $payment = FinancePayment::query()->create([
                'tenant_id' => $user->tenant_id,
                'finance_bill_id' => $bill->id,
                'payment_attempt_id' => $attempt->id,
                'amount_paid' => $amount,
                'fee_amount' => 0,
                'paid_at' => now(),
                'settled_at' => now(),
            ]);
            $attempt->update(['status' => 'paid']);
            $total = $paid + $amount;
            $bill->update(['status' => $total >= (float) $bill->amount_due ? 'paid' : 'partially_paid']);

            return $payment;
        });

        $bill = $payment->load('financeBill.student.user')->financeBill;
        $student = $bill?->student;
        if ($student?->user instanceof User) {
            $this->notifications->create(
                $student->user,
                'finance_payment_settled',
                ['id' => 'Pembayaran berhasil dicatat', 'en' => 'Payment recorded'],
                ['id' => 'Pembayaran untuk tagihan ' . $bill->title . ' telah dicatat.', 'en' => 'Payment for bill ' . $bill->title . ' has been recorded.'],
                ['finance_bill_id' => (string) $bill->id, 'payment_id' => (string) $payment->id, 'status' => $bill->status],
                $bill,
            );
        }

        return $payment;
    }
}
