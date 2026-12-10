<?php

namespace App\Models;

use App\Enums\PlayerTransferStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property PlayerTransferStatus $status
 * @property CarbonImmutable $effective_date
 * @property CarbonImmutable|null $reviewed_at
 * @property CarbonImmutable|null $cancelled_at
 */
class PlayerTransfer extends Model
{
    /** @use HasFactory<\Database\Factories\PlayerTransferFactory> */
    use HasFactory;

    use HasUuids;

    protected bool $lifecycleTransitionAuthorized = false;

    protected $fillable = [
        'player_id', 'from_membership_id', 'to_club_id', 'effective_date', 'reason', 'requested_by_lts_user_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => PlayerTransferStatus::class,
            'effective_date' => 'immutable_date',
            'reviewed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PlayerTransfer $transfer): void {
            $transfer->status = PlayerTransferStatus::Pending;
        });

        static::saving(function (PlayerTransfer $transfer): void {
            if (! $transfer->exists) {
                return;
            }

            $immutableFields = [
                'player_id', 'from_membership_id', 'to_club_id', 'effective_date', 'reason', 'requested_by_lts_user_id',
            ];

            if ($transfer->isDirty($immutableFields)) {
                throw ValidationException::withMessages(['transfer' => 'Identitas dan permintaan transfer tidak dapat diubah setelah dibuat. Buat permintaan baru.']);
            }

            if ($transfer->isDirty('status')) {
                $currentStatus = PlayerTransferStatus::from((string) $transfer->getRawOriginal('status'));

                if (! $transfer->lifecycleTransitionAuthorized || ! $currentStatus->canTransitionTo($transfer->status)) {
                    throw ValidationException::withMessages(['status' => 'Perubahan status transfer harus melalui alur resmi.']);
                }

                $transfer->lifecycleTransitionAuthorized = false;
            }
        });

        static::deleting(function (): never {
            throw ValidationException::withMessages(['transfer' => 'Riwayat transfer tidak dapat dihapus.']);
        });
    }

    public function authorizeLifecycleTransition(): void
    {
        $this->lifecycleTransitionAuthorized = true;
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return BelongsTo<PlayerClubMembership, $this> */
    public function fromMembership(): BelongsTo
    {
        return $this->belongsTo(PlayerClubMembership::class, 'from_membership_id');
    }

    /** @return BelongsTo<Club, $this> */
    public function toClub(): BelongsTo
    {
        return $this->belongsTo(Club::class, 'to_club_id');
    }

    /** @return BelongsTo<PlayerClubMembership, $this> */
    public function resultingMembership(): BelongsTo
    {
        return $this->belongsTo(PlayerClubMembership::class, 'resulting_membership_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'requested_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'reviewed_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function canceller(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'cancelled_by_lts_user_id');
    }
}
