<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ClubOfficial extends Model
{
    /** @use HasFactory<\Database\Factories\ClubOfficialFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['club_id', 'name', 'position', 'email', 'phone', 'started_at', 'ended_at', 'notes'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_date', 'ended_at' => 'immutable_date'];
    }

    protected static function booted(): void
    {
        static::saving(function (ClubOfficial $official): void {
            if ($official->started_at && $official->ended_at && $official->ended_at->lt($official->started_at)) {
                throw ValidationException::withMessages(['ended_at' => 'Tanggal akhir harus sama atau setelah tanggal mulai.']);
            }
        });
    }

    public function club(): BelongsTo
    {
        return $this->belongsTo(Club::class);
    }

    public function delete(): ?bool
    {
        throw ValidationException::withMessages(['official' => 'Riwayat pengurus tidak dapat dihapus. Isi tanggal akhir untuk menutup masa jabatan.']);
    }
}
