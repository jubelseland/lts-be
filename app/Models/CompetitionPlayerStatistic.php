<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class CompetitionPlayerStatistic extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'appearances' => 'integer',
            'starts' => 'integer',
            'substitute_appearances' => 'integer',
            'goals' => 'integer',
            'own_goals' => 'integer',
            'yellow_cards' => 'integer',
            'second_yellow_reds' => 'integer',
            'straight_red_cards' => 'integer',
            'rebuilt_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (): never {
            throw ValidationException::withMessages(['statistics' => 'Statistik pemain hanya dapat diubah melalui layanan rebuild resmi.']);
        });

        static::deleting(function (): never {
            throw ValidationException::withMessages(['statistics' => 'Statistik pemain hanya dapat dihapus melalui layanan rebuild resmi.']);
        });
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @return BelongsTo<CompetitionRoster, $this> */
    public function roster(): BelongsTo
    {
        return $this->belongsTo(CompetitionRoster::class, 'competition_roster_id');
    }
}
