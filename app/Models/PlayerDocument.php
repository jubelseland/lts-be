<?php

namespace App\Models;

use App\Enums\PlayerDocumentType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property PlayerDocumentType $type
 * @property string $player_id
 * @property string $original_name
 * @property string $file_path
 * @property string $mime_type
 * @property int $file_size
 * @property string|null $label
 * @property CarbonImmutable|null $issued_at
 * @property CarbonImmutable|null $expires_at
 * @property string|null $notes
 * @property string|null $created_by_lts_user_id
 */
class PlayerDocument extends Model
{
    /** @use HasFactory<\Database\Factories\PlayerDocumentFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'player_id', 'type', 'label', 'original_name', 'file_path', 'mime_type', 'file_size',
        'issued_at', 'expires_at', 'notes', 'created_by_lts_user_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => PlayerDocumentType::class,
            'file_size' => 'integer',
            'issued_at' => 'immutable_date',
            'expires_at' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Player, $this> */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'created_by_lts_user_id');
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['document' => 'Dokumen verifikasi tidak dapat dihapus melalui alur biasa agar bukti historis tetap tersedia.']);
    }
}
