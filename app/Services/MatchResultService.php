<?php

namespace App\Services;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchSlotSource;
use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchResultDecisionMethod;
use App\Enums\MatchResultOutcome;
use App\Enums\MatchResultStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\LtsUser;
use App\Models\MatchResult;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MatchResultService
{
    public function __construct(
        private readonly MatchEventScoreProjection $projection,
        private readonly StandingsService $standings,
        private readonly PlayerStatisticsService $playerStatistics,
        private readonly CompetitionBracketService $brackets,
        private readonly CompetitionMatchService $matches,
        private readonly CompetitionCategoryFinishService $finish,
    ) {}

    /** @param array<string, mixed> $data */
    public function saveDraft(CompetitionMatch $match, array $data, LtsUser $actor): MatchResult
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($match, $data, $actor): MatchResult {
            $lockedMatch = $this->lockMatch($match);
            $this->ensureMatchStatus($lockedMatch, CompetitionMatchStatus::AwaitingResult);
            $validated = $this->validateResultData($data, $lockedMatch);
            $result = MatchResult::query()->lockForUpdate()
                ->where('competition_match_id', $lockedMatch->getKey())->first();

            if ($result?->status === MatchResultStatus::Confirmed) {
                throw ValidationException::withMessages(['result' => 'Hasil terkonfirmasi harus dibuka kembali sebelum dikoreksi.']);
            }

            $result ??= new MatchResult;
            $result->competition_match_id = $lockedMatch->getKey();
            $result->forceFill($validated);
            $result->authorizeMutation();
            $result->save();

            if (array_key_exists('actual_started_at', $data) || array_key_exists('actual_ended_at', $data)) {
                $this->matches->recordActualTimesForResult(
                    $lockedMatch,
                    $data['actual_started_at'] ?? null,
                    $data['actual_ended_at'] ?? null,
                    $actor,
                );
            }

            return $result;
        });
    }

    public function confirm(MatchResult $result, LtsUser $actor): MatchResult
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($result, $actor): MatchResult {
            $match = $this->lockMatchById((string) $result->competition_match_id);
            $this->ensureMatchStatus($match, CompetitionMatchStatus::AwaitingResult);
            $lockedResult = MatchResult::query()->lockForUpdate()->whereKey($result->getKey())->firstOrFail();

            if ($lockedResult->competition_match_id !== $match->getKey() || $lockedResult->status !== MatchResultStatus::Draft) {
                throw ValidationException::withMessages(['result' => 'Hanya draf hasil untuk pertandingan yang menunggu hasil dapat dikonfirmasi.']);
            }

            $this->validatePersistedResult($lockedResult, $match);
            $this->assertResolvedParticipants($match);
            $this->assertProjectionReconciled($match, $lockedResult);
            $this->lockCompetitionForMatch($match);
            $isBracketMatch = $match->competition_bracket_tie_id !== null;
            if ($isBracketMatch) {
                $this->brackets->resolveMatchResult($match, $lockedResult);
            }
            $dependents = $isBracketMatch ? new Collection : $this->lockDependents($match, false);
            $outcome = $lockedResult->outcome();

            if ($outcome === MatchResultOutcome::Draw && $dependents->isNotEmpty()) {
                throw ValidationException::withMessages(['result' => 'Hasil seri tidak dapat mengisi slot pemenang atau pihak kalah pada bagan. Masukkan hasil penentu yang telah disahkan.']);
            }

            if ($dependents->isNotEmpty()) {
                $this->resolveDependents($match, $dependents, $lockedResult);
            }

            $lockedResult->forceFill([
                'status' => MatchResultStatus::Confirmed,
                'confirmed_at' => now(),
                'confirmed_by_lts_user_id' => $actor->getKey(),
            ]);
            $lockedResult->authorizeMutation();
            $lockedResult->save();

            $match->status = CompetitionMatchStatus::Completed;
            $match->authorizeResultLifecycleTransition();
            $match->save();

            $this->standings->rebuildForMatch($match);
            $this->playerStatistics->rebuildCategory(CompetitionCategory::query()->findOrFail((string) $match->competition_category_id));
            app(SsbWorkflowNotificationService::class)->competitionMatchChanged((string) $match->getKey(), 'completed');

            return $lockedResult->refresh();
        });
    }

    public const WALKOVER_SCORE = 3;

    /**
     * Awards an unplayed match to the opponent of a disqualified entry (3-0) and marks it completed.
     * Standings, statistics and bracket ties are left to the caller, who also authorizes the actor.
     */
    public function confirmWalkover(CompetitionMatch $match, CompetitionEntry $winner, string $note, LtsUser $actor): MatchResult
    {
        return DB::transaction(function () use ($match, $winner, $note, $actor): MatchResult {
            $locked = $this->lockMatch($match);

            if (! in_array($locked->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true)) {
                throw ValidationException::withMessages(['status' => "Pertandingan #{$locked->match_number} sudah dimulai atau selesai sehingga tidak dapat diberikan sebagai menang WO."]);
            }

            $winnerIsHome = $locked->home_entry_id === $winner->getKey();
            if (! $winnerIsHome && $locked->away_entry_id !== $winner->getKey()) {
                throw ValidationException::withMessages(['participants' => 'Pemenang WO harus peserta pada pertandingan ini.']);
            }

            foreach ([CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult] as $step) {
                if ($locked->status === $step) {
                    continue;
                }

                $locked->status = $step;
                $locked->status_reason = null;
                $locked->authorizeLifecycleTransition();
                $locked->save();
            }

            $result = new MatchResult;
            $result->competition_match_id = $locked->getKey();
            $result->forceFill([
                'home_score' => $winnerIsHome ? self::WALKOVER_SCORE : 0,
                'away_score' => $winnerIsHome ? 0 : self::WALKOVER_SCORE,
                'decision_method' => MatchResultDecisionMethod::RegularTime,
                'extra_time_played' => false,
                'is_walkover' => true,
                'discrepancy_reason' => $note,
                'notes' => $note,
            ]);
            $result->authorizeMutation();
            $result->save();

            $dependents = $locked->competition_bracket_tie_id === null ? $this->lockDependents($locked, false) : new Collection;
            if ($dependents->isNotEmpty()) {
                $this->resolveDependents($locked, $dependents, $result);
            }

            $result->forceFill([
                'status' => MatchResultStatus::Confirmed,
                'confirmed_at' => now(),
                'confirmed_by_lts_user_id' => $actor->getKey(),
            ]);
            $result->authorizeMutation();
            $result->save();

            $locked->status = CompetitionMatchStatus::Completed;
            $locked->authorizeResultLifecycleTransition();
            $locked->save();
            app(SsbWorkflowNotificationService::class)->competitionMatchChanged(
                (string) $locked->getKey(),
                'completed',
                $winnerIsHome ? $locked->away_entry_id : $locked->home_entry_id,
            );

            return $result->refresh();
        });
    }

    public function reopen(MatchResult $result, string $reason, LtsUser $actor): MatchResult
    {
        $this->authorize($actor);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reopen_reason' => 'Alasan membuka kembali hasil wajib diisi.']);
        }

        return DB::transaction(function () use ($result, $reason, $actor): MatchResult {
            $match = $this->lockMatchById((string) $result->competition_match_id);
            $this->ensureMatchStatus($match, CompetitionMatchStatus::Completed);
            $lockedResult = MatchResult::query()->lockForUpdate()->whereKey($result->getKey())->firstOrFail();

            if ($lockedResult->competition_match_id !== $match->getKey() || $lockedResult->status !== MatchResultStatus::Confirmed) {
                throw ValidationException::withMessages(['result' => 'Hanya hasil resmi yang dapat dibuka kembali.']);
            }

            $this->assertLeaguePhaseStillOpen($match);
            $dependents = $this->lockDependents($match, true);
            $this->lockCompetitionForMatch($match);
            $dependents = $this->lockDependents($match, true);
            $this->assertDependentsCanBeReopened($dependents);
            if ($match->competition_bracket_tie_id !== null) {
                $this->brackets->reopenMatchResult($match);
            }
            $this->finish->clearLeagueOnResultReopen($match);
            $this->clearResolvedDependentSlots($match, $dependents);

            $lockedResult->forceFill([
                'status' => MatchResultStatus::Draft,
                'confirmed_at' => null,
                'confirmed_by_lts_user_id' => null,
                'reopened_at' => now(),
                'reopened_by_lts_user_id' => $actor->getKey(),
                'reopen_reason' => $reason,
            ]);
            $lockedResult->authorizeReopen();
            $lockedResult->save();
            app(SsbWorkflowNotificationService::class)->competitionMatchChanged((string) $match->getKey(), 'reopened');

            $match->status = CompetitionMatchStatus::AwaitingResult;
            $match->authorizeResultLifecycleTransition();
            $match->save();

            $this->standings->rebuildForMatch($match);
            $this->playerStatistics->rebuildCategory(CompetitionCategory::query()->findOrFail((string) $match->competition_category_id));

            return $lockedResult->refresh();
        });
    }

    /** @param array<string, mixed> $data
     * @return array{home_score: int, away_score: int, decision_method: MatchResultDecisionMethod, extra_time_played: bool, home_penalty_score: int|null, away_penalty_score: int|null, evidence_path: string|null, discrepancy_reason: string|null, notes: string|null}
     */
    private function validateResultData(array $data, ?CompetitionMatch $match = null): array
    {
        if (($data['decision_method'] ?? null) instanceof MatchResultDecisionMethod) {
            $data['decision_method'] = $data['decision_method']->value;
        }

        $legacyMethod = MatchResultDecisionMethod::tryFrom((string) ($data['decision_method'] ?? ''));
        $extraTimePlayed = filter_var($data['extra_time_played'] ?? ($legacyMethod === MatchResultDecisionMethod::ExtraTime), FILTER_VALIDATE_BOOL);
        $penaltiesPlayed = filter_var($data['penalties_played'] ?? ($legacyMethod === MatchResultDecisionMethod::Penalties), FILTER_VALIDATE_BOOL);

        $validator = Validator::make($data, [
            'home_score' => ['required', 'integer', 'min:0'],
            'away_score' => ['required', 'integer', 'min:0'],
            'extra_time_played' => ['nullable', 'boolean'],
            'penalties_played' => ['nullable', 'boolean'],
            'home_penalty_score' => ['nullable', 'integer', 'min:0'],
            'away_penalty_score' => ['nullable', 'integer', 'min:0'],
            'evidence_path' => ['nullable', 'string', 'max:500'],
            'actual_started_at' => ['nullable', 'date'],
            'actual_ended_at' => ['nullable', 'date', 'after_or_equal:actual_started_at'],
            'discrepancy_reason' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);
        $validated = $validator->validate();
        $homePenalties = $validated['home_penalty_score'] ?? null;
        $awayPenalties = $validated['away_penalty_score'] ?? null;

        if ($penaltiesPlayed) {
            if ($homePenalties === null || $awayPenalties === null || $homePenalties === $awayPenalties) {
                throw ValidationException::withMessages(['home_penalty_score' => 'Adu penalti memerlukan skor berbeda yang terisi untuk kedua peserta.']);
            }
            if ($match?->competition_bracket_tie_id === null && $validated['home_score'] !== $validated['away_score']) {
                throw ValidationException::withMessages(['home_penalty_score' => 'Adu penalti pada satu pertandingan memerlukan skor pertandingan yang seri.']);
            }
        } elseif ($homePenalties !== null || $awayPenalties !== null) {
            throw ValidationException::withMessages(['home_penalty_score' => 'Skor penalti hanya dapat diisi untuk keputusan Adu Penalti.']);
        }

        $method = $penaltiesPlayed
            ? MatchResultDecisionMethod::Penalties
            : ($extraTimePlayed ? MatchResultDecisionMethod::ExtraTime : MatchResultDecisionMethod::RegularTime);

        return [
            'home_score' => (int) $validated['home_score'],
            'away_score' => (int) $validated['away_score'],
            'decision_method' => $method,
            'extra_time_played' => $extraTimePlayed,
            'home_penalty_score' => $homePenalties === null ? null : (int) $homePenalties,
            'away_penalty_score' => $awayPenalties === null ? null : (int) $awayPenalties,
            'evidence_path' => filled($validated['evidence_path'] ?? null) ? trim($validated['evidence_path']) : null,
            'discrepancy_reason' => filled($validated['discrepancy_reason'] ?? null) ? trim($validated['discrepancy_reason']) : null,
            'notes' => filled($validated['notes'] ?? null) ? trim($validated['notes']) : null,
        ];
    }

    private function validatePersistedResult(MatchResult $result, CompetitionMatch $match): void
    {
        $this->validateResultData([
            'home_score' => $result->home_score,
            'away_score' => $result->away_score,
            'decision_method' => $result->decision_method->value,
            'extra_time_played' => $result->extra_time_played,
            'penalties_played' => $result->decision_method === MatchResultDecisionMethod::Penalties,
            'home_penalty_score' => $result->home_penalty_score,
            'away_penalty_score' => $result->away_penalty_score,
            'evidence_path' => $result->evidence_path,
            'discrepancy_reason' => $result->discrepancy_reason,
            'notes' => $result->notes,
        ], $match);
    }

    private function assertResolvedParticipants(CompetitionMatch $match): void
    {
        $entries = CompetitionEntry::query()->whereIn('id', [$match->home_entry_id, $match->away_entry_id])->get()->keyBy('id');

        if ($match->home_entry_id === null || $match->away_entry_id === null || $match->home_entry_id === $match->away_entry_id
            || $entries->count() !== 2 || $entries->contains(fn (CompetitionEntry $entry): bool => $entry->status !== CompetitionEntryStatus::Approved
                || $entry->competition_category_id !== $match->competition_category_id)) {
            throw ValidationException::withMessages(['participants' => 'Kedua peserta pertandingan harus sudah ditentukan, berbeda, disetujui, dan berada dalam kategori yang sama.']);
        }
    }

    private function assertProjectionReconciled(CompetitionMatch $match, MatchResult $result): void
    {
        $projection = $this->projection->forMatch($match);
        if (($projection['home_goals'] !== $result->home_score || $projection['away_goals'] !== $result->away_score)
            && blank($result->discrepancy_reason)) {
            throw ValidationException::withMessages(['discrepancy_reason' => 'Jelaskan perbedaan antara Skor sementara dari event dan hasil resmi sebelum mengonfirmasi.']);
        }
    }

    /** @return Collection<int, CompetitionMatch> */
    private function lockDependents(CompetitionMatch $match, bool $includeCancelled): Collection
    {
        $query = CompetitionMatch::query()
            ->where(function ($query) use ($match): void {
                $query->where('home_source_match_id', $match->getKey())->orWhere('away_source_match_id', $match->getKey());
            });

        if (! $includeCancelled) {
            $query->where('status', '!=', CompetitionMatchStatus::Cancelled->value);
        }

        $ids = $query->orderBy('id')->pluck('id')->all();

        return $ids === [] ? new Collection : CompetitionMatch::query()->lockForUpdate()->whereIn('id', $ids)->orderBy('id')->get();
    }

    /** @param Collection<int, CompetitionMatch> $dependents */
    private function resolveDependents(CompetitionMatch $source, Collection $dependents, MatchResult $result): void
    {
        foreach ($dependents as $dependent) {
            if (! in_array($dependent->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed], true)) {
                throw ValidationException::withMessages(['bracket' => "Pertandingan #{$dependent->match_number} sudah dimulai atau menunggu hasil sehingga slot bagan tidak dapat diubah."]);
            }

            $attributes = [];
            foreach (['home', 'away'] as $side) {
                if ($dependent->{"{$side}_source_match_id"} !== $source->getKey()) {
                    continue;
                }

                $entry = match ($dependent->{"{$side}_source_type"}) {
                    CompetitionMatchSlotSource::Winner => $result->winnerEntry(),
                    CompetitionMatchSlotSource::Loser => $result->loserEntry(),
                    CompetitionMatchSlotSource::Direct => null,
                };

                if ($entry === null) {
                    throw ValidationException::withMessages(['bracket' => 'Hasil seri tidak dapat mengisi slot pemenang atau pihak kalah pada bagan.']);
                }

                $attributes["{$side}_entry_id"] = $entry->getKey();
            }

            $homeId = $attributes['home_entry_id'] ?? $dependent->home_entry_id;
            $awayId = $attributes['away_entry_id'] ?? $dependent->away_entry_id;
            if ($homeId !== null && $awayId !== null && $homeId === $awayId) {
                throw ValidationException::withMessages(['bracket' => "Resolusi hasil akan membuat peserta yang sama berada di kedua sisi pertandingan #{$dependent->match_number}."]);
            }

            $dependent->forceFill($attributes);
            $dependent->authorizeBracketResolution();
            $dependent->save();
        }
    }

    /** @param Collection<int, CompetitionMatch> $dependents */
    private function assertDependentsCanBeReopened(Collection $dependents): void
    {
        foreach ($dependents as $dependent) {
            if (in_array($dependent->status, [CompetitionMatchStatus::Live, CompetitionMatchStatus::AwaitingResult, CompetitionMatchStatus::Completed], true)
                || $dependent->events()->exists() || $dependent->lineups()->exists()) {
                throw ValidationException::withMessages(['reopen_reason' => "Hasil tidak dapat dibuka kembali karena pertandingan turunan #{$dependent->match_number} sudah memiliki operasi yang harus dipertahankan."]);
            }

            if (! in_array($dependent->status, [CompetitionMatchStatus::Draft, CompetitionMatchStatus::Scheduled, CompetitionMatchStatus::Postponed, CompetitionMatchStatus::Cancelled], true)) {
                throw ValidationException::withMessages(['reopen_reason' => "Status pertandingan turunan #{$dependent->match_number} tidak aman untuk koreksi."]);
            }
        }
    }

    /** @param Collection<int, CompetitionMatch> $dependents */
    private function clearResolvedDependentSlots(CompetitionMatch $source, Collection $dependents): void
    {
        foreach ($dependents as $dependent) {
            $attributes = [];
            foreach (['home', 'away'] as $side) {
                if ($dependent->{"{$side}_source_match_id"} === $source->getKey()
                    && $dependent->{"{$side}_source_type"} !== CompetitionMatchSlotSource::Direct) {
                    $attributes["{$side}_entry_id"] = null;
                }
            }

            if ($attributes === []) {
                continue;
            }

            $dependent->forceFill($attributes);
            $dependent->authorizeBracketResolution();
            $dependent->save();
        }
    }

    private function lockMatch(CompetitionMatch $match): CompetitionMatch
    {
        return $this->lockMatchById((string) $match->getKey());
    }

    private function lockMatchById(string $id): CompetitionMatch
    {
        return CompetitionMatch::query()->lockForUpdate()->whereKey($id)->firstOrFail();
    }

    private function lockCompetitionForMatch(CompetitionMatch $match): void
    {
        $competitionId = (string) $match->category()->value('competition_id');
        Competition::query()->lockForUpdate()->findOrFail($competitionId);
    }

    private function ensureMatchStatus(CompetitionMatch $match, CompetitionMatchStatus $expected): void
    {
        if ($match->status !== $expected) {
            throw ValidationException::withMessages(['status' => 'Status pertandingan tidak sesuai untuk proses hasil resmi.']);
        }
    }

    private function assertLeaguePhaseStillOpen(CompetitionMatch $match): void
    {
        if ($match->competition_bracket_tie_id !== null) {
            return;
        }

        $closed = CompetitionCategory::query()->whereKey((string) $match->competition_category_id)
            ->whereNotNull('knockout_qualifier_count')->whereNotNull('group_phase_closed_at')->first();

        if ($closed !== null) {
            $first = ($closed->format() ?? CompetitionCategoryFormat::LeaguePlayoff)->firstPhaseName();

            throw ValidationException::withMessages(['reopen_reason' => "Fase {$first} sudah ditutup. Buka kembali fase {$first} dulu untuk mengoreksi hasil."]);
        }
    }

    private function authorize(LtsUser $actor): void
    {
        if (! $actor->is_active || ! $actor->hasPermission('results.manage')) {
            abort(403);
        }
    }
}
