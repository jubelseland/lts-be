<?php

namespace App\Services;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionType;
use App\Enums\MatchEventType;
use App\Enums\MatchResultStatus;
use App\Enums\StandingsTieBreaker;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\CompetitionStandingOverride;
use App\Models\MatchEvent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StandingsService
{
    public function rebuildForMatch(CompetitionMatch $match): void
    {
        $category = CompetitionCategory::query()->with('competition')->findOrFail((string) $match->competition_category_id);

        if ($category->competition->type === CompetitionType::Friendly) {
            return;
        }

        if ($match->competition_round_id !== null) {
            return;
        }

        if ($match->competition_group_id !== null) {
            $group = CompetitionGroup::query()->findOrFail((string) $match->competition_group_id);
            if ($group->competition_category_id === $category->getKey()) {
                $this->rebuildGroup($group);
            }

            return;
        }

        if (! $category->groups()->exists()) {
            $this->rebuildCategory($category);
        }
    }

    /** @return Collection<int, CompetitionStanding> */
    public function rebuildCategory(CompetitionCategory $category): Collection
    {
        if ($category->competition()->value('type') === CompetitionType::Friendly->value) {
            return new Collection;
        }

        return DB::transaction(function () use ($category): Collection {
            $lockedCategory = CompetitionCategory::query()->lockForUpdate()->findOrFail((string) $category->getKey());
            $groups = CompetitionGroup::query()->where('competition_category_id', $lockedCategory->getKey())
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();

            if ($groups->isEmpty()) {
                return $this->rebuildScope($lockedCategory, null);
            }

            $standings = new Collection;
            foreach ($groups as $group) {
                $standings = $standings->merge($this->rebuildScope($lockedCategory, $group));
            }

            DB::table('competition_standings')->where('competition_category_id', $lockedCategory->getKey())
                ->whereNull('competition_group_id')->delete();

            return $standings;
        });
    }

    /** @return Collection<int, CompetitionStanding> */
    public function rebuildGroup(CompetitionGroup $group): Collection
    {
        return DB::transaction(function () use ($group): Collection {
            $categoryId = (string) CompetitionGroup::query()->whereKey((string) $group->getKey())->valueOrFail('competition_category_id');
            $category = CompetitionCategory::query()->lockForUpdate()->findOrFail($categoryId);

            if ($category->competition()->value('type') === CompetitionType::Friendly->value) {
                return new Collection;
            }

            $lockedGroup = CompetitionGroup::query()->where('competition_category_id', $category->getKey())
                ->lockForUpdate()->findOrFail((string) $group->getKey());

            return $this->rebuildScope($category, $lockedGroup);
        });
    }

    /**
     * Totals of a group as if every match against one opponent was never played, keyed by entry id.
     *
     * @return array<string, StandingsTotals>
     */
    public function scopeTotalsExcludingOpponent(CompetitionCategory $category, CompetitionGroup $group, ?string $ignoredOpponentEntryId): array
    {
        return $this->computeTotals($category, $group, $ignoredOpponentEntryId)['rows'];
    }

    /** @return Collection<int, CompetitionStanding> */
    private function rebuildScope(CompetitionCategory $category, ?CompetitionGroup $group): Collection
    {
        ['rows' => $rows, 'head_to_head' => $headToHeadMatches] = $this->computeTotals($category, $group);

        $orderedEntries = $this->orderEntries(
            array_map('strval', array_keys($rows)),
            $rows,
            $headToHeadMatches,
            $category,
            $category->standings_tie_breakers,
            $this->drawPositions($category, $group),
        );
        $tieGroupNumbers = [];
        foreach ($orderedEntries as $orderedEntry) {
            if ($orderedEntry['tie_key'] !== null && ! isset($tieGroupNumbers[$orderedEntry['tie_key']])) {
                $tieGroupNumbers[$orderedEntry['tie_key']] = count($tieGroupNumbers) + 1;
            }
        }

        $now = now();
        $payload = [];
        foreach ($orderedEntries as $index => $orderedEntry) {
            $standing = $rows[$orderedEntry['entry_id']];
            $payload[] = [
                'id' => (string) Str::uuid(),
                'competition_category_id' => $category->getKey(),
                'competition_group_id' => $group?->getKey(),
                'competition_entry_id' => $standing->entry->getKey(),
                'rank' => $index + 1,
                'played' => $standing->played,
                'wins' => $standing->wins,
                'draws' => $standing->draws,
                'losses' => $standing->losses,
                'goals_for' => $standing->goalsFor,
                'goals_against' => $standing->goalsAgainst,
                'goal_difference' => $standing->goalsFor - $standing->goalsAgainst,
                'points' => $standing->points,
                'is_tied' => $orderedEntry['is_tied'],
                'tie_group' => $orderedEntry['tie_key'] === null ? null : $tieGroupNumbers[$orderedEntry['tie_key']],
                'decided_by_draw' => $orderedEntry['decided_by_draw'],
                'rebuilt_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $existing = DB::table('competition_standings')->where('competition_category_id', $category->getKey());
        $group === null ? $existing->whereNull('competition_group_id') : $existing->where('competition_group_id', $group->getKey());
        $existing->delete();

        if ($payload !== []) {
            DB::table('competition_standings')->insert($payload);
        }

        $query = CompetitionStanding::query()->where('competition_category_id', $category->getKey());
        $group === null ? $query->whereNull('competition_group_id') : $query->where('competition_group_id', $group->getKey());

        return $query->orderBy('rank')->get();
    }

    /**
     * Totals of every approved team of the table, optionally leaving out every match played against one opponent.
     *
     * @return array{rows: array<string, StandingsTotals>, head_to_head: list<array{home_entry_id: string, away_entry_id: string, home_score: int, away_score: int}>, matches: Collection<int, CompetitionMatch>}
     */
    private function computeTotals(CompetitionCategory $category, ?CompetitionGroup $group, ?string $ignoredOpponentEntryId = null): array
    {
        $participantsQuery = CompetitionEntry::query()->approved()->where('competition_category_id', $category->getKey());
        if ($group !== null) {
            $groupId = (string) $group->getKey();
            $participantsQuery->whereHas('groupAssignment', fn ($query) => $query->where('competition_group_id', $groupId));
        }
        $participants = $participantsQuery->orderBy('id')->get();
        /** @var array<string, StandingsTotals> $rows */
        $rows = [];
        foreach ($participants as $entry) {
            $rows[(string) $entry->getKey()] = new StandingsTotals($entry);
        }

        $matchQuery = CompetitionMatch::query()->where('competition_category_id', $category->getKey())
            ->where('status', CompetitionMatchStatus::Completed->value)
            ->whereNull('competition_round_id');
        if ($group === null) {
            $matchQuery->whereNull('competition_group_id');
        } else {
            $matchQuery->where('competition_group_id', (string) $group->getKey());
        }
        $matches = $matchQuery
            ->whereHas('result', fn ($query) => $query->where('status', MatchResultStatus::Confirmed->value))
            ->with('result')->get();
        if ($ignoredOpponentEntryId !== null) {
            $matches = $matches->reject(fn (CompetitionMatch $match): bool => (string) $match->home_entry_id === $ignoredOpponentEntryId
                || (string) $match->away_entry_id === $ignoredOpponentEntryId)->values();
        }
        /** @var list<array{home_entry_id: string, away_entry_id: string, home_score: int, away_score: int}> $headToHeadMatches */
        $headToHeadMatches = [];

        foreach ($matches as $match) {
            $homeEntryId = (string) $match->home_entry_id;
            $awayEntryId = (string) $match->away_entry_id;
            if (! isset($rows[$homeEntryId], $rows[$awayEntryId]) || $homeEntryId === $awayEntryId || $match->result === null) {
                continue;
            }

            $result = $match->result;
            $homeScore = $result->home_score;
            $awayScore = $result->away_score;
            $headToHeadMatches[] = [
                'home_entry_id' => $homeEntryId,
                'away_entry_id' => $awayEntryId,
                'home_score' => $homeScore,
                'away_score' => $awayScore,
            ];
            $rows[$homeEntryId]->played++;
            $rows[$awayEntryId]->played++;
            $rows[$homeEntryId]->goalsFor += $homeScore;
            $rows[$homeEntryId]->goalsAgainst += $awayScore;
            $rows[$awayEntryId]->goalsFor += $awayScore;
            $rows[$awayEntryId]->goalsAgainst += $homeScore;

            if ($homeScore > $awayScore) {
                $rows[$homeEntryId]->wins++;
                $rows[$awayEntryId]->losses++;
                $rows[$homeEntryId]->points += $category->points_for_win;
                $rows[$awayEntryId]->points += $category->points_for_loss;
            } elseif ($homeScore < $awayScore) {
                $rows[$awayEntryId]->wins++;
                $rows[$homeEntryId]->losses++;
                $rows[$awayEntryId]->points += $category->points_for_win;
                $rows[$homeEntryId]->points += $category->points_for_loss;
            } else {
                $rows[$homeEntryId]->draws++;
                $rows[$awayEntryId]->draws++;
                $rows[$homeEntryId]->points += $category->points_for_draw;
                $rows[$awayEntryId]->points += $category->points_for_draw;
            }
        }

        $this->addFairPlayPoints($rows, $matches);

        return ['rows' => $rows, 'head_to_head' => $headToHeadMatches, 'matches' => $matches];
    }

    /**
     * Positions an organiser recorded after a draw, keyed by entry id, for the table being rebuilt.
     *
     * @return array<string, int>
     */
    private function drawPositions(CompetitionCategory $category, ?CompetitionGroup $group): array
    {
        $query = CompetitionStandingOverride::query()->where('competition_category_id', $category->getKey());
        $group === null ? $query->whereNull('competition_group_id') : $query->where('competition_group_id', $group->getKey());

        return $query->pluck('position', 'competition_entry_id')
            ->mapWithKeys(fn (int $position, string $entryId): array => [$entryId => $position])
            ->all();
    }

    /**
     * Sums card points per team from the cards shown in the matches that count towards this table.
     *
     * @param  array<string, StandingsTotals>  $rows
     * @param  Collection<int, CompetitionMatch>  $matches
     */
    private function addFairPlayPoints(array $rows, Collection $matches): void
    {
        if ($matches->isEmpty()) {
            return;
        }

        $weights = [
            MatchEventType::YellowCard->value => 1,
            MatchEventType::SecondYellowRed->value => 3,
            MatchEventType::RedCard->value => 4,
        ];

        $cards = MatchEvent::query()
            ->whereIn('competition_match_id', $matches->modelKeys())
            ->whereIn('type', array_keys($weights))
            ->get(['competition_entry_id', 'type']);

        foreach ($cards as $card) {
            $entryId = (string) $card->competition_entry_id;
            if (isset($rows[$entryId])) {
                $rows[$entryId]->fairPlayPoints += $weights[$card->type->value];
            }
        }
    }

    /**
     * @param  list<string>  $entryIds
     * @param  array<string, StandingsTotals>  $rows
     * @param  list<array{home_entry_id: string, away_entry_id: string, home_score: int, away_score: int}>  $matches
     * @param  list<string>  $tieBreakers
     * @param  array<string, int>  $drawPositions
     * @return list<array{entry_id: string, is_tied: bool, tie_key: ?string, decided_by_draw: bool}>
     */
    private function orderEntries(array $entryIds, array $rows, array $matches, CompetitionCategory $category, array $tieBreakers, array $drawPositions): array
    {
        $pointsGroups = $this->partition($entryIds, fn (string $entryId): int => $rows[$entryId]->points);
        $ordered = [];
        foreach ($pointsGroups as $group) {
            if (count($group) === 1) {
                $ordered[] = ['entry_id' => $group[0], 'is_tied' => false, 'tie_key' => null, 'decided_by_draw' => false];

                continue;
            }

            $ordered = array_merge($ordered, $this->resolveTie($group, $rows, $matches, $category, $tieBreakers, 0, $drawPositions));
        }

        return $ordered;
    }

    /**
     * @param  list<string>  $entryIds
     * @param  array<string, StandingsTotals>  $rows
     * @param  list<array{home_entry_id: string, away_entry_id: string, home_score: int, away_score: int}>  $matches
     * @param  list<string>  $tieBreakers
     * @param  array<string, int>  $drawPositions
     * @return list<array{entry_id: string, is_tied: bool, tie_key: ?string, decided_by_draw: bool}>
     */
    private function resolveTie(array $entryIds, array $rows, array $matches, CompetitionCategory $category, array $tieBreakers, int $index, array $drawPositions): array
    {
        if (count($entryIds) === 1) {
            return [['entry_id' => $entryIds[0], 'is_tied' => false, 'tie_key' => null, 'decided_by_draw' => false]];
        }

        if (! isset($tieBreakers[$index])) {
            $tieKey = implode('|', collect($entryIds)->sort()->values()->all());
            $isDecidedByDraw = collect($entryIds)->every(fn (string $entryId): bool => isset($drawPositions[$entryId]));

            usort($entryIds, function (string $leftId, string $rightId) use ($rows, $drawPositions, $isDecidedByDraw): int {
                if ($isDecidedByDraw) {
                    return $drawPositions[$leftId] <=> $drawPositions[$rightId];
                }

                $leftName = Str::lower(Str::squish($rows[$leftId]->entry->display_name));
                $rightName = Str::lower(Str::squish($rows[$rightId]->entry->display_name));

                return strcmp($leftName, $rightName) ?: strcmp($leftId, $rightId);
            });

            return array_map(fn (string $entryId): array => [
                'entry_id' => $entryId,
                'is_tied' => ! $isDecidedByDraw,
                'tie_key' => $tieKey,
                'decided_by_draw' => $isDecidedByDraw,
            ], $entryIds);
        }

        $criterion = $tieBreakers[$index];
        $headToHead = str_starts_with($criterion, 'head_to_head_')
            ? $this->headToHeadValues($entryIds, $matches, $category)
            : [];
        $groups = $this->partition($entryIds, function (string $entryId) use ($criterion, $rows, $headToHead): int {
            return match ($criterion) {
                StandingsTieBreaker::GoalDifference->value => $rows[$entryId]->goalsFor - $rows[$entryId]->goalsAgainst,
                StandingsTieBreaker::GoalsFor->value => $rows[$entryId]->goalsFor,
                StandingsTieBreaker::HeadToHeadPoints->value => $headToHead[$entryId]->points ?? 0,
                StandingsTieBreaker::HeadToHeadGoalDifference->value => ($headToHead[$entryId]->goalsFor ?? 0) - ($headToHead[$entryId]->goalsAgainst ?? 0),
                StandingsTieBreaker::HeadToHeadGoalsFor->value => $headToHead[$entryId]->goalsFor ?? 0,
                StandingsTieBreaker::FairPlay->value => -$rows[$entryId]->fairPlayPoints,
                default => 0,
            };
        });

        $ordered = [];
        foreach ($groups as $group) {
            if (count($group) === 1) {
                $ordered[] = ['entry_id' => $group[0], 'is_tied' => false, 'tie_key' => null, 'decided_by_draw' => false];

                continue;
            }

            $ordered = array_merge($ordered, $this->resolveTie($group, $rows, $matches, $category, $tieBreakers, $index + 1, $drawPositions));
        }

        return $ordered;
    }

    /**
     * @param  list<string>  $entryIds
     * @param  callable(string): int  $value
     * @return list<list<string>>
     */
    private function partition(array $entryIds, callable $value): array
    {
        $groups = [];
        foreach ($entryIds as $entryId) {
            $groups[(string) $value($entryId)][] = $entryId;
        }
        uksort($groups, fn (int | string $left, int | string $right): int => (int) $right <=> (int) $left);

        return array_values($groups);
    }

    /**
     * @param  list<string>  $entryIds
     * @param  list<array{home_entry_id: string, away_entry_id: string, home_score: int, away_score: int}>  $matches
     * @return array<string, HeadToHeadTotals>
     */
    private function headToHeadValues(array $entryIds, array $matches, CompetitionCategory $category): array
    {
        $entrySet = array_fill_keys($entryIds, true);
        /** @var array<string, HeadToHeadTotals> $values */
        $values = [];
        foreach ($entryIds as $entryId) {
            $values[$entryId] = new HeadToHeadTotals;
        }

        foreach ($matches as $match) {
            $homeId = $match['home_entry_id'];
            $awayId = $match['away_entry_id'];
            if (! isset($entrySet[$homeId], $entrySet[$awayId])) {
                continue;
            }

            $homeScore = $match['home_score'];
            $awayScore = $match['away_score'];
            $values[$homeId]->goalsFor += $homeScore;
            $values[$homeId]->goalsAgainst += $awayScore;
            $values[$awayId]->goalsFor += $awayScore;
            $values[$awayId]->goalsAgainst += $homeScore;

            if ($homeScore > $awayScore) {
                $values[$homeId]->points += $category->points_for_win;
                $values[$awayId]->points += $category->points_for_loss;
            } elseif ($homeScore < $awayScore) {
                $values[$awayId]->points += $category->points_for_win;
                $values[$homeId]->points += $category->points_for_loss;
            } else {
                $values[$homeId]->points += $category->points_for_draw;
                $values[$awayId]->points += $category->points_for_draw;
            }
        }

        return $values;
    }
}
