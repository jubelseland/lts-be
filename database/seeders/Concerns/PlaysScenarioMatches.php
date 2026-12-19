<?php

namespace Database\Seeders\Concerns;

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRosterStatus;
use App\Enums\CompetitionStatus;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionRoster;
use App\Services\CompetitionBracketService;
use App\Services\CompetitionCategoryFinishService;
use App\Services\CompetitionGroupService;
use App\Services\CompetitionLeagueScheduleService;
use App\Services\CompetitionMatchService;
use App\Services\CompetitionPhaseService;
use App\Services\MatchEventService;
use App\Services\MatchResultService;

/**
 * Plays a seeded competition from approved teams to a finished champion through the same services the admin screens use.
 *
 * Teams are ranked by registration order: the higher-ranked team usually wins, league play has a few draws,
 * and every goal and some yellow cards are recorded against real roster players so the public pages have history.
 * The using seeder provides $actor and $lifecycle.
 */
trait PlaysScenarioMatches
{
    private int $matchCounter = 0;

    /**
     * @param  array<string, int>  $strength
     */
    private function completeKnockout(Competition $competition, CompetitionCategory $category, array $strength): void
    {
        $bracket = app(CompetitionBracketService::class)->generate($category, $this->actor);
        app(CompetitionBracketService::class)->lock($bracket, $this->actor);
        $this->lifecycle->transition($competition, CompetitionStatus::Active);
        $this->playKnockout($category, $strength);
        $this->lifecycle->transition($competition->refresh(), CompetitionStatus::Completed);
    }

    /**
     * @param  array<string, int>  $strength
     */
    private function completeLeague(Competition $competition, CompetitionCategory $category, array $strength): void
    {
        app(CompetitionLeagueScheduleService::class)->generate($category, $this->actor);
        $this->lifecycle->transition($competition, CompetitionStatus::Active);
        $this->playLeague($category, $strength);
        app(CompetitionCategoryFinishService::class)->finishLeague($category->refresh(), $this->actor);
        $this->lifecycle->transition($competition->refresh(), CompetitionStatus::Completed);
    }

    /**
     * @param  array<string, int>  $strength
     */
    private function completeTwoPhase(Competition $competition, CompetitionCategory $category, array $strength, bool $groups): void
    {
        if ($groups) {
            app(CompetitionGroupService::class)->autoGenerateGroups($category, 3, false, $this->actor);
        }

        app(CompetitionLeagueScheduleService::class)->generate($category, $this->actor);
        $this->lifecycle->transition($competition, CompetitionStatus::Active);
        $this->playLeague($category, $strength);

        $bracket = app(CompetitionPhaseService::class)->closePhase($category->refresh(), $this->actor);
        app(CompetitionBracketService::class)->lock($bracket, $this->actor);
        $this->playKnockout($category, $strength);
        $this->lifecycle->transition($competition->refresh(), CompetitionStatus::Completed);
    }

    /**
     * @param  array<string, int>  $strength
     */
    private function playLeague(CompetitionCategory $category, array $strength): void
    {
        $matches = CompetitionMatch::query()
            ->where('competition_category_id', $category->getKey())
            ->whereNull('competition_bracket_tie_id')
            ->where('status', CompetitionMatchStatus::Draft->value)
            ->orderBy('matchday')->orderBy('created_at')->orderBy('id')
            ->get();

        foreach ($matches as $match) {
            $this->playMatch($match, $strength, allowDraw: true);
        }
    }

    /**
     * Plays every knockout match whose two teams are known, round after round, until none is left.
     *
     * @param  array<string, int>  $strength
     */
    private function playKnockout(CompetitionCategory $category, array $strength): void
    {
        for ($pass = 0; $pass < 8; $pass++) {
            $ready = CompetitionMatch::query()
                ->where('competition_category_id', $category->getKey())
                ->whereNotNull('competition_bracket_tie_id')
                ->where('status', CompetitionMatchStatus::Draft->value)
                ->whereNotNull('home_entry_id')->whereNotNull('away_entry_id')
                ->orderBy('created_at')->orderBy('id')
                ->get();

            if ($ready->isEmpty()) {
                return;
            }

            foreach ($ready as $match) {
                $this->playMatch($match, $strength, allowDraw: false);
            }
        }
    }

    /**
     * @param  array<string, int>  $strength
     */
    private function playMatch(CompetitionMatch $match, array $strength, bool $allowDraw): void
    {
        $matches = app(CompetitionMatchService::class);
        $results = app(MatchResultService::class);
        $this->matchCounter++;

        $matches->schedule($match, now()->subDays(45)->addHours($this->matchCounter * 5), null, null, $this->actor);
        $matches->start($match->refresh(), $this->actor);
        $matches->end($match->refresh(), $this->actor);

        $match->refresh();
        [$homeScore, $awayScore] = $this->score(
            $strength[(string) $match->home_entry_id] ?? 0,
            $strength[(string) $match->away_entry_id] ?? 0,
            $allowDraw,
        );

        app(MatchEventService::class)->createEventsForResult($match, $this->matchEvents($match, $homeScore, $awayScore), $this->actor);

        $draft = $results->saveDraft($match->refresh(), [
            'home_score' => $homeScore,
            'away_score' => $awayScore,
            'decision_method' => 'regular_time',
            'notes' => 'Hasil contoh dari seeder.',
        ], $this->actor);
        $results->confirm($draft, $this->actor);
    }

    /**
     * Builds the goal events for the final score plus an occasional yellow card for the side that conceded more.
     *
     * @return list<array{type: string, competition_entry_id: string, primary_competition_roster_id: string, secondary_competition_roster_id: null, minute: int, stoppage_minute: null, notes: null}>
     */
    private function matchEvents(CompetitionMatch $match, int $homeScore, int $awayScore): array
    {
        $events = [];

        foreach ([[(string) $match->home_entry_id, $homeScore], [(string) $match->away_entry_id, $awayScore]] as [$entryId, $goals]) {
            $rosterIds = CompetitionRoster::query()
                ->where('competition_entry_id', $entryId)
                ->where('status', CompetitionRosterStatus::Verified->value)
                ->orderBy('id')
                ->pluck('id')
                ->values();

            for ($goal = 0; $goal < $goals; $goal++) {
                $events[] = $this->event('goal', $entryId, (string) $rosterIds[($this->matchCounter + $goal * 3) % min(7, $rosterIds->count()) + 2], 12 + $goal * 17 + $this->matchCounter % 6);
            }
        }

        if ($this->matchCounter % 3 === 0) {
            $entryId = $homeScore >= $awayScore ? (string) $match->away_entry_id : (string) $match->home_entry_id;
            $rosterId = (string) CompetitionRoster::query()
                ->where('competition_entry_id', $entryId)
                ->where('status', CompetitionRosterStatus::Verified->value)
                ->orderBy('id')->skip($this->matchCounter % 9)->value('id');
            $events[] = $this->event('yellow_card', $entryId, $rosterId, 55 + $this->matchCounter % 20);
        }

        return $events;
    }

    /**
     * @return array{type: string, competition_entry_id: string, primary_competition_roster_id: string, secondary_competition_roster_id: null, minute: int, stoppage_minute: null, notes: null}
     */
    private function event(string $type, string $entryId, string $rosterId, int $minute): array
    {
        return [
            'type' => $type,
            'competition_entry_id' => $entryId,
            'primary_competition_roster_id' => $rosterId,
            'secondary_competition_roster_id' => null,
            'minute' => $minute,
            'stoppage_minute' => null,
            'notes' => null,
        ];
    }

    /**
     * @return array{int, int}
     */
    private function score(int $homeRank, int $awayRank, bool $allowDraw): array
    {
        $sum = $homeRank + $awayRank;

        if ($allowDraw && $sum % 7 === 3) {
            return [1, 1];
        }

        $winnerGoals = 1 + ($sum % 3);
        $loserGoals = min($sum % 2 === 0 ? 0 : 1, $winnerGoals - 1);

        return $homeRank <= $awayRank ? [$winnerGoals, $loserGoals] : [$loserGoals, $winnerGoals];
    }

    /**
     * @param  list<CompetitionEntry>  $registered
     * @return array<string, int>
     */
    private function strengthByRegistration(array $registered): array
    {
        return collect($registered)->values()
            ->mapWithKeys(fn (CompetitionEntry $entry, int $rank): array => [(string) $entry->getKey() => $rank])
            ->all();
    }
}
