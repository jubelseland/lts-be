<?php

namespace App\Services;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Enums\MatchResultStatus;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\LtsUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records and clears the champion, runner-up and third place of an age group.
 */
class CompetitionCategoryFinishService
{
    private const array PODIUM_COLUMNS = ['champion_entry_id', 'runner_up_entry_id', 'third_place_entry_id'];

    private const CLEARED = [
        'champion_entry_id' => null,
        'runner_up_entry_id' => null,
        'third_place_entry_id' => null,
        'finished_at' => null,
        'finished_by_lts_user_id' => null,
    ];

    /**
     * Recomputes the podium of a knockout age group from the current state of its bracket.
     *
     * The age group counts as finished once the final and, when present, the third place match have winners.
     */
    public function syncKnockoutPodium(CompetitionBracketTie $tie): void
    {
        $ties = CompetitionBracketTie::query()
            ->where('competition_bracket_id', $tie->competition_bracket_id)
            ->with('round')
            ->get();
        $finalOrder = $ties->filter(fn (CompetitionBracketTie $candidate): bool => $candidate->round->kind === CompetitionRoundKind::Knockout)
            ->max(fn (CompetitionBracketTie $candidate): int => (int) $candidate->round->sort_order);
        $final = $ties->first(fn (CompetitionBracketTie $candidate): bool => $candidate->round->kind === CompetitionRoundKind::Knockout
            && (int) $candidate->round->sort_order === (int) $finalOrder);
        $thirdPlace = $ties->first(fn (CompetitionBracketTie $candidate): bool => $candidate->round->kind === CompetitionRoundKind::Placement);
        $categoryId = $this->categoryIdForTie($tie);

        if ($final?->winner_entry_id === null) {
            $this->updateCategory($categoryId, self::CLEARED);

            return;
        }

        $isFinished = $thirdPlace === null || $thirdPlace->winner_entry_id !== null;
        $currentFinishedAt = CompetitionCategory::query()->whereKey($categoryId)->value('finished_at');

        $this->updateCategory($categoryId, [
            'champion_entry_id' => $final->winner_entry_id,
            'runner_up_entry_id' => $final->winner_entry_id === $final->home_entry_id ? $final->away_entry_id : $final->home_entry_id,
            'third_place_entry_id' => $thirdPlace?->winner_entry_id,
            'finished_at' => $isFinished ? ($currentFinishedAt ?? now()) : null,
            'finished_by_lts_user_id' => null,
        ]);
    }

    /**
     * Explains why the league cannot be closed yet, or null when it can.
     */
    public function leagueFinishBlocker(CompetitionCategory $category): ?string
    {
        if ($category->format()?->hasTwoPhases() === true) {
            return $this->twoPhaseFinishMessage($category);
        }

        if ($category->format() !== CompetitionCategoryFormat::League) {
            return 'Tutup liga hanya untuk format Liga.';
        }

        if ($category->isFinished()) {
            return 'Liga ini sudah ditutup.';
        }

        if ($category->groups()->exists()) {
            return 'Liga dengan grup ditutup dengan memilih juara secara manual.';
        }

        if (! $this->playableMatches($category)->exists()) {
            return 'Belum ada pertandingan di liga ini.';
        }

        $pendingCount = $this->pendingResultCount($category);

        if ($pendingCount > 0) {
            return "Masih ada {$pendingCount} pertandingan yang belum punya hasil resmi.";
        }

        $topThreeTied = CompetitionStanding::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNull('competition_group_id')
            ->where('rank', '<=', 3)
            ->where('is_tied', true)
            ->exists();

        if ($topThreeTied) {
            return 'Ada tim dengan nilai sama persis di peringkat 1–3. Putuskan urutannya di menu Klasemen.';
        }

        return null;
    }

    /**
     * Explains why a grouped league cannot be closed with a manually chosen podium yet, or null when it can.
     */
    public function manualFinishBlocker(CompetitionCategory $category): ?string
    {
        if ($category->format()?->hasTwoPhases() === true) {
            return $this->twoPhaseFinishMessage($category);
        }

        if ($category->format() !== CompetitionCategoryFormat::League) {
            return 'Tutup liga hanya untuk format Liga.';
        }

        if ($category->isFinished()) {
            return 'Liga ini sudah ditutup.';
        }

        if (! $category->groups()->exists()) {
            return 'Liga tanpa grup ditutup otomatis dari klasemen.';
        }

        if (! $this->playableMatches($category)->exists()) {
            return 'Belum ada pertandingan di liga ini.';
        }

        $pendingCount = $this->pendingResultCount($category);

        return $pendingCount > 0 ? "Masih ada {$pendingCount} pertandingan yang belum punya hasil resmi." : null;
    }

    private function twoPhaseFinishMessage(CompetitionCategory $category): string
    {
        $format = $category->format();

        return $format === CompetitionCategoryFormat::GroupKnockout
            ? 'Juara ditentukan lewat babak knockout. Tutup fase grup lalu mainkan knockout.'
            : 'Juara ditentukan lewat playoff. Tutup fase liga lalu mainkan playoff.';
    }

    /**
     * Matches that are not cancelled and still lack a confirmed official result.
     */
    public function pendingResultCount(CompetitionCategory $category): int
    {
        return $this->playableMatches($category)
            ->where(fn (Builder $query): Builder => $query
                ->where('status', '!=', CompetitionMatchStatus::Completed->value)
                ->orWhereDoesntHave('result', fn (Builder $result): Builder => $result->where('status', MatchResultStatus::Confirmed->value)))
            ->count();
    }

    /** @return Builder<CompetitionMatch> */
    private function playableMatches(CompetitionCategory $category): Builder
    {
        return CompetitionMatch::query()
            ->where('competition_category_id', $category->getKey())
            ->where('status', '!=', CompetitionMatchStatus::Cancelled->value);
    }

    public function finishLeague(CompetitionCategory $category, LtsUser $actor): CompetitionCategory
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($category, $actor): CompetitionCategory {
            $locked = CompetitionCategory::query()->lockForUpdate()->with('competition')->findOrFail((string) $category->getKey());
            $blocker = $this->leagueFinishBlocker($locked);

            if ($blocker !== null) {
                throw ValidationException::withMessages(['category' => $blocker]);
            }

            $podium = CompetitionStanding::query()
                ->where('competition_category_id', $locked->getKey())
                ->whereNull('competition_group_id')
                ->where('rank', '<=', 3)
                ->orderBy('rank')
                ->pluck('competition_entry_id')
                ->values();

            $this->updateCategory((string) $locked->getKey(), [
                'champion_entry_id' => $podium->get(0),
                'runner_up_entry_id' => $podium->get(1),
                'third_place_entry_id' => $podium->get(2),
                'finished_at' => now(),
                'finished_by_lts_user_id' => $actor->getKey(),
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Closes a league that uses groups by recording a podium the organiser chose.
     */
    public function finishLeagueManually(CompetitionCategory $category, LtsUser $actor, string $championId, string $runnerUpId, ?string $thirdPlaceId): CompetitionCategory
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($category, $actor, $championId, $runnerUpId, $thirdPlaceId): CompetitionCategory {
            $locked = CompetitionCategory::query()->lockForUpdate()->with('competition')->findOrFail((string) $category->getKey());
            $blocker = $this->manualFinishBlocker($locked);

            if ($blocker !== null) {
                throw ValidationException::withMessages(['category' => $blocker]);
            }

            $picked = array_values(array_filter([$championId, $runnerUpId, $thirdPlaceId], fn (?string $id): bool => $id !== null && $id !== ''));
            $approvedCount = $locked->entries()->approved()->whereIn('id', $picked)->count();

            if (count($picked) !== count(array_unique($picked)) || $approvedCount !== count($picked)) {
                throw ValidationException::withMessages(['champion_entry_id' => 'Pilih tim berbeda dari kelompok usia ini untuk setiap peringkat.']);
            }

            $this->updateCategory((string) $locked->getKey(), [
                'champion_entry_id' => $championId,
                'runner_up_entry_id' => $runnerUpId,
                'third_place_entry_id' => $thirdPlaceId === '' ? null : $thirdPlaceId,
                'finished_at' => now(),
                'finished_by_lts_user_id' => $actor->getKey(),
            ]);

            return $locked->refresh();
        });
    }

    public function reopenLeague(CompetitionCategory $category, LtsUser $actor): CompetitionCategory
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($category): CompetitionCategory {
            $locked = CompetitionCategory::query()->lockForUpdate()->with('competition')->findOrFail((string) $category->getKey());

            if ($locked->format() !== CompetitionCategoryFormat::League) {
                throw ValidationException::withMessages(['category' => 'Tutup liga hanya untuk format Liga.']);
            }

            if ($locked->competition->status === CompetitionStatus::Completed) {
                throw ValidationException::withMessages(['category' => 'Kompetisi sudah selesai. Liga tidak bisa dibuka kembali.']);
            }

            if (! $locked->isFinished()) {
                throw ValidationException::withMessages(['category' => 'Liga ini belum ditutup.']);
            }

            $this->updateCategory((string) $locked->getKey(), self::CLEARED);

            return $locked->refresh();
        });
    }

    /**
     * A corrected league result invalidates the recorded podium.
     */
    public function clearLeagueOnResultReopen(CompetitionMatch $match): void
    {
        if ($match->competition_bracket_tie_id !== null) {
            return;
        }

        CompetitionCategory::query()
            ->whereKey((string) $match->competition_category_id)
            ->whereNotNull('finished_at')
            ->update(self::CLEARED);
    }

    private function categoryIdForTie(CompetitionBracketTie $tie): string
    {
        return (string) $tie->bracket()->value('competition_category_id');
    }

    /**
     * The podium is written again after every final or placement result, so an SSB hears only about a place that is new.
     * Nothing is announced before the age group is finished, because the title is not listed on the SSB page until then.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function updateCategory(string $categoryId, array $attributes): void
    {
        $previous = CompetitionCategory::query()->whereKey($categoryId)->first([...self::PODIUM_COLUMNS, 'finished_at']);
        CompetitionCategory::query()->whereKey($categoryId)->update($attributes);

        if (($attributes['finished_at'] ?? null) === null) {
            return;
        }

        $wasFinished = $previous?->finished_at !== null;

        foreach (self::PODIUM_COLUMNS as $index => $column) {
            $entryId = $attributes[$column] ?? null;

            if ($entryId !== null && (! $wasFinished || (string) $entryId !== (string) $previous->getAttribute($column))) {
                app(SsbWorkflowNotificationService::class)->competitionPodiumDecided((string) $entryId, $index + 1);
            }
        }
    }

    private function authorize(LtsUser $actor): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('competitions.manage'), 403);
    }
}
