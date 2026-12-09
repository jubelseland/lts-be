<?php

namespace App\Models;

use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property int $amount
 * @property CompetitionPaymentMethod $method
 * @property CompetitionPaymentStatus $status
 * @property CarbonInterface $paid_at
 * @property CarbonInterface|null $voided_at
 * @property CarbonInterface|null $reviewed_at
 */
class CompetitionPayment extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'competition_invoice_id', 'amount', 'payer_fee_amount', 'mdr_amount', 'platform_fee_amount', 'receiver_net_amount',
        'mdr_basis_points', 'payer_share_basis_points', 'payment_fee_policy_id', 'payment_fee_policy_version',
        'method', 'status', 'reference', 'proof_path', 'proof_original_name',
        'proof_mime_type', 'proof_file_size', 'paid_at', 'notes', 'recorded_by_lts_user_id', 'submitted_by_user_id',
        'reviewed_by_lts_user_id', 'reviewed_at', 'rejection_reason', 'voided_at', 'voided_by_lts_user_id', 'void_reason',
    ];

    protected $attributes = [
        'status' => CompetitionPaymentStatus::Verified->value,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'payer_fee_amount' => 'integer',
            'mdr_amount' => 'integer',
            'platform_fee_amount' => 'integer',
            'receiver_net_amount' => 'integer',
            'mdr_basis_points' => 'integer',
            'payer_share_basis_points' => 'integer',
            'payment_fee_policy_version' => 'integer',
            'method' => CompetitionPaymentMethod::class,
            'status' => CompetitionPaymentStatus::class,
            'paid_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw ValidationException::withMessages(['payment' => 'Pembayaran merupakan riwayat keuangan dan tidak dapat dihapus.']);
        });

        static::updating(function (CompetitionPayment $payment): void {
            $isVerificationDecision = $payment->getRawOriginal('status') === CompetitionPaymentStatus::PendingVerification->value
                && $payment->isDirty('status')
                && in_array($payment->status, [CompetitionPaymentStatus::Verified, CompetitionPaymentStatus::Rejected], true);

            if ($payment->isDirty([
                'amount', 'payer_fee_amount', 'mdr_amount', 'platform_fee_amount', 'receiver_net_amount', 'mdr_basis_points',
                'payer_share_basis_points', 'payment_fee_policy_id', 'payment_fee_policy_version',
                'method', 'paid_at', 'reference', 'notes', 'competition_invoice_id', 'proof_path',
                'proof_original_name', 'proof_mime_type', 'proof_file_size', 'submitted_by_user_id',
            ])) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran tidak dapat diedit. Koreksi harus dilakukan dengan membatalkan pembayaran.']);
            }

            if ($payment->isDirty(['status', 'reviewed_by_lts_user_id', 'reviewed_at', 'rejection_reason', 'recorded_by_lts_user_id'])
                && ! $isVerificationDecision) {
                throw ValidationException::withMessages(['payment' => 'Status bukti pembayaran hanya dapat diputuskan satu kali oleh petugas LTS.']);
            }

            if ($isVerificationDecision && ($payment->reviewed_by_lts_user_id === null || $payment->reviewed_at === null)) {
                throw ValidationException::withMessages(['payment' => 'Keputusan verifikasi wajib mencatat petugas dan waktu peninjauan.']);
            }

            if ($payment->getRawOriginal('voided_at') !== null && $payment->isDirty(['voided_at', 'voided_by_lts_user_id', 'void_reason'])) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran yang telah dibatalkan tidak dapat diubah kembali.']);
            }
        });
    }

    public function grossAmount(): int
    {
        return (int) $this->amount + (int) $this->payer_fee_amount;
    }

    public function netReceivedAmount(): int
    {
        return (int) ($this->receiver_net_amount ?? $this->amount);
    }

    /** @return BelongsTo<CompetitionInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CompetitionInvoice::class, 'competition_invoice_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'recorded_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'voided_by_lts_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'reviewed_by_lts_user_id');
    }
}
