<?php

namespace App\Services;

use App\Enums\MatchEventType;
use App\Enums\MatchLineupRole;
use App\Models\CompetitionCategory;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRoster;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlayerStatisticsService
{
    public function __construct(private readonly OfficialMatchStatisticsEligibility $eligibility) {}

    /** @return Collection<int, CompetitionPlayerStatistic> */
    public function rebuildCategory(CompetitionCategory $category): Collection
    {
        return DB::transaction(function () use ($category): Collection {
            $lockedCategory = CompetitionCategory::query()->whereKey($category->getKey())->lockForUpdate()->firstOrFail();
            $categoryId = (string) $lockedCategory->getKey();
            $eligibleRosters = CompetitionRoster::query()
                ->whereHas('entry', fn ($query) => $query->where('competition_category_id', $categoryId))
                ->pluck('id')->map(fn ($id): string => (string) $id)->all();
            $rosterScope = array_fill_keys($eligibleRosters, true);

            /** @var array<string, array<string, int>> $totals */
            $totals = [];
            $matches = $this->eligibility->constrain(CompetitionMatch::query()->where('competition_category_id', $categoryId))
                ->with(['lineups.roster', 'events.primaryRoster', 'events.secondaryRoster'])
                ->orderBy('id')->get();

            foreach ($matches as $match) {
                $this->collectMatch($match, $rosterScope, $totals);
            }

            $now = now();
            $payload = [];
            foreach ($totals as $rosterId => $counts) {
                $payload[] = [
                    'id' => (string) Str::uuid(),
                    'competition_category_id' => $categoryId,
                    'competition_roster_id' => $rosterId,
                    ...$counts,
                    'rebuilt_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DB::table('competition_player_statistics')->where('competition_category_id', $categoryId)->delete();
            foreach (array_chunk($payload, 500) as $chunk) {
                DB::table('competition_player_statistics')->insert($chunk);
            }

            return CompetitionPlayerStatistic::query()->where('competition_category_id', $categoryId)
                ->with(['roster.student', 'roster.entry'])
                ->orderByDesc('goals')->orderBy('competition_roster_id')->get();
        });
    }

    /** @param array<string, true> $rosterScope
     * @param  array<string, array<string, int>>  $totals
     */
    private function collectMatch(CompetitionMatch $match, array $rosterScope, array &$totals): void
    {
        /** @var array<string, MatchLineupRole> $lineupRoles */
        $lineupRoles = [];
        /** @var array<string, true> $appeared */
        $appeared = [];

        foreach ($match->lineups as $lineup) {
            $rosterId = (string) $lineup->competition_roster_id;
            if (! isset($rosterScope[$rosterId])) {
                continue;
            }

            $lineupRoles[$rosterId] = $lineup->role;
            if ($lineup->role === MatchLineupRole::Starter) {
                $this->ensureTotals($totals, $rosterId);
                $totals[$rosterId]['appearances']++;
                $totals[$rosterId]['starts']++;
                $appeared[$rosterId] = true;
            }
        }

        foreach ($match->events as $event) {
            $primaryRosterId = $event->primary_competition_roster_id === null ? null : (string) $event->primary_competition_roster_id;
            $secondaryRosterId = $event->secondary_competition_roster_id === null ? null : (string) $event->secondary_competition_roster_id;

            if ($event->type === MatchEventType::Substitution && $secondaryRosterId !== null
                && isset($rosterScope[$secondaryRosterId])
                && ($lineupRoles[$secondaryRosterId] ?? null) === MatchLineupRole::Substitute
                && ! isset($appeared[$secondaryRosterId])) {
                $this->ensureTotals($totals, $secondaryRosterId);
                $totals[$secondaryRosterId]['appearances']++;
                $totals[$secondaryRosterId]['substitute_appearances']++;
                $appeared[$secondaryRosterId] = true;
            }

            if ($primaryRosterId === null || ! isset($rosterScope[$primaryRosterId])) {
                continue;
            }

            $counter = match ($event->type) {
                MatchEventType::Goal, MatchEventType::PenaltyGoal => 'goals',
                MatchEventType::OwnGoal => 'own_goals',
                MatchEventType::YellowCard => 'yellow_cards',
                MatchEventType::SecondYellowRed => 'second_yellow_reds',
                MatchEventType::RedCard => 'straight_red_cards',
                MatchEventType::Substitution => null,
            };

            if ($counter !== null) {
                $this->ensureTotals($totals, $primaryRosterId);
                $totals[$primaryRosterId][$counter]++;
            }
        }
    }

    /** @param array<string, array<string, int>> $totals */
    private function ensureTotals(array &$totals, string $rosterId): void
    {
        $totals[$rosterId] ??= [
            'appearances' => 0,
            'starts' => 0,
            'substitute_appearances' => 0,
            'goals' => 0,
            'own_goals' => 0,
            'yellow_cards' => 0,
            'second_yellow_reds' => 0,
            'straight_red_cards' => 0,
        ];
    }
}
