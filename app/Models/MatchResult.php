<?php

namespace App\Models;

use App\Enums\MatchResultDecisionMethod;
use App\Enums\MatchResultOutcome;
use App\Enums\MatchResultStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * @property MatchResultStatus $status
 * @property MatchResultDecisionMethod $decision_method
 * @property int $home_score
 * @property int $away_score
 * @property int|null $home_penalty_score
 * @property int|null $away_penalty_score
 * @property bool $is_walkover
 * @property CarbonImmutable|null $confirmed_at
 * @property-read CompetitionMatch $match
 */
class MatchResult extends Model
{
    /** @use HasFactory<\Database\Factories\MatchResultFactory> */
    use HasFactory;

    use HasUuids;

    protected bool $mutationAuthorized = false;

    protected bool $reopenAuthorized = false;

    protected $fillable = [
        'home_score', 'away_score', 'decision_method', 'home_penalty_score', 'away_penalty_score',
        'extra_time_played', 'evidence_path', 'discrepancy_reason', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => MatchResultStatus::class,
            'decision_method' => MatchResultDecisionMethod::class,
            'home_score' => 'integer',
            'away_score' => 'integer',
            'extra_time_played' => 'boolean',
            'is_walkover' => 'boolean',
            'home_penalty_score' => 'integer',
            'away_penalty_score' => 'integer',
            'confirmed_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MatchResult $result): void {
            $result->status = MatchResultStatus::Draft;
            $result->mutationAuthorized = true;
        });

        static::saving(function (MatchResult $result): void {
            if (! $result->mutationAuthorized) {
                throw ValidationException::withMessages(['result' => 'Perubahan hasil harus melalui alur resmi.']);
            }

            if ($result->exists) {
                $current = MatchResultStatus::from($result->getRawOriginal('status'));
                $statusChanged = $result->isDirty('status');

                if ($current === MatchResultStatus::Confirmed && ! $result->reopenAuthorized) {
                    throw ValidationException::withMessages(['result' => 'Hasil terkonfirmasi hanya dapat diubah melalui alur koreksi.']);
                }

                if ($statusChanged && ! in_array([$current, $result->status], [
                    [MatchResultStatus::Draft, MatchResultStatus::Confirmed],
                    [MatchResultStatus::Confirmed, MatchResultStatus::Draft],
                ], true)) {
                    throw ValidationException::withMessages(['status' => 'Perubahan status hasil tidak valid.']);
                }
            }

            $result->mutationAuthorized = false;
            $result->reopenAuthorized = false;
        });

        static::deleting(function (): never {
            throw ValidationException::withMessages(['result' => 'Hasil pertandingan tidak dapat dihapus.']);
        });
    }

    public function authorizeMutation(): void
    {
        $this->mutationAuthorized = true;
    }

    public function authorizeReopen(): void
    {
        $this->mutationAuthorized = true;
        $this->reopenAuthorized = true;
    }

    /** @param Builder<self> $query
     * @return Builder<self>
     */
    public function scopeConfirmed(Builder $query): Builder
    {
        return $query->where('status', MatchResultStatus::Confirmed->value);
    }

    public function isOfficial(): bool
    {
        return $this->status === MatchResultStatus::Confirmed;
    }

    public function outcome(): MatchResultOutcome
    {
        $homeScore = $this->home_score;
        $awayScore = $this->away_score;

        if ($this->decision_method === MatchResultDecisionMethod::Penalties) {
            $homeScore = $this->home_penalty_score;
            $awayScore = $this->away_penalty_score;
        }

        return match (true) {
            $homeScore > $awayScore => MatchResultOutcome::HomeWin,
            $homeScore < $awayScore => MatchResultOutcome::AwayWin,
            default => MatchResultOutcome::Draw,
        };
    }

    public function winnerEntry(): ?CompetitionEntry
    {
        return match ($this->outcome()) {
            MatchResultOutcome::HomeWin => $this->match->homeEntry,
            MatchResultOutcome::AwayWin => $this->match->awayEntry,
            MatchResultOutcome::Draw => null,
        };
    }

    public function loserEntry(): ?CompetitionEntry
    {
        return match ($this->outcome()) {
            MatchResultOutcome::HomeWin => $this->match->awayEntry,
            MatchResultOutcome::AwayWin => $this->match->homeEntry,
            MatchResultOutcome::Draw => null,
        };
    }

    /** @return BelongsTo<CompetitionMatch, $this> */
    public function match(): BelongsTo
    {
        return $this->belongsTo(CompetitionMatch::class, 'competition_match_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'confirmed_by_lts_user_id');
    }

    /** @return BelongsTo<LtsUser, $this> */
    public function reopenedBy(): BelongsTo
    {
        return $this->belongsTo(LtsUser::class, 'reopened_by_lts_user_id');
    }
}
