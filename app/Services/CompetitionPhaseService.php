<?php

namespace App\Services;

use App\Enums\CompetitionBracketStatus;
use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionBracket;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\LtsUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closes and reopens the first phase (the league or the group stage) of an age group that continues into a knockout.
 */
class CompetitionPhaseService
{
    private const CLEARED_PODIUM = [
        'champion_entry_id' => null,
        'runner_up_entry_id' => null,
        'third_place_entry_id' => null,
        'finished_at' => null,
        'finished_by_lts_user_id' => null,
    ];

    public function __construct(
        private readonly CompetitionBracketService $brackets,
        private readonly CompetitionCategoryFinishService $finish,
        private readonly StandingsService $standings,
        private readonly CompetitionGroupQualificationService $groupQualification,
    ) {}

    /**
     * Explains why the first phase cannot be closed yet, or null when it can.
     */
    public function closeBlocker(CompetitionCategory $category): ?string
    {
        $format = $category->format();

        if ($format?->hasTwoPhases() !== true) {
            return 'Tutup fase liga hanya untuk format Liga lalu playoff.';
        }

        $first = $format->firstPhaseName();

        if ($category->isFirstPhaseClosed()) {
            return "Fase {$first} ini sudah ditutup.";
        }

        if ($category->competition()->first()?->status !== CompetitionStatus::Active) {
            return "Kompetisi harus sudah berjalan untuk menutup fase {$first}.";
        }

        if (! $this->leagueMatches($category)->exists()) {
            return $format === CompetitionCategoryFormat::GroupKnockout ? 'Belum ada pertandingan di fase grup ini.' : 'Belum ada pertandingan di liga ini.';
        }

        $pendingCount = $this->finish->pendingResultCount($category);

        if ($pendingCount > 0) {
            return "Masih ada {$pendingCount} pertandingan yang belum punya hasil resmi.";
        }

        $qualifierCount = (int) $category->knockout_qualifier_count;
        $approvedCount = $category->entries()->approved()->count();

        if ($approvedCount < $qualifierCount) {
            return "Jumlah tim disetujui ({$approvedCount}) kurang dari jumlah tim lolos ({$qualifierCount}).";
        }

        if ($format === CompetitionCategoryFormat::GroupKnockout) {
            return $this->groupQualification->structureBlocker($category) ?? $this->groupQualification->lineBlocker($category);
        }

        if ($this->tieCrossesQualificationLine($category, $qualifierCount)) {
            return "Ada tim dengan nilai sama persis di garis lolos (peringkat {$qualifierCount} dan " . ($qualifierCount + 1) . '). Putuskan urutannya di menu Klasemen.';
        }

        return null;
    }

    /**
     * The teams that would qualify, best first, with the ones that skip the first knockout round marked.
     *
     * @return Collection<int, array{rank: int, entry: CompetitionEntry, group: ?CompetitionGroup, reason: string, advances_directly: bool}>
     */
    public function qualifiers(CompetitionCategory $category): Collection
    {
        if ($category->format() === CompetitionCategoryFormat::GroupKnockout) {
            return $this->groupQualification->qualifiers($category);
        }

        $qualifierCount = (int) $category->knockout_qualifier_count;
        $slots = 2;
        while ($slots < $qualifierCount) {
            $slots *= 2;
        }
        $byeCount = $slots - $qualifierCount;

        return CompetitionStanding::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNull('competition_group_id')
            ->where('rank', '<=', $qualifierCount)
            ->with('entry')
            ->orderBy('rank')
            ->get()
            ->map(fn (CompetitionStanding $row): array => [
                'rank' => (int) $row->rank,
                'entry' => $row->entry,
                'group' => null,
                'reason' => 'Peringkat ' . (int) $row->rank,
                'advances_directly' => (int) $row->rank <= $byeCount,
            ])
            ->values();
    }

    public function closePhase(CompetitionCategory $category, LtsUser $actor): CompetitionBracket
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($category, $actor): CompetitionBracket {
            Competition::query()->lockForUpdate()->whereKey((string) CompetitionCategory::query()->whereKey($category->getKey())->valueOrFail('competition_id'))->firstOrFail();
            $locked = CompetitionCategory::query()->lockForUpdate()->findOrFail((string) $category->getKey());
            $this->standings->rebuildCategory($locked);
            $blocker = $this->closeBlocker($locked);

            if ($blocker !== null) {
                throw ValidationException::withMessages(['category' => $blocker]);
            }

            $qualifiers = $this->qualifiers($locked);
            $orderedEntryIds = $qualifiers->map(fn (array $qualifier): string => (string) $qualifier['entry']->getKey())->all();
            $groupByEntryId = $qualifiers
                ->filter(fn (array $qualifier): bool => $qualifier['group'] !== null)
                ->mapWithKeys(fn (array $qualifier): array => [(string) $qualifier['entry']->getKey() => (string) $qualifier['group']->getKey()])
                ->all();

            CompetitionCategory::query()->whereKey($locked->getKey())->update([
                'group_phase_closed_at' => now(),
                'group_phase_closed_by_lts_user_id' => $actor->getKey(),
            ]);

            app(SsbWorkflowNotificationService::class)->competitionEntriesQualified($orderedEntryIds);

            return $this->brackets->generateSeeded($locked->refresh(), $orderedEntryIds, $actor, $groupByEntryId);
        }, 3);
    }

    public function reopenPhase(CompetitionCategory $category, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($category): void {
            $competitionId = (string) CompetitionCategory::query()->whereKey($category->getKey())->valueOrFail('competition_id');
            $competition = Competition::query()->lockForUpdate()->whereKey($competitionId)->firstOrFail();
            $locked = CompetitionCategory::query()->lockForUpdate()->findOrFail((string) $category->getKey());

            $format = $locked->format() ?? CompetitionCategoryFormat::LeaguePlayoff;
            $first = $format->firstPhaseName();
            $second = $format->secondPhaseName();

            if (! $locked->isFirstPhaseClosed()) {
                throw ValidationException::withMessages(['category' => "Fase {$first} ini belum ditutup."]);
            }

            if ($competition->status === CompetitionStatus::Completed) {
                throw ValidationException::withMessages(['category' => "Kompetisi sudah selesai. Fase {$first} tidak bisa dibuka kembali."]);
            }

            $bracket = CompetitionBracket::query()->lockForUpdate()->where('competition_category_id', $locked->getKey())->first();

            if ($bracket?->status === CompetitionBracketStatus::Locked) {
                throw ValidationException::withMessages(['category' => "Bagan {$second} sudah dikunci. Buka kunci bagan dulu."]);
            }

            if ($bracket !== null) {
                $this->deleteBracket($bracket, $format);
            }

            CompetitionCategory::query()->whereKey($locked->getKey())->update([
                ...self::CLEARED_PODIUM,
                'group_phase_closed_at' => null,
                'group_phase_closed_by_lts_user_id' => null,
            ]);
        }, 3);
    }

    private function deleteBracket(CompetitionBracket $bracket, CompetitionCategoryFormat $format): void
    {
        $started = ValidationException::withMessages(['category' => "Fase {$format->firstPhaseName()} tidak bisa dibuka kembali karena pertandingan {$format->secondPhaseName()} sudah dimulai."]);
        $matches = CompetitionMatch::query()
            ->whereHas('bracketTie', fn ($query) => $query->where('competition_bracket_id', $bracket->getKey()))
            ->lockForUpdate()->get();

        foreach ($matches as $match) {
            if ($match->status !== CompetitionMatchStatus::Draft || $match->result()->exists()
                || $match->events()->exists() || $match->lineups()->exists()) {
                throw $started;
            }
        }

        foreach ($matches as $match) {
            $match->authorizeSafeDeletion();
            $match->delete();
        }

        $ties = $bracket->ties()->with('round')->get()
            ->sortByDesc(fn (CompetitionBracketTie $tie): int => (int) $tie->round->sort_order);

        foreach ($ties as $tie) {
            $tie->delete();
        }

        $category = CompetitionCategory::query()->findOrFail((string) $bracket->competition_category_id);
        $bracket->delete();

        foreach ($category->rounds()->get() as $round) {
            $round->delete();
        }
    }

    private function tieCrossesQualificationLine(CompetitionCategory $category, int $qualifierCount): bool
    {
        return CompetitionStanding::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNull('competition_group_id')
            ->where('is_tied', true)
            ->whereNotNull('tie_group')
            ->get()
            ->groupBy('tie_group')
            ->contains(fn (Collection $rows): bool => $rows->min('rank') <= $qualifierCount && $rows->max('rank') > $qualifierCount);
    }

    /** @return Builder<CompetitionMatch> */
    private function leagueMatches(CompetitionCategory $category): Builder
    {
        return CompetitionMatch::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNull('competition_bracket_tie_id')
            ->where('status', '!=', CompetitionMatchStatus::Cancelled->value);
    }

    private function authorize(LtsUser $actor): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('competitions.manage'), 403);
    }
}
