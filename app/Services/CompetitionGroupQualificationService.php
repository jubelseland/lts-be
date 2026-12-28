<?php

namespace App\Services;

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionStatus;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionStanding;
use App\Models\CompetitionStandingOverride;
use App\Models\LtsUser;
use App\Support\CompetitionQuotaSplit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Picks the teams that leave a group stage, compares teams of different groups and records the organiser's call on exact ties.
 *
 * @phpstan-type ComparableRow array{entry: CompetitionEntry, group: CompetitionGroup, points: int, goal_difference: int, goals_for: int, fair_play: int, manual: ?int}
 */
class CompetitionGroupQualificationService
{
    public function __construct(private readonly StandingsService $standings) {}

    public function quotaSplit(CompetitionCategory $category): CompetitionQuotaSplit
    {
        return CompetitionQuotaSplit::forGroups((int) $category->knockout_qualifier_count, $category->groups()->count());
    }

    /**
     * Explains why the groups cannot carry the qualifier quota, or null when they can.
     */
    public function structureBlocker(CompetitionCategory $category): ?string
    {
        $groups = CompetitionGroup::query()
            ->where('competition_category_id', $category->getKey())
            ->withCount(['groupEntries as approved_entries_count' => fn ($query) => $query->whereHas('entry', fn ($entry) => $entry->approved())])
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        if ($groups->isEmpty()) {
            return 'Buat grup dulu sebelum membuat jadwal atau menutup fase grup.';
        }

        if ($category->entries()->approved()->whereDoesntHave('groupAssignment')->exists()) {
            return 'Masih ada tim disetujui yang belum masuk grup.';
        }

        $split = CompetitionQuotaSplit::forGroups((int) $category->knockout_qualifier_count, $groups->count());

        if ($split->qualifiers < $split->groupCount) {
            return "Jumlah tim lolos ({$split->qualifiers}) kurang dari jumlah grup ({$split->groupCount}). Setiap grup mengirim minimal juaranya.";
        }

        $needed = $split->perGroup + ($split->bestRanked > 0 ? 1 : 0);

        foreach ($groups as $group) {
            if ($group->approved_entries_count < $needed) {
                return "{$group->name} hanya punya {$group->approved_entries_count} tim, kurang dari {$needed} yang dibutuhkan untuk pembagian kuota ({$split->describe()}).";
            }
        }

        if ($split->bestRanked > 0 && $groups->max('approved_entries_count') - $groups->min('approved_entries_count') > 1) {
            return 'Ukuran grup berbeda lebih dari 1 tim, sehingga peringkat ' . ($split->perGroup + 1) . ' terbaik antar grup tidak bisa dibandingkan adil. Ratakan isi grup.';
        }

        return null;
    }

    /**
     * The team at one position of every group, best first. Teams of larger groups do not count their results against their last placed team.
     *
     * @return Collection<int, ComparableRow>
     */
    public function comparableRows(CompetitionCategory $category, int $positionInGroup): Collection
    {
        $tables = $this->groupTables($category);
        $smallest = (int) $tables->map(fn (array $table): int => $table['rows']->count())->min();
        $manual = $this->manualPositions($category);
        $candidates = [];

        foreach ($tables as $table) {
            $candidate = $table['rows']->first(fn (CompetitionStanding $row): bool => (int) $row->rank === $positionInGroup);

            if ($candidate === null) {
                continue;
            }

            $candidateId = (string) $candidate->competition_entry_id;
            $lastPlaced = $table['rows']->count() > $smallest ? $table['rows']->last() : null;
            $ignoredId = $lastPlaced !== null && (string) $lastPlaced->competition_entry_id !== $candidateId
                ? (string) $lastPlaced->competition_entry_id
                : null;
            $totals = $this->standings->scopeTotalsExcludingOpponent($category, $table['group'], $ignoredId)[$candidateId] ?? null;

            if ($totals === null) {
                continue;
            }

            $candidates[] = [
                'entry' => $candidate->entry,
                'group' => $table['group'],
                'points' => $totals->points,
                'goal_difference' => $totals->goalsFor - $totals->goalsAgainst,
                'goals_for' => $totals->goalsFor,
                'fair_play' => $totals->fairPlayPoints,
                'manual' => $manual[$candidateId] ?? null,
            ];
        }

        usort($candidates, fn (array $left, array $right): int => $this->compare($left, $right));

        return collect($candidates);
    }

    /**
     * The teams that leave the group stage, best first, with the first ones marked as skipping the opening knockout round.
     *
     * @return Collection<int, array{rank: int, entry: CompetitionEntry, group: CompetitionGroup, reason: string, advances_directly: bool}>
     */
    public function qualifiers(CompetitionCategory $category): Collection
    {
        $split = $this->quotaSplit($category);
        $picked = [];

        for ($position = 1; $position <= $split->perGroup; $position++) {
            foreach ($this->comparableRows($category, $position) as $row) {
                $picked[] = ['row' => $row, 'reason' => $this->reasonFor($position, $row['group'])];
            }
        }

        if ($split->bestRanked > 0) {
            $position = $split->perGroup + 1;

            foreach ($this->comparableRows($category, $position)->take($split->bestRanked) as $row) {
                $picked[] = ['row' => $row, 'reason' => "Peringkat {$position} terbaik ({$row['group']->name})"];
            }
        }

        $byes = $split->byeCount();

        return collect($picked)->values()->map(fn (array $item, int $index): array => [
            'rank' => $index + 1,
            'entry' => $item['row']['entry'],
            'group' => $item['row']['group'],
            'reason' => $item['reason'],
            'advances_directly' => $index + 1 <= $byes,
        ]);
    }

    /**
     * Explains which tie at the qualification line the organiser still has to decide, or null when none is left.
     */
    public function lineBlocker(CompetitionCategory $category): ?string
    {
        return $this->lineTie($category)['message'] ?? null;
    }

    /**
     * The group and one of its level standings rows that lineBlocker() is waiting on, or null when no group table needs a call.
     *
     * @return array{group: CompetitionGroup, row: CompetitionStanding}|null
     */
    public function blockingGroupTie(CompetitionCategory $category): ?array
    {
        $tie = $this->lineTie($category);

        return isset($tie['group'], $tie['row']) ? ['group' => $tie['group'], 'row' => $tie['row']] : null;
    }

    /**
     * Every tie inside a group that has to be drawn before the group stage can close: first those on the direct
     * qualification line, then those that decide who represents a group in the best ranked comparison.
     *
     * @return Collection<int, array{group: CompetitionGroup, tied: Collection<int, CompetitionStanding>, position: int}>
     */
    public function requiredGroupTies(CompetitionCategory $category): Collection
    {
        $split = $this->quotaSplit($category);
        $tables = $this->groupTables($category);
        $required = [];

        foreach ($tables as $table) {
            $tied = $this->crossingTie($table['rows'], $split->perGroup);

            if ($tied !== null) {
                $required[] = ['group' => $table['group'], 'tied' => $tied, 'position' => $split->perGroup];
            }
        }

        if ($split->bestRanked === 0) {
            return collect($required);
        }

        $position = $split->perGroup + 1;
        $rows = $this->comparableRows($category, $position);
        $lineStrength = $rows->get($split->bestRanked - 1);

        foreach ($tables as $table) {
            $tied = $this->crossingTie($table['rows'], $position);
            $candidate = $rows->first(fn (array $row): bool => $row['group']->getKey() === $table['group']->getKey());

            if ($tied === null || $candidate === null) {
                continue;
            }

            $index = $rows->search(fn (array $row): bool => $row['entry']->getKey() === $candidate['entry']->getKey());
            $onTheLine = $lineStrength !== null && $this->sameStrength($candidate, $lineStrength);

            if ($index < $split->bestRanked || $onTheLine) {
                $required[] = ['group' => $table['group'], 'tied' => $tied, 'position' => $position];
            }
        }

        return collect($required);
    }

    /**
     * @return array{message: string, group?: CompetitionGroup, row?: CompetitionStanding}|null
     */
    private function lineTie(CompetitionCategory $category): ?array
    {
        $split = $this->quotaSplit($category);
        $required = $this->requiredGroupTies($category);
        $direct = $required->firstWhere('position', $split->perGroup);

        if ($direct !== null) {
            return $this->groupLineTie($direct['group'], $direct['tied'], $direct['position']);
        }

        if ($split->bestRanked === 0) {
            return null;
        }

        $position = $split->perGroup + 1;
        $rows = $this->comparableRows($category, $position);
        $levelRows = $this->tiedAtLine($rows, $split->bestRanked);

        if ($levelRows !== []) {
            $names = collect($levelRows)->map(fn (array $row): string => "{$row['entry']->display_name} ({$row['group']->name})")->join(', ', ' dan ');
            $strongerCount = $rows->search(fn (array $row): bool => $this->sameStrength($row, $levelRows[0]));

            return ['message' => "{$names} nilainya sama persis, padahal jatah peringkat {$position} terbaik tinggal " . ($split->bestRanked - $strongerCount) . ". Undi dulu, lalu klik \"Putuskan urutan peringkat {$position} terbaik\"."];
        }

        $representative = $required->firstWhere('position', $position);

        return $representative === null ? null : $this->groupLineTie($representative['group'], $representative['tied'], $position);
    }

    /**
     * @param  Collection<int, CompetitionStanding>  $tied
     * @return array{message: string, group: CompetitionGroup, row: CompetitionStanding}
     */
    private function groupLineTie(CompetitionGroup $group, Collection $tied, int $position): array
    {
        $names = $tied->map(fn (CompetitionStanding $row): string => $row->entry->display_name)->join(', ', ' dan ');

        return [
            'message' => "{$names} ({$group->name}) nilainya sama persis di peringkat {$position} dan " . ($position + 1) . ". Undi dulu, lalu klik \"Putuskan urutan {$group->name}\".",
            'group' => $group,
            'row' => $tied->first(),
        ];
    }

    /**
     * The teams of the best ranked line that are level with the team on the line, or none when the line is clear.
     *
     * @return Collection<int, CompetitionEntry>
     */
    public function tiedAtBestRankedLine(CompetitionCategory $category): Collection
    {
        $split = $this->quotaSplit($category);

        if ($split->bestRanked === 0) {
            return collect();
        }

        $rows = $this->comparableRows($category, $split->perGroup + 1);

        return collect($this->tiedAtLine($rows, $split->bestRanked))->map(fn (array $row): CompetitionEntry => $row['entry'])->values();
    }

    /** @param list<string> $orderedEntryIds */
    public function decideBestRanked(CompetitionCategory $category, array $orderedEntryIds, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($category, $orderedEntryIds, $actor): void {
            $locked = $this->lockEditable($category);

            if (app(CompetitionStandingOverrideService::class)->awaitsResults($locked)) {
                throw ValidationException::withMessages(['order' => 'Tunggu semua pertandingan grup punya hasil resmi sebelum mengundi.']);
            }

            $tiedIds = $this->tiedAtBestRankedLine($locked)->map(fn (CompetitionEntry $entry): string => (string) $entry->getKey())->all();

            if ($tiedIds === []) {
                throw ValidationException::withMessages(['order' => 'Tidak ada tim yang perlu diputuskan urutannya.']);
            }

            $sortedRequest = $orderedEntryIds;
            $sortedTied = $tiedIds;
            sort($sortedRequest);
            sort($sortedTied);

            if ($sortedRequest !== $sortedTied) {
                throw ValidationException::withMessages(['order' => 'Urutan harus memuat semua tim yang setara, masing-masing satu kali.']);
            }

            CompetitionStandingOverride::query()
                ->where('competition_category_id', $locked->getKey())->whereNull('competition_group_id')
                ->whereIn('competition_entry_id', $tiedIds)->delete();

            foreach (array_values($orderedEntryIds) as $index => $entryId) {
                CompetitionStandingOverride::query()->create([
                    'competition_category_id' => $locked->getKey(),
                    'competition_group_id' => null,
                    'competition_entry_id' => $entryId,
                    'position' => $index + 1,
                    'decided_by_lts_user_id' => $actor->getKey(),
                ]);
            }
        });
    }

    public function clearBestRankedDecision(CompetitionCategory $category, LtsUser $actor): void
    {
        $this->authorize($actor);

        DB::transaction(function () use ($category): void {
            $locked = $this->lockEditable($category);

            CompetitionStandingOverride::query()
                ->where('competition_category_id', $locked->getKey())->whereNull('competition_group_id')->delete();
        });
    }

    private function lockEditable(CompetitionCategory $category): CompetitionCategory
    {
        $locked = CompetitionCategory::query()->lockForUpdate()->with('competition')->findOrFail((string) $category->getKey());

        if ($locked->format() !== CompetitionCategoryFormat::GroupKnockout) {
            throw ValidationException::withMessages(['order' => 'Keputusan urutan peringkat terbaik hanya untuk format fase grup lalu knockout.']);
        }

        if ($locked->isFirstPhaseClosed()) {
            throw ValidationException::withMessages(['order' => 'Fase grup sudah ditutup. Buka kembali fase grup dulu sebelum mengubah urutan.']);
        }

        if ($locked->competition->status !== CompetitionStatus::Active) {
            throw ValidationException::withMessages(['order' => 'Kompetisi harus sudah berjalan untuk memutuskan urutan.']);
        }

        return $locked;
    }

    private function reasonFor(int $position, CompetitionGroup $group): string
    {
        return match ($position) {
            1 => "Juara {$group->name}",
            2 => "Runner-up {$group->name}",
            default => "Peringkat {$position} {$group->name}",
        };
    }

    /**
     * @return Collection<int, array{group: CompetitionGroup, rows: Collection<int, CompetitionStanding>}>
     */
    private function groupTables(CompetitionCategory $category): Collection
    {
        $rows = CompetitionStanding::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNotNull('competition_group_id')
            ->with('entry')
            ->orderBy('rank')
            ->get()
            ->groupBy('competition_group_id');

        return $category->groups()->get()->map(fn (CompetitionGroup $group): array => [
            'group' => $group,
            'rows' => $rows->get($group->getKey(), collect())->values(),
        ]);
    }

    /** @return array<string, int> */
    private function manualPositions(CompetitionCategory $category): array
    {
        return CompetitionStandingOverride::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNull('competition_group_id')
            ->pluck('position', 'competition_entry_id')
            ->mapWithKeys(fn (int $position, string $entryId): array => [$entryId => $position])
            ->all();
    }

    /**
     * The rows of an exact tie that reaches over the line between the given position and the next.
     *
     * @param  Collection<int, CompetitionStanding>  $rows
     * @return Collection<int, CompetitionStanding>|null
     */
    private function crossingTie(Collection $rows, int $position): ?Collection
    {
        return $rows->where('is_tied', true)
            ->whereNotNull('tie_group')
            ->groupBy('tie_group')
            ->first(fn (Collection $tied): bool => $tied->min('rank') <= $position && $tied->max('rank') > $position);
    }

    /**
     * @param  Collection<int, ComparableRow>  $rows
     * @return list<ComparableRow>
     */
    private function tiedAtLine(Collection $rows, int $bestRanked): array
    {
        $onLine = $rows->get($bestRanked - 1);
        $next = $rows->get($bestRanked);

        if ($onLine === null || $next === null || ! $this->sameStrength($onLine, $next)
            || ($onLine['manual'] !== null && $next['manual'] !== null)) {
            return [];
        }

        return $rows->filter(fn (array $row): bool => $this->sameStrength($row, $onLine))->values()->all();
    }

    /**
     * @param  ComparableRow  $left
     * @param  ComparableRow  $right
     */
    private function sameStrength(array $left, array $right): bool
    {
        return $left['points'] === $right['points']
            && $left['goal_difference'] === $right['goal_difference']
            && $left['goals_for'] === $right['goals_for']
            && $left['fair_play'] === $right['fair_play'];
    }

    /**
     * @param  ComparableRow  $left
     * @param  ComparableRow  $right
     */
    private function compare(array $left, array $right): int
    {
        return [$right['points'], $right['goal_difference'], $right['goals_for'], $left['fair_play'], $left['manual'] ?? PHP_INT_MAX]
            <=> [$left['points'], $left['goal_difference'], $left['goals_for'], $right['fair_play'], $right['manual'] ?? PHP_INT_MAX]
            ?: strcmp(Str::lower(Str::squish($left['entry']->display_name)), Str::lower(Str::squish($right['entry']->display_name)));
    }

    private function authorize(LtsUser $actor): void
    {
        abort_unless($actor->is_active && $actor->hasPermission('competitions.manage'), 403);
    }
}
