<?php

namespace App\Models;

use Database\Factories\SsbWithdrawalFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $ssb_wallet_id
 * @property int $amount
 * @property string $status
 * @property string $source
 * @property string $bank_name
 * @property string $account_number
 * @property string $account_holder_name
 * @property string|null $transfer_proof_path
 */
class SsbWithdrawal extends Model
{
    /** @use HasFactory<SsbWithdrawalFactory> */
    use HasFactory;

    use HasUuids;

    public const string STATUS_REQUESTED = 'requested';

    public const string STATUS_PAID = 'paid';

    public const string STATUS_REJECTED = 'rejected';

    public const string STATUS_CANCELLED = 'cancelled';

    public const string SOURCE_MANUAL = 'manual';

    public const string SOURCE_AUTO = 'auto';

    protected $fillable = [
        'tenant_id', 'ssb_wallet_id', 'amount', 'status', 'source', 'bank_name', 'account_number', 'account_holder_name',
        'requested_by_user_id', 'reviewed_by_platform_user_id', 'reviewed_at', 'paid_at', 'transfer_reference',
        'transfer_proof_path', 'transfer_proof_original_name', 'transfer_proof_mime_type', 'transfer_proof_file_size',
        'rejection_reason', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
            'transfer_proof_file_size' => 'integer',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<SsbWallet, $this> */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(SsbWallet::class, 'ssb_wallet_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::STATUS_REQUESTED => 'Menunggu transfer',
            self::STATUS_PAID => 'Sudah ditransfer',
            self::STATUS_REJECTED => 'Ditolak',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => $status,
        };
    }

    public static function sourceLabel(string $source): string
    {
        return $source === self::SOURCE_AUTO ? 'Otomatis' : 'Manual';
    }

    public function isRequested(): bool
    {
        return $this->status === self::STATUS_REQUESTED;
    }

    public function isAutomatic(): bool
    {
        return $this->source === self::SOURCE_AUTO;
    }

    public function maskedAccountNumber(): string
    {
        $number = $this->account_number;

        return strlen($number) <= 4 ? $number : str_repeat('•', strlen($number) - 4) . substr($number, -4);
    }
}
