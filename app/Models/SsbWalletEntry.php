<?php

namespace App\Models;

use Database\Factories\SsbWalletEntryFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property string $id
 * @property string $ssb_wallet_id
 * @property string $tenant_id
 * @property string $direction
 * @property int $amount
 * @property int $balance_after
 * @property string $source_type
 * @property string $source_id
 * @property string $description
 * @property array<string, mixed>|null $meta
 */
class SsbWalletEntry extends Model
{
    /** @use HasFactory<SsbWalletEntryFactory> */
    use HasFactory;

    use HasUuids;

    public const string DIRECTION_CREDIT = 'credit';

    public const string DIRECTION_DEBIT = 'debit';

    public const string SOURCE_STUDENT_PAYMENT = 'finance_payment';

    public const string SOURCE_WITHDRAWAL = 'ssb_withdrawal';

    public const string SOURCE_WITHDRAWAL_REVERSAL = 'ssb_withdrawal_reversal';

    public const UPDATED_AT = null;

    protected $fillable = [
        'ssb_wallet_id', 'tenant_id', 'direction', 'amount', 'balance_after', 'source_type', 'source_id', 'description', 'meta',
    ];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'balance_after' => 'integer', 'meta' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw ValidationException::withMessages(['wallet' => 'Mutasi dompet bersifat permanen dan tidak dapat diubah.']);
        });

        static::deleting(function (): void {
            throw ValidationException::withMessages(['wallet' => 'Mutasi dompet bersifat permanen dan tidak dapat dihapus.']);
        });
    }

    /** @return BelongsTo<SsbWallet, $this> */
    public function wallet(): BelongsTo
    {
        return $this->belongsTo(SsbWallet::class, 'ssb_wallet_id');
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * The withdrawal this entry holds or returns; only filled for withdrawal entries.
     *
     * @return BelongsTo<SsbWithdrawal, $this>
     */
    public function withdrawal(): BelongsTo
    {
        return $this->belongsTo(SsbWithdrawal::class, 'source_id');
    }

    public function isWithdrawalHold(): bool
    {
        return $this->source_type === self::SOURCE_WITHDRAWAL;
    }

    public function typeLabel(): string
    {
        return match ($this->source_type) {
            self::SOURCE_WITHDRAWAL => 'Penarikan saldo',
            self::SOURCE_WITHDRAWAL_REVERSAL => 'Pengembalian saldo',
            default => 'Pembayaran tagihan',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->source_type) {
            self::SOURCE_WITHDRAWAL => $this->withdrawal instanceof SsbWithdrawal
                ? SsbWithdrawal::statusLabel($this->withdrawal->status)
                : 'Diproses',
            self::SOURCE_WITHDRAWAL_REVERSAL => 'Dikembalikan',
            default => 'Berhasil',
        };
    }
}
