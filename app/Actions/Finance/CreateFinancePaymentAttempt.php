<?php

namespace App\Actions\Finance;

use App\Exceptions\ApiException;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\Student;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class CreateFinancePaymentAttempt
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /** @param array{amount: int|float|string, channel: string, idempotency_key: string} $data */
    public function __invoke(User $user, FinanceBill $bill, array $data): FinancePaymentAttempt
    {
        try {
            $attempt = DB::transaction(function () use ($user, $bill, $data): FinancePaymentAttempt {
                $existing = FinancePaymentAttempt::query()
                    ->where('tenant_id', $user->tenant_id)
                    ->where('idempotency_key', $data['idempotency_key'])
                    ->lockForUpdate()
                    ->first();

                if ($existing !== null) {
                    if ((string) $existing->finance_bill_id !== (string) $bill->id || (float) $existing->amount !== (float) $data['amount']) {
                        throw new ApiException('IDEMPOTENCY_CONFLICT', 'Idempotency key sudah digunakan untuk pembayaran lain', 409);
                    }

                    return $existing;
                }

                if (in_array($bill->status, ['paid', 'cancelled'], true)) {
                    throw new ApiException('BILL_NOT_PAYABLE', 'Tagihan tidak dapat dibayar pada status saat ini', 422);
                }

                $outstanding = max((float) $bill->amount_due - (float) $bill->payments()->sum('amount_paid'), 0);
                if ((float) $data['amount'] > $outstanding) {
                    throw new ApiException('AMOUNT_EXCEEDS_OUTSTANDING', 'Nominal pembayaran melebihi sisa tagihan', 422);
                }

                return FinancePaymentAttempt::query()->create([
                    'tenant_id' => $user->tenant_id,
                    'finance_bill_id' => $bill->id,
                    'provider' => 'offline',
                    'channel' => $data['channel'],
                    'amount' => $data['amount'],
                    'idempotency_key' => $data['idempotency_key'],
                    'status' => 'pending',
                ]);
            });

            if ($attempt->wasRecentlyCreated) {
                $bill->loadMissing('student');
                $student = $bill->getRelation('student');
                $studentName = $student instanceof Student ? $student->name : $user->getFilamentName();
                $amount = 'Rp ' . number_format((float) $attempt->amount, 0, ',', '.');

                $this->notifications->createForUsers(
                    $this->notifications->admins((string) $user->tenant_id),
                    'finance_payment_attempt_created',
                    ['id' => 'Pembayaran baru · ' . $studentName, 'en' => 'New payment · ' . $studentName],
                    ['id' => 'Siswa ' . $studentName . ' mengirim pembayaran ' . $amount . ' untuk tagihan "' . $bill->title . '". Pembayaran menunggu verifikasi Admin.', 'en' => 'Student ' . $studentName . ' submitted a payment of ' . $amount . ' for bill "' . $bill->title . '". The payment is awaiting administrator verification.'],
                    [
                        'finance_bill_id' => (string) $bill->id,
                        'payment_attempt_id' => (string) $attempt->id,
                        'status' => $attempt->status,
                        'subject_name' => $studentName,
                        'subject_label' => 'Siswa',
                        'bill_title' => $bill->title,
                        'amount' => $amount,
                        'context' => 'Tagihan: ' . $bill->title . '; Nominal: ' . $amount . '.',
                    ],
                    $attempt,
                );
            }

            return $attempt;
        } catch (UniqueConstraintViolationException) {
            $existing = FinancePaymentAttempt::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('idempotency_key', $data['idempotency_key'])
                ->firstOrFail();

            if ((string) $existing->finance_bill_id !== (string) $bill->id || (float) $existing->amount !== (float) $data['amount']) {
                throw new ApiException('IDEMPOTENCY_CONFLICT', 'Idempotency key sudah digunakan untuk pembayaran lain', 409);
            }

            return $existing;
        }
    }
}
