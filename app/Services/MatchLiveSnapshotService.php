<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchEventType;
use App\Enums\MatchResultOutcome;
use App\Enums\MatchResultStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionMatch;
use App\Models\MatchEvent;
use App\Models\MatchResult;
use App\Support\TenantLogoStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class MatchLiveSnapshotService
{
    public function __construct(private readonly MatchEventScoreProjection $scoreProjection) {}

    /** @return array<string, mixed> */
    public function forMatch(CompetitionMatch $match): array
    {
        $record = $this->baseQuery()->findOrFail($match->getKey());
        $this->loadTimeline($record);
        $score = in_array($record->status, [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult], true)
            ? $this->scoreProjection->forMatch($record)
            : ['home_goals' => 0, 'away_goals' => 0, 'label' => 'Skor sementara'];

        return $this->present($record, $score);
    }

    /** @param array{competition?: string|null, category?: string|null, status?: string|null} $filters
     * @return list<array<string, mixed>>
     */
    public function monitor(array $filters = []): array
    {
        $query = $this->baseQuery()
            ->whereIn('status', [
                CompetitionMatchStatus::Live->value,
                CompetitionMatchStatus::AwaitingResult->value,
                CompetitionMatchStatus::Scheduled->value,
                CompetitionMatchStatus::Completed->value,
            ])
            ->where(function (Builder $query): void {
                $query->where('status', '!=', CompetitionMatchStatus::Scheduled->value)
                    ->orWhereNull('kickoff_at')
                    ->orWhere('kickoff_at', '>=', now());
            })
            ->when(filled($filters['competition'] ?? null), function (Builder $query) use ($filters): void {
                $query->whereHas('category.competition', fn (Builder $competitionQuery): Builder => $competitionQuery->whereKey($filters['competition']));
            })
            ->when(filled($filters['category'] ?? null), fn (Builder $query): Builder => $query->where('competition_category_id', $filters['category']))
            ->when(filled($filters['status'] ?? null), fn (Builder $query): Builder => $query->where('status', $filters['status']))
            ->orderByRaw("CASE status WHEN 'live' THEN 0 WHEN 'awaiting_result' THEN 1 WHEN 'scheduled' THEN 2 ELSE 3 END")
            ->orderByRaw('CASE WHEN status = ? THEN kickoff_at END ASC', [CompetitionMatchStatus::Scheduled->value])
            ->orderByRaw('CASE WHEN status = ? THEN kickoff_at END DESC', [CompetitionMatchStatus::Completed->value])
            ->orderBy('match_number')
            ->limit(60);

        return array_values($this->forMatches($query->get()));
    }

    /**
     * Menyusun snapshot sekaligus (batch) untuk sekumpulan pertandingan, mis. halaman tabel Match Monitor.
     *
     * @param  EloquentCollection<int, CompetitionMatch>  $matches
     * @return array<string, array<string, mixed>> snapshot per id pertandingan
     */
    public function forMatches(EloquentCollection $matches): array
    {
        $matches->loadMissing(['category.competition', 'group', 'round', 'homeEntry.tenant', 'awayEntry.tenant', 'venue', 'result']);
        $provisionalMatches = $matches->filter(fn (CompetitionMatch $match): bool => in_array(
            $match->status,
            [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult],
            true,
        ));
        $scores = $this->scoreProjection->forMatches($provisionalMatches);
        $timelineMatches = $matches->filter(fn (CompetitionMatch $match): bool => in_array(
            $match->status,
            [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult, CompetitionMatchStatus::Completed],
            true,
        ));
        $this->loadTimelines($timelineMatches);

        return $matches
            ->mapWithKeys(fn (CompetitionMatch $match): array => [(string) $match->getKey() => $this->present($match, $scores[(string) $match->getKey()] ?? [
                'home_goals' => 0,
                'away_goals' => 0,
                'label' => 'Skor sementara',
            ])])
            ->all();
    }

    /** @return Collection<int, Competition> */
    public function competitions(): Collection
    {
        return Competition::query()->orderBy('name')->get(['id', 'name']);
    }

    /** @return Collection<int, CompetitionCategory> */
    public function categories(?string $competitionId): Collection
    {
        if (blank($competitionId)) {
            return collect();
        }

        return CompetitionCategory::query()
            ->where('competition_id', $competitionId)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'competition_id', 'name']);
    }

    /** @return Builder<CompetitionMatch> */
    private function baseQuery(): Builder
    {
        return CompetitionMatch::query()->with([
            'category.competition', 'group', 'round', 'homeEntry.tenant', 'awayEntry.tenant', 'venue',
            'result',
        ]);
    }

    private function loadTimeline(CompetitionMatch $match): void
    {
        if (in_array($match->status, [
            CompetitionMatchStatus::Live,
            CompetitionMatchStatus::AwaitingResult,
            CompetitionMatchStatus::Completed,
        ], true)) {
            $match->load($this->timelineRelations());
        }
    }

    /** @param Collection<int, CompetitionMatch> $matches */
    private function loadTimelines(Collection $matches): void
    {
        if ($matches->isNotEmpty()) {
            $matches->load($this->timelineRelations());
        }
    }

    /** @return list<string> */
    private function timelineRelations(): array
    {
        return [
            'orderedEvents.entry',
            'orderedEvents.primaryRoster.student',
            'orderedEvents.primaryRoster.entry',
            'orderedEvents.secondaryRoster.student',
            'penaltyKicks.roster.student',
        ];
    }

    /** @param array{home_goals: int, away_goals: int, label: string} $eventScore
     * @return array<string, mixed>
     */
    private function present(CompetitionMatch $match, array $eventScore): array
    {
        $status = $match->status;
        $provisional = in_array($status, [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult], true);
        $officialResult = $status === CompetitionMatchStatus::Completed
            && $match->result?->status === MatchResultStatus::Confirmed;
        $hasScore = $provisional || $officialResult;
        $homeScore = $provisional ? $eventScore['home_goals'] : ($officialResult ? $match->result->home_score : null);
        $awayScore = $provisional ? $eventScore['away_goals'] : ($officialResult ? $match->result->away_score : null);
        $awaitingOfficialResult = $status === CompetitionMatchStatus::AwaitingResult;
        $scoreState = $provisional ? 'provisional' : ($officialResult ? 'official' : null);
        $scoreLabel = $awaitingOfficialResult
            ? 'Menunggu hasil resmi · Skor sementara'
            : ($provisional ? 'Skor sementara' : ($officialResult ? 'Hasil resmi' : null));
        $timelineEvents = $match->relationLoaded('orderedEvents') ? $match->orderedEvents : collect();

        return [
            'match' => [
                'id' => (string) $match->getKey(),
                'status' => $status->value,
                'status_label' => $status->getLabel(),
                'number' => $match->match_number,
            ],
            'competition' => [
                'name' => $match->category->competition->name,
                'category' => $match->category->name,
                'stage' => $match->group?->name ?? $match->round?->name,
            ],
            'home' => ['name' => $match->homeEntry?->display_name ?? 'Peserta belum ditentukan', 'score' => $homeScore, 'logo' => TenantLogoStorage::url($match->homeEntry?->tenant?->logo_path)],
            'away' => ['name' => $match->awayEntry?->display_name ?? 'Peserta belum ditentukan', 'score' => $awayScore, 'logo' => TenantLogoStorage::url($match->awayEntry?->tenant?->logo_path)],
            'score_state' => $scoreState,
            'winner' => $officialResult ? $this->winnerSide($match->result) : null,
            'score_label' => $scoreLabel,
            'walkover' => $officialResult && $match->result->is_walkover ? $this->walkoverLabel($match) : null,
            'awaiting_official_result' => $awaitingOfficialResult,
            'penalties' => $officialResult && $match->result->decision_method->value === 'penalties'
                ? ['home' => $match->result->home_penalty_score, 'away' => $match->result->away_penalty_score]
                : null,
            'penalty_rounds' => $officialResult && $match->result->decision_method->value === 'penalties'
                ? $this->penaltyRounds($match)
                : [],
            'kickoff_at' => $match->kickoff_at?->toIso8601String(),
            'venue' => $match->venue?->name,
            'polling_required' => in_array($status, [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult], true),
            'events' => $hasScore || $awaitingOfficialResult || $officialResult
                ? $timelineEvents->map(fn ($event): array => $this->presentEvent($event, $match))->all()
                : [],
            'updated_at' => collect([$match->updated_at, $match->result?->updated_at, $timelineEvents->max('updated_at')])
                ->filter()
                ->max()
                ?->toIso8601String(),
        ];
    }

    private function walkoverLabel(CompetitionMatch $match): string
    {
        $loser = $match->result->outcome() === MatchResultOutcome::HomeWin ? $match->awayEntry : $match->homeEntry;

        return 'Menang WO · ' . ($loser?->display_name ?? 'Lawan') . ' didiskualifikasi';
    }

    /** @return 'home'|'away'|'draw' */
    private function winnerSide(MatchResult $result): string
    {
        return match ($result->outcome()) {
            MatchResultOutcome::HomeWin => 'home',
            MatchResultOutcome::AwayWin => 'away',
            MatchResultOutcome::Draw => 'draw',
        };
    }

    /** @return array<string, mixed> */
    private function presentEvent(MatchEvent $event, CompetitionMatch $match): array
    {
        $type = $event->type;
        $playerName = $event->primaryRoster?->studentName();
        $secondaryPlayerName = $event->secondaryRoster?->studentName();

        return [
            'minute' => $event->minute,
            'stoppage_minute' => $event->stoppage_minute,
            'sequence' => $event->sequence_number,
            'type' => $type->value,
            'type_label' => $type->getLabel(),
            'side' => match ((string) $event->competition_entry_id) {
                (string) $match->home_entry_id => 'home',
                (string) $match->away_entry_id => 'away',
                default => null,
            },
            'team_name' => $event->entry?->display_name,
            'actor_team_name' => $event->primaryRoster?->entry?->display_name,
            'player_name' => $playerName,
            'secondary_player_name' => $secondaryPlayerName,
            'is_own_goal' => $type === MatchEventType::OwnGoal,
            'is_penalty_goal' => $type === MatchEventType::PenaltyGoal,
        ];
    }

    /**
     * Tendangan adu penalti dikelompokkan per ronde: satu tendangan tiap tim per ronde.
     *
     * @return list<array{round: int, home: array{player_name: string|null, scored: bool}|null, away: array{player_name: string|null, scored: bool}|null}>
     */
    private function penaltyRounds(CompetitionMatch $match): array
    {
        if (! $match->relationLoaded('penaltyKicks')) {
            return [];
        }

        $rounds = [];

        foreach ($match->penaltyKicks as $kick) {
            $round = intdiv($kick->kick_number - 1, 2) + 1;
            $side = (string) $kick->competition_entry_id === (string) $match->home_entry_id ? 'home' : 'away';
            $rounds[$round] ??= ['round' => $round, 'home' => null, 'away' => null];
            $rounds[$round][$side] = ['player_name' => $kick->roster->studentName(), 'scored' => $kick->is_scored];
        }

        return array_values($rounds);
    }
}
