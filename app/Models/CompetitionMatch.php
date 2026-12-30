<?php

namespace App\Models;

use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

/**
 * @property CompetitionMatchStatus $status
 * @property CompetitionMatchSlotSource $home_source_type
 * @property CompetitionMatchSlotSource $away_source_type
 * @property int|null $matchday
 * @property CarbonImmutable|null $kickoff_at
 * @property CarbonImmutable|null $actual_started_at
 * @property CarbonImmutable|null $actual_ended_at
 * @property-read CompetitionGroup|null $group
 * @property-read CompetitionRound|null $round
 * @property-read CompetitionEntry|null $homeEntry
 * @property-read CompetitionEntry|null $awayEntry
 * @property-read self|null $homeSourceMatch
 * @property-read self|null $awaySourceMatch
 * @property-read Venue|null $venue
 * @property-read CompetitionCategory $category
 * @property-read MatchResult|null $result
 */
class CompetitionMatch extends Model
{
    /** @use HasFactory<\Database\Factories\CompetitionMatchFactory> */
    use HasFactory;

    use HasUuids;

    protected bool $lifecycleTransitionAuthorized = false;

    protected bool $safeDeletionAuthorized = false;

    protected bool $resultLifecycleTransitionAuthorized = false;

    protected bool $bracketResolutionAuthorized = false;

    protected $table = 'matches';

    protected $fillable = [
        'competition_category_id', 'competition_group_id', 'competition_round_id', 'competition_bracket_tie_id', 'leg_number', 'match_number',
        'home_source_type', 'home_entry_id', 'home_source_match_id',
        'away_source_type', 'away_entry_id', 'away_source_match_id',
        'kickoff_at', 'venue_id', 'matchday', 'notes',
    ];

    /**
     * Pekan pertandingan liga/grup berasal dari jadwal yang dibuat, sehingga tidak ikut diubah saat mengatur waktu.
     */
    public function hasFixedMatchday(): bool
    {
        return $this->competition_bracket_tie_id === null && $this->matchday !== null;
    }

    protected function casts(): array
    {
        return [
            'status' => CompetitionMatchStatus::class,
            'home_source_type' => CompetitionMatchSlotSource::class,
            'away_source_type' => CompetitionMatchSlotSource::class,
            'kickoff_at' => 'immutable_datetime',
            'actual_started_at' => 'immutable_datetime',
            'actual_ended_at' => 'immutable_datetime',
            'match_number' => 'integer',
            'leg_number' => 'integer',
            'matchday' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (CompetitionMatch $match): void {
            $match->status = CompetitionMatchStatus::Draft;
        });

        static::saving(function (CompetitionMatch $match): void {
            if ($match->competition_group_id !== null && $match->competition_round_id !== null) {
                throw ValidationException::withMessages(['context' => 'Pertandingan hanya dapat berada dalam Grup atau Babak, bukan keduanya.']);
            }

            if ($match->exists && $match->isDirty(['status', 'actual_started_at', 'actual_ended_at'])) {
                $current = CompetitionMatchStatus::from($match->getRawOriginal('status'));
                $resultTransition = $match->resultLifecycleTransitionAuthorized && $match->isDirty('status')
                    && in_array([$current, $match->status], [
                        [CompetitionMatchStatus::AwaitingResult, CompetitionMatchStatus::Completed],
                        [CompetitionMatchStatus::Completed, CompetitionMatchStatus::AwaitingResult],
                    ], true);

                if (! $resultTransition && (! $match->lifecycleTransitionAuthorized || ($match->isDirty('status') && ! $current->canTransitionTo($match->status)))) {
                    throw ValidationException::withMessages(['status' => 'Perubahan status pertandingan harus melalui alur resmi.']);
                }

                $match->lifecycleTransitionAuthorized = false;
                $match->resultLifecycleTransitionAuthorized = false;
            }

            $participantFields = [
                'competition_category_id', 'competition_group_id', 'competition_round_id', 'match_number',
                'home_source_type', 'home_entry_id', 'home_source_match_id',
                'away_source_type', 'away_entry_id', 'away_source_match_id',
            ];
            if ($match->exists && $match->getRawOriginal('status') !== CompetitionMatchStatus::Draft->value
                && $match->isDirty($participantFields)) {
                $dirty = array_keys($match->getDirty());
                $allowedDirty = array_values(array_intersect($dirty, ['home_entry_id', 'away_entry_id']));
                $onlyResolvedSourceSlotsChanged = $match->bracketResolutionAuthorized
                    && count($allowedDirty) === count(array_intersect($dirty, $participantFields))
                    && (! $match->isDirty('home_entry_id') || $match->home_source_type !== CompetitionMatchSlotSource::Direct)
                    && (! $match->isDirty('away_entry_id') || $match->away_source_type !== CompetitionMatchSlotSource::Direct)
                    && ! $match->isDirty(array_diff($participantFields, ['home_entry_id', 'away_entry_id']));

                if (! $onlyResolvedSourceSlotsChanged) {
                    throw ValidationException::withMessages(['match' => 'Struktur peserta hanya dapat diubah pada draf pertandingan atau melalui resolusi sumber resmi.']);
                }

                $match->bracketResolutionAuthorized = false;
            }
        });

        static::deleting(function (CompetitionMatch $match): void {
            if (! $match->safeDeletionAuthorized) {
                throw ValidationException::withMessages(['match' => 'Pertandingan hanya dapat dihapus melalui alur aman.']);
            }

            $match->safeDeletionAuthorized = false;
        });
    }

    public function authorizeLifecycleTransition(): void
    {
        $this->lifecycleTransitionAuthorized = true;
    }

    public function authorizeSafeDeletion(): void
    {
        $this->safeDeletionAuthorized = true;
    }

    public function authorizeResultLifecycleTransition(): void
    {
        $this->resultLifecycleTransitionAuthorized = true;
    }

    public function authorizeBracketResolution(): void
    {
        $this->bracketResolutionAuthorized = true;
    }

    /** @return BelongsTo<CompetitionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(CompetitionCategory::class, 'competition_category_id');
    }

    /** @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('status', '!=', CompetitionMatchStatus::Draft->value)
            ->whereHas('category.competition', fn (Builder $competitionQuery): Builder => $competitionQuery->publiclyVisible());
    }

    /** @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeWithOfficialResult(Builder $query): Builder
    {
        return $query
            ->where('status', CompetitionMatchStatus::Completed->value)
            ->whereHas('result', fn (Builder $resultQuery): Builder => $resultQuery->confirmed());
    }

    /** @return BelongsTo<CompetitionGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CompetitionGroup::class, 'competition_group_id');
    }

    /** @return BelongsTo<CompetitionRound, $this> */
    public function round(): BelongsTo
    {
        return $this->belongsTo(CompetitionRound::class, 'competition_round_id');
    }

    /** @return BelongsTo<CompetitionBracketTie, $this> */
    public function bracketTie(): BelongsTo
    {
        return $this->belongsTo(CompetitionBracketTie::class, 'competition_bracket_tie_id');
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

    /** @return BelongsTo<self, $this> */
    public function homeSourceMatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'home_source_match_id');
    }

    /** @return BelongsTo<self, $this> */
    public function awaySourceMatch(): BelongsTo
    {
        return $this->belongsTo(self::class, 'away_source_match_id');
    }

    /** @return BelongsTo<Venue, $this> */
    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    /** @return HasMany<MatchLineup, $this> */
    public function lineups(): HasMany
    {
        return $this->hasMany(MatchLineup::class, 'competition_match_id');
    }

    /** @return HasMany<MatchEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(MatchEvent::class, 'competition_match_id');
    }

    /** @return HasMany<MatchEvent, $this> */
    public function orderedEvents(): HasMany
    {
        return $this->events()->inTimeline();
    }

    /** @return HasMany<MatchPenaltyKick, $this> */
    public function penaltyKicks(): HasMany
    {
        return $this->hasMany(MatchPenaltyKick::class, 'competition_match_id')->orderBy('kick_number');
    }

    /** @return HasOne<MatchResult, $this> */
    public function result(): HasOne
    {
        return $this->hasOne(MatchResult::class, 'competition_match_id');
    }
}
