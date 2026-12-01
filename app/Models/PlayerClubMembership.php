<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property string $player_id
 * @property string $club_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $ended_at
 * @property-read Player $player
 * @property-read Club $club
 */
class PlayerClubMembership extends Model
{
    /** @use HasFactory<\Database\Factories\PlayerClubMembershipFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['player_id', 'club_id', 'started_at', 'ended_at', 'notes'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_date', 'ended_at' => 'immutable_date'];
    }

    protected static function booted(): void
    {
        static::saving(function (PlayerClubMembership $membership): void {
            if ($membership->ended_at && $membership->ended_at->lt($membership->started_at)) {
                throw ValidationException::withMessages(['ended_at' => 'Tanggal akhir harus sama atau setelah tanggal mulai.']);
            }
        });
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return BelongsTo<Club, $this> */
    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['membership' => 'Riwayat keanggotaan tidak dapat dihapus. Koreksi tanggal jika diperlukan.']);
    }
}
