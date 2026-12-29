<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu tendangan pada adu penalti, berurutan menurut kick_number.
 *
 * @property int $kick_number
 * @property bool $is_scored
 * @property-read CompetitionMatch $match
 * @property-read CompetitionEntry $entry
 * @property-read CompetitionRoster $roster
 */
class MatchPenaltyKick extends Model
{
    /** @use HasFactory<\Database\Factories\MatchPenaltyKickFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'competition_match_id', 'competition_entry_id', 'competition_roster_id',
        'kick_number', 'is_scored', 'created_by_lts_user_id',
    ];

    protected function casts(): array
    {
        return [
            'kick_number' => 'integer',
            'is_scored' => 'boolean',
        ];
    }

    /** @return BelongsTo<CompetitionMatch, $this> */
    public function match(): BelongsTo
    {
        return $this->belongsTo(CompetitionMatch::class, 'competition_match_id');
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'competition_entry_id');
    }

    /** @return BelongsTo<CompetitionRoster, $this> */
    public function roster(): BelongsTo
    {
        return $this->belongsTo(CompetitionRoster::class, 'competition_roster_id');
    }
}
