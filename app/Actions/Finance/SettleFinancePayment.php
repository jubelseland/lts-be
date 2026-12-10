<?php

namespace App\Actions\Finance;

use App\Exceptions\ApiException;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\User;
use App\Services\FinancePaymentPostingService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

final class SettleFinancePayment
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly FinancePaymentPostingService $paymentPosting,
    ) {}

    public function __invoke(User $user, string $attemptId): FinancePayment | FinancePaymentAttempt
    {
        $tenantId = $user->getAttribute('tenant_id');
        if (! is_string($tenantId) || (! $user->hasRole('admin') && ! $user->hasPermission('finance_payment.record'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mencatat pembayaran', 403);
        }

        $payment = DB::transaction(function () use ($tenantId, $attemptId): FinancePayment | FinancePaymentAttempt {
            $attempt = FinancePaymentAttempt::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($attemptId)
                ->lockForUpdate()
                ->first();

            if ($attempt === null) {
                throw new ApiException('RESOURCE_NOT_FOUND', 'Payment attempt tidak ditemukan', 404);
            }

            if ($attempt->provider === 'btn_snap') {
                throw new ApiException('BANK_VERIFICATION_REQUIRED', 'Status tagihan BTN akan berubah menjadi lunas otomatis setelah pembayaran dikonfirmasi oleh bank.', 409);
            }

            if ($attempt->isPlatformQris()) {
                throw new ApiException('PLATFORM_VERIFICATION_REQUIRED', 'Bukti pembayaran QRIS diverifikasi oleh Platform. Dana masuk ke dompet SSB setelah disetujui.', 409);
            }

            if ($attempt->status === 'paid') {
                return $attempt;
            }

            $bill = FinanceBill::query()
                ->where('tenant_id', $tenantId)
                ->whereKey($attempt->finance_bill_id)
                ->lockForUpdate()
                ->firstOrFail();
            $paid = (float) $bill->payments()->sum('amount_paid');
            $amount = min((float) $attempt->amount, max((float) $bill->amount_due - $paid, 0));

            if ($amount <= 0) {
                throw new ApiException('BILL_ALREADY_PAID', 'Tagihan sudah lunas', 422);
            }

            return $this->paymentPosting->post(
                $bill,
                $attempt,
                number_format($amount, 2, '.', ''),
                '0.00',
                now(),
                now(),
            );
        });

        $bill = $payment->load('financeBill.student.user')->financeBill;
        if (! $bill instanceof FinanceBill) {
            return $payment;
        }

        $student = $bill->student;
        if ($student?->user instanceof User) {
            $this->notifications->create(
                $student->user,
                'finance_payment_settled',
                ['id' => 'Pembayaran berhasil dicatat', 'en' => 'Payment recorded'],
                ['id' => 'Pembayaran untuk tagihan ' . $bill->title_id . ' telah dicatat.', 'en' => 'Payment for bill ' . $bill->title_id . ' has been recorded.'],
                ['finance_bill_id' => (string) $bill->id, 'payment_id' => (string) $payment->id, 'status' => $bill->status],
                $bill,
            );
        }

        return $payment;
    }
}
