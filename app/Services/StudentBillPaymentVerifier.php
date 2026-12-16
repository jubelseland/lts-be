<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PlatformUser;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class StudentBillPaymentVerifier
{
    public function __construct(
        private readonly FinancePaymentPostingService $paymentPosting,
        private readonly SsbWalletLedger $wallets,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Posts the payment to the bill and credits the SSB wallet with the net amount, atomically.
     */
    public function approve(FinancePaymentAttempt $attempt, PlatformUser $reviewer): FinancePayment
    {
        $payment = DB::transaction(function () use ($attempt, $reviewer): FinancePayment {
            $locked = $this->lockPendingProof($attempt, $reviewer);
            $bill = FinanceBill::query()
                ->where('tenant_id', $locked->tenant_id)
                ->whereKey($locked->finance_bill_id)
                ->lockForUpdate()
                ->firstOrFail();

            $paid = (float) $bill->payments()->sum('amount_paid');
            $outstanding = max((float) $bill->amount_due - $paid, 0);
            $principal = $locked->principalAmount();

            if ($bill->status === 'cancelled' || $principal < 1 || $principal > $outstanding + 0.001) {
                throw new ApiException('BILL_NOT_PAYABLE', 'Tagihan sudah berubah dan tidak dapat menerima pembayaran ini. Tolak bukti dan minta siswa mengunggah ulang.', 409);
            }

            $locked->forceFill(['reviewed_by_platform_user_id' => $reviewer->getKey(), 'reviewed_at' => now()])->save();

            $payment = $this->paymentPosting->post(
                $bill,
                $locked,
                number_format($principal, 2, '.', ''),
                number_format($locked->mdr_amount + $locked->platform_fee_amount, 2, '.', ''),
                $locked->paid_at ?? now(),
                now(),
            );

            $this->wallets->creditStudentPayment(
                $payment,
                $locked->netReceivedAmount(),
                'Pembayaran QRIS tagihan ' . $bill->invoice_number,
                [
                    'finance_bill_id' => (string) $bill->getKey(),
                    'payment_attempt_id' => (string) $locked->getKey(),
                    'gross_amount' => $locked->grossAmount(),
                    'principal_amount' => $principal,
                    'mdr_amount' => $locked->mdr_amount,
                    'platform_fee_amount' => $locked->platform_fee_amount,
                    'payer_fee_amount' => $locked->payer_fee_amount,
                ],
            );

            return $payment;
        });

        $this->notifyStudent(
            $payment->financeBill,
            'finance_payment_settled',
            ['id' => 'Pembayaran terverifikasi', 'en' => 'Payment verified'],
            fn (FinanceBill $bill): array => [
                'id' => 'Pembayaran untuk tagihan ' . $bill->title_id . ' telah diverifikasi.',
                'en' => 'Payment for bill ' . $bill->title_id . ' has been verified.',
            ],
            ['payment_id' => (string) $payment->getKey()],
        );
        app(SsbWorkflowNotificationService::class)->studentProofReviewed((string) $attempt->getKey());

        return $payment;
    }

    public function reject(FinancePaymentAttempt $attempt, PlatformUser $reviewer, string $reason): FinancePaymentAttempt
    {
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw new ApiException('REJECTION_REASON_REQUIRED', 'Alasan penolakan wajib diisi (maksimal 1000 karakter).', 422);
        }

        $rejected = DB::transaction(function () use ($attempt, $reviewer, $reason): FinancePaymentAttempt {
            $locked = $this->lockPendingProof($attempt, $reviewer);
            $locked->forceFill([
                'status' => 'failed',
                'rejection_reason' => $reason,
                'reviewed_by_platform_user_id' => $reviewer->getKey(),
                'reviewed_at' => now(),
            ])->save();

            return $locked;
        });

        $this->notifyStudent(
            $rejected->financeBill,
            'finance_payment_rejected',
            ['id' => 'Bukti pembayaran ditolak', 'en' => 'Payment proof rejected'],
            fn (FinanceBill $bill): array => [
                'id' => 'Bukti pembayaran untuk tagihan ' . $bill->title_id . ' ditolak: ' . $reason,
                'en' => 'The payment proof for bill ' . $bill->title_id . ' was rejected: ' . $reason,
            ],
            ['payment_attempt_id' => (string) $rejected->getKey(), 'status' => 'failed'],
        );
        app(SsbWorkflowNotificationService::class)->studentProofReviewed((string) $rejected->getKey());

        return $rejected;
    }

    private function lockPendingProof(FinancePaymentAttempt $attempt, PlatformUser $reviewer): FinancePaymentAttempt
    {
        if (! $reviewer->is_active) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Akun platform tidak aktif.', 403);
        }

        $locked = FinancePaymentAttempt::query()->whereKey($attempt->getKey())->lockForUpdate()->firstOrFail();

        if (! $locked->isPlatformQris()) {
            throw new ApiException('VERIFICATION_NOT_ALLOWED', 'Pembayaran ini tidak diverifikasi oleh Platform.', 409);
        }

        if ($locked->status !== 'pending') {
            throw new ApiException('PAYMENT_ALREADY_REVIEWED', 'Bukti pembayaran ini sudah diputuskan sebelumnya.', 409);
        }

        return $locked;
    }

    /**
     * @param  array<string, string>  $title
     * @param  callable(FinanceBill): array<string, string>  $message
     * @param  array<string, string>  $data
     */
    private function notifyStudent(?FinanceBill $bill, string $type, array $title, callable $message, array $data): void
    {
        if (! $bill instanceof FinanceBill) {
            return;
        }

        $bill->loadMissing('student.user');
        $student = $bill->getRelation('student');

        if ($student instanceof Student && $student->user instanceof User) {
            $this->notifications->create(
                $student->user,
                $type,
                $title,
                $message($bill),
                ['finance_bill_id' => (string) $bill->getKey(), 'status' => $bill->status, ...$data],
                $bill,
            );
        }
    }
}
