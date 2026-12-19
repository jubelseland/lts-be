<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property string $competition_category_id
 * @property string|null $competition_group_id
 * @property string $competition_entry_id
 * @property int $rank
 * @property int $played
 * @property int $wins
 * @property int $draws
 * @property int $losses
 * @property int $goals_for
 * @property int $goals_against
 * @property int $goal_difference
 * @property int $points
 * @property bool $is_tied
 * @property int|null $tie_group
 * @property bool $decided_by_draw
 */
class CompetitionStanding extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'played' => 'integer',
            'wins' => 'integer',
            'draws' => 'integer',
            'losses' => 'integer',
            'goals_for' => 'integer',
            'goals_against' => 'integer',
            'goal_difference' => 'integer',
            'points' => 'integer',
            'is_tied' => 'boolean',
            'tie_group' => 'integer',
            'decided_by_draw' => 'boolean',
            'rebuilt_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (): never {
            throw ValidationException::withMessages(['standing' => 'Klasemen hanya dapat dibuat ulang melalui layanan klasemen.']);
        });

        static::deleting(function (): never {
            throw ValidationException::withMessages(['standing' => 'Klasemen hanya dapat dihapus melalui layanan klasemen.']);
        });
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @return BelongsTo<CompetitionGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CompetitionGroup::class, 'competition_group_id');
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'competition_entry_id');
    }
}
