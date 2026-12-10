<?php

namespace App\Models;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchEventType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property MatchEventType $type
 * @property int $minute
 * @property int|null $stoppage_minute
 * @property int $sequence_number
 * @property-read CompetitionMatch $match
 * @property-read CompetitionEntry $entry
 * @property-read CompetitionRoster|null $primaryRoster
 * @property-read CompetitionRoster|null $secondaryRoster
 */
class MatchEvent extends Model
{
    use HasUuids;

    protected bool $mutationAuthorized = false;

    protected bool $resultCorrectionAuthorized = false;

    protected $fillable = [
        'competition_entry_id', 'type', 'primary_competition_roster_id',
        'secondary_competition_roster_id', 'minute', 'stoppage_minute', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => MatchEventType::class,
            'minute' => 'integer',
            'stoppage_minute' => 'integer',
            'sequence_number' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MatchEvent $event): void {
            if (! $event->mutationAuthorized) {
                throw ValidationException::withMessages(['event' => 'Perubahan peristiwa pertandingan harus melalui alur resmi.']);
            }

            if (! $event->matchAllowsMutation()) {
                throw ValidationException::withMessages(['status' => 'Peristiwa hanya dapat diubah saat pertandingan berlangsung.']);
            }

            $event->mutationAuthorized = false;
            $event->resultCorrectionAuthorized = false;
        });

        static::deleting(function (MatchEvent $event): void {
            if (! $event->mutationAuthorized) {
                throw ValidationException::withMessages(['event' => 'Peristiwa hanya dapat dihapus melalui alur resmi.']);
            }

            if (! $event->matchAllowsMutation()) {
                throw ValidationException::withMessages(['status' => 'Peristiwa hanya dapat diubah saat pertandingan berlangsung.']);
            }

            $event->mutationAuthorized = false;
            $event->resultCorrectionAuthorized = false;
        });
    }

    private function matchAllowsMutation(): bool
    {
        $allowedStatuses = $this->resultCorrectionAuthorized
            ? [CompetitionMatchStatus::Live->value, CompetitionMatchStatus::AwaitingResult->value]
            : [CompetitionMatchStatus::Live->value];

        return CompetitionMatch::query()->whereKey($this->competition_match_id)
            ->whereIn('status', $allowedStatuses)->exists();
    }

    public function authorizeMutation(): void
    {
        $this->mutationAuthorized = true;
    }

    /**
     * Mengizinkan pencatatan gol saat pertandingan menunggu hasil, hanya dari alur input hasil resmi.
     */
    public function authorizeResultCorrection(): void
    {
        $this->mutationAuthorized = true;
        $this->resultCorrectionAuthorized = true;
    }

    /** @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeInTimeline(Builder $query): Builder
    {
        return $query->orderBy('minute')
            ->orderByRaw('CASE WHEN stoppage_minute IS NULL THEN 0 ELSE 1 END')
            ->orderBy('stoppage_minute')
            ->orderBy('sequence_number');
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
    public function primaryRoster(): BelongsTo
    {
        return $this->belongsTo(CompetitionRoster::class, 'primary_competition_roster_id');
    }

    /** @return BelongsTo<CompetitionRoster, $this> */
    public function secondaryRoster(): BelongsTo
    {
        return $this->belongsTo(CompetitionRoster::class, 'secondary_competition_roster_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'created_by_lts_user_id');
    }
}
