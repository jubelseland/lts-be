<?php

namespace App\Models;

use App\Enums\CompetitionBracketSourceOutcome;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompetitionBracketTie extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'competition_bracket_id', 'competition_round_id', 'tie_number', 'sort_order',
        'home_entry_id', 'away_entry_id', 'home_source_tie_id', 'away_source_tie_id',
        'winner_entry_id', 'home_bye', 'away_bye', 'resolved_at', 'home_source_outcome', 'away_source_outcome',
    ];

    protected function casts(): array
    {
        return [
            'tie_number' => 'integer',
            'sort_order' => 'integer',
            'home_bye' => 'boolean',
            'away_bye' => 'boolean',
            'resolved_at' => 'immutable_datetime',
            'home_source_outcome' => CompetitionBracketSourceOutcome::class,
            'away_source_outcome' => CompetitionBracketSourceOutcome::class,
        ];
    }

    /** @return BelongsTo<CompetitionBracket, $this> */
    public function bracket(): BelongsTo
    {
        return $this->belongsTo(CompetitionBracket::class, 'competition_bracket_id');
    }

    /** @return BelongsTo<CompetitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(CompetitionRound::class, 'competition_round_id');
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function homeEntry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'home_entry_id');
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function awayEntry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'away_entry_id');
    }

    /** @return BelongsTo<CompetitionBracketTie, $this> */
    public function homeSourceTie(): BelongsTo
    {
        return $this->belongsTo(self::class, 'home_source_tie_id');
    }

    /** @return BelongsTo<CompetitionBracketTie, $this> */
    public function awaySourceTie(): BelongsTo
    {
        return $this->belongsTo(self::class, 'away_source_tie_id');
    }

    /** @return BelongsTo<CompetitionEntry, $this> */
    public function winnerEntry(): BelongsTo
    {
        return $this->belongsTo(CompetitionEntry::class, 'winner_entry_id');
    }

    /** @return HasMany<CompetitionMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(CompetitionMatch::class, 'competition_bracket_tie_id')->orderBy('leg_number');
    }
}
