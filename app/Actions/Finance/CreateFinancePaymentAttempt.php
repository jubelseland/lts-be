<?php

namespace App\Actions\Finance;

use App\DTOs\BtnCredentialMetadata;
use App\Exceptions\ApiException;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\PlatformSetting;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

final class CreateFinancePaymentAttempt
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /** @param array{amount: int|float|string, payment_method_id: string} $data */
    public function __invoke(User $user, FinanceBill $bill, array $data): FinancePaymentAttempt
    {
        if (! config('finance.offline_payments_enabled')) {
            throw new ApiException(
                'OFFLINE_PAYMENT_DISABLED',
                'Pembayaran tunai/transfer tanpa bukti tidak tersedia. Gunakan pembayaran QRIS dengan unggah bukti pembayaran.',
                410,
            );
        }

        $attempt = DB::transaction(function () use ($user, $bill, $data): FinancePaymentAttempt {
            $lockedBill = FinanceBill::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($bill->id)
                ->lockForUpdate()
                ->firstOrFail();
            $setting = PlatformSetting::query()->whereKey(1)->lockForUpdate()->first();
            $mode = $setting?->mode();
            $merchant = $mode === null ? null : BtnCredentialMetadata::forMode($mode);

            if ($lockedBill->status === 'paid') {
                throw new ApiException('BILL_ALREADY_PAID', 'Tagihan ini sudah lunas. Tidak perlu mengirim pembayaran lagi.', 409);
            }

            if ($lockedBill->status === 'cancelled') {
                throw new ApiException('BILL_NOT_PAYABLE', 'Tagihan ini tidak dapat dibayar lagi', 422);
            }

            $pendingAttemptExists = FinancePaymentAttempt::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('finance_bill_id', $lockedBill->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->exists();

            if ($pendingAttemptExists) {
                throw new ApiException('PAYMENT_ALREADY_SUBMITTED', 'Anda sudah mengirim pembayaran untuk tagihan ini. Silakan menunggu verifikasi admin.', 409);
            }

            $outstanding = max((float) $lockedBill->amount_due - (float) $lockedBill->payments()->sum('amount_paid'), 0);
            if ($outstanding <= 0) {
                throw new ApiException('BILL_ALREADY_PAID', 'Pembayaran untuk tagihan ini sudah tercatat. Silakan menunggu pembaruan dari admin.', 409);
            }

            if ((float) $data['amount'] > $outstanding) {
                throw new ApiException('AMOUNT_EXCEEDS_OUTSTANDING', 'Nominal pembayaran melebihi sisa tagihan', 422);
            }

            $paymentMethodExists = PaymentMethod::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($data['payment_method_id'])
                ->where('is_active', true)
                ->exists();

            if (! $paymentMethodExists) {
                throw new ApiException('PAYMENT_METHOD_NOT_AVAILABLE', 'Metode pembayaran tidak tersedia', 422);
            }

            return FinancePaymentAttempt::query()->create([
                'tenant_id' => $user->tenant_id,
                'finance_bill_id' => $lockedBill->id,
                'payment_method_id' => $data['payment_method_id'],
                'provider' => 'offline',
                'amount' => $data['amount'],
                'status' => 'pending',
                'deployment_mode' => $mode?->value,
                'deployment_mode_version' => $setting?->version,
                'merchant_owner_type' => $merchant?->ownerType->value,
                'merchant_owner_tenant_id' => $merchant?->tenantId,
                'merchant_owner_key' => $merchant?->ownerKey,
            ]);
        });

        $bill->loadMissing('student');
        $student = $bill->getRelation('student');
        $studentName = $student instanceof Student ? $student->name : $user->getFilamentName();
        $amount = 'Rp ' . number_format((float) $attempt->amount, 0, ',', '.');

        $this->notifications->createForUsers(
            $this->notifications->financePaymentReviewers((string) $user->tenant_id),
            'finance_payment_attempt_created',
            ['id' => 'Pembayaran baru · ' . $studentName, 'en' => 'New payment · ' . $studentName],
            ['id' => 'Siswa ' . $studentName . ' mengirim pembayaran ' . $amount . ' untuk tagihan "' . $bill->title_id . '". Pembayaran menunggu verifikasi Admin.', 'en' => 'Student ' . $studentName . ' submitted a payment of ' . $amount . ' for bill "' . $bill->title_id . '". The payment is awaiting administrator verification.'],
            [
                'finance_bill_id' => (string) $bill->id,
                'payment_attempt_id' => (string) $attempt->id,
                'status' => $attempt->status,
                'subject_name' => $studentName,
                'subject_label' => 'Siswa',
                'bill_title' => $bill->title_id,
                'amount' => $amount,
                'context' => 'Tagihan: ' . $bill->title_id . '; Nominal: ' . $amount . '.',
            ],
            $attempt,
        );

        return $attempt;
    }
}
