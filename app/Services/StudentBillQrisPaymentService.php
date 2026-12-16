<?php

namespace App\Services;

use App\DTOs\CompetitionPaymentQuote;
use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformQrisUsage;
use App\Exceptions\ApiException;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\PlatformQris;
use App\Models\Student;
use App\Models\User;
use App\Support\ImageStorage;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class StudentBillQrisPaymentService
{
    public function __construct(
        private readonly PaymentFeePolicyResolver $policies,
        private readonly PaymentFeeCalculator $calculator,
        private readonly NotificationService $notifications,
        private readonly PlatformWorkflowNotificationService $platformNotifications,
    ) {}

    /**
     * Whole-Rupiah amount still owed on the bill.
     */
    public function outstanding(FinanceBill $bill): int
    {
        $remaining = round((float) $bill->amount_due - (float) $bill->payments()->sum('amount_paid'), 2);

        if (abs($remaining - round($remaining)) > 0.001) {
            throw new ApiException('BILL_AMOUNT_NOT_WHOLE_RUPIAH', 'Nominal tagihan tidak dapat dibayar melalui QRIS. Hubungi admin SSB.', 422);
        }

        return max((int) round($remaining), 0);
    }

    public function quote(FinanceBill $bill, ?int $amount = null): CompetitionPaymentQuote
    {
        $outstanding = $this->outstanding($bill);
        $principal = $amount ?? $outstanding;

        if ($principal < 1 || $principal > $outstanding) {
            throw new ApiException('AMOUNT_EXCEEDS_OUTSTANDING', 'Nominal pembayaran harus lebih dari nol dan tidak melebihi sisa tagihan.', 422);
        }

        $policy = $this->policies->resolve(PaymentFeePurpose::StudentBill, (string) $bill->tenant_id);

        try {
            return new CompetitionPaymentQuote($policy, $this->calculator->calculateForPolicy($principal, $policy));
        } catch (ValidationException) {
            throw new ApiException('PAYMENT_FEE_UNAVAILABLE', 'Biaya pembayaran belum dapat dihitung. Silakan coba lagi nanti.', 503);
        }
    }

    public function submit(
        User $user,
        FinanceBill $bill,
        UploadedFile $file,
        string $paidAt,
        ?int $amount = null,
        ?string $reference = null,
        ?string $notes = null,
    ): FinancePaymentAttempt {
        $storedPath = null;
        $disk = Storage::disk('s3');

        try {
            $attempt = DB::transaction(function () use ($user, $bill, $file, $paidAt, $amount, $reference, $notes, $disk, &$storedPath): FinancePaymentAttempt {
                $lockedBill = FinanceBill::query()
                    ->where('tenant_id', $user->tenant_id)
                    ->whereKey($bill->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertPayable($lockedBill);

                if (PlatformQris::activeFor(PlatformQrisUsage::StudentBill) === null) {
                    throw new ApiException('QRIS_NOT_AVAILABLE', 'QRIS pembayaran belum tersedia. Silakan hubungi admin SSB.', 503);
                }

                $quote = $this->quote($lockedBill, $amount);
                $storedPath = ImageStorage::storeWithVisibility(
                    $file,
                    'finance-payment-proofs/' . $lockedBill->tenant_id . '/' . $lockedBill->getKey(),
                    'private',
                );

                if (blank($storedPath) || ! $disk->exists($storedPath)) {
                    throw new ApiException('PROOF_STORAGE_FAILED', 'Bukti pembayaran gagal disimpan. Silakan coba lagi.', 503);
                }

                return FinancePaymentAttempt::query()->create([
                    'tenant_id' => $lockedBill->tenant_id,
                    'finance_bill_id' => $lockedBill->getKey(),
                    'payment_method_id' => PaymentMethod::query()
                        ->where('tenant_id', $lockedBill->tenant_id)
                        ->where('code', 'qris')
                        ->value('id'),
                    'provider' => FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS,
                    'amount' => number_format($quote->breakdown->principalAmount, 2, '.', ''),
                    'status' => 'pending',
                    'proof_path' => $storedPath,
                    'proof_original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'proof_mime_type' => 'image/webp',
                    'proof_file_size' => $disk->size($storedPath),
                    'paid_at' => CarbonImmutable::parse($paidAt)->setTimezone(config('app.timezone')),
                    'reference' => $reference,
                    'notes' => $notes,
                    ...$quote->toPaymentAttributes(),
                ]);
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath) && $storedPath !== '') {
                $disk->delete($storedPath);
            }

            throw $exception;
        }

        $this->notifyReviewers($user, $bill, $attempt);
        $this->platformNotifications->studentProofSubmitted((string) $attempt->getKey());

        return $attempt;
    }

    public function assertPayable(FinanceBill $bill): void
    {
        if ($bill->status === 'paid') {
            throw new ApiException('BILL_ALREADY_PAID', 'Tagihan ini sudah lunas. Tidak perlu mengirim pembayaran lagi.', 409);
        }

        if ($bill->status === 'cancelled') {
            throw new ApiException('BILL_NOT_PAYABLE', 'Tagihan ini tidak dapat dibayar lagi', 422);
        }

        $pending = FinancePaymentAttempt::query()
            ->where('tenant_id', $bill->tenant_id)
            ->where('finance_bill_id', $bill->getKey())
            ->where('status', 'pending')
            ->lockForUpdate()
            ->exists();

        if ($pending) {
            throw new ApiException('PAYMENT_ALREADY_SUBMITTED', 'Anda sudah mengirim pembayaran untuk tagihan ini. Silakan menunggu verifikasi.', 409);
        }

        if ($this->outstanding($bill) < 1) {
            throw new ApiException('BILL_ALREADY_PAID', 'Pembayaran untuk tagihan ini sudah tercatat. Silakan menunggu pembaruan.', 409);
        }
    }

    private function notifyReviewers(User $user, FinanceBill $bill, FinancePaymentAttempt $attempt): void
    {
        $bill->loadMissing('student');
        $student = $bill->getRelation('student');
        $studentName = $student instanceof Student ? $student->name : $user->getFilamentName();
        $amount = 'Rp ' . number_format($attempt->grossAmount(), 0, ',', '.');

        $this->notifications->createForUsers(
            $this->notifications->financePaymentReviewers((string) $user->tenant_id),
            'finance_payment_attempt_created',
            ['id' => 'Bukti pembayaran baru · ' . $studentName, 'en' => 'New payment proof · ' . $studentName],
            ['id' => 'Siswa ' . $studentName . ' mengunggah bukti pembayaran QRIS ' . $amount . ' untuk tagihan "' . $bill->title_id . '". Platform akan memverifikasi pembayaran ini.', 'en' => 'Student ' . $studentName . ' uploaded a QRIS payment proof of ' . $amount . ' for bill "' . $bill->title_id . '". The platform will verify this payment.'],
            [
                'finance_bill_id' => (string) $bill->getKey(),
                'payment_attempt_id' => (string) $attempt->getKey(),
                'status' => $attempt->status,
                'subject_name' => $studentName,
                'subject_label' => 'Siswa',
                'bill_title' => $bill->title_id,
                'amount' => $amount,
                'context' => 'Tagihan: ' . $bill->title_id . '; Total transfer: ' . $amount . '.',
            ],
            $attempt,
        );
    }
}
