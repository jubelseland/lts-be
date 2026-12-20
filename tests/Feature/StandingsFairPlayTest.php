<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionType;
use App\Enums\MatchEventType;
use App\Enums\StandingsTieBreaker;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Services\StandingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** @param list<string> $tieBreakers */
function fairPlayLeague(array $tieBreakers): CompetitionCategory
{
    return CompetitionCategory::factory()
        ->for(Competition::factory()->state(['type' => CompetitionType::League]), 'competition')
        ->create(['standings_tie_breakers' => $tieBreakers]);
}

function fairPlayEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => $name]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'approved']);

    return $entry->refresh();
}

/** @param list<array{CompetitionEntry, MatchEventType}> $cards */
function fairPlayMatch(
    CompetitionCategory $category,
    CompetitionEntry $home,
    CompetitionEntry $away,
    int $homeScore,
    int $awayScore,
    array $cards = [],
    ?CompetitionGroup $group = null,
): CompetitionMatch {
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)
        ->when($group !== null, fn ($factory) => $factory->inGroup($group))
        ->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => 'confirmed',
        'home_score' => $homeScore,
        'away_score' => $awayScore,
        'decision_method' => 'regular_time',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ($cards as $index => [$entry, $type]) {
        DB::table('match_events')->insert([
            'id' => (string) Str::uuid(),
            'competition_match_id' => $match->getKey(),
            'competition_entry_id' => $entry->getKey(),
            'type' => $type->value,
            'minute' => 10 + $index,
            'sequence_number' => $index + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    return $match->refresh();
}

/**
 * A and B both beat C and D 1-0, so they are level on points, goal difference and goals scored.
 *
 * @param  list<array{CompetitionEntry, MatchEventType}>  $cardsForA
 * @param  list<array{CompetitionEntry, MatchEventType}>  $cardsForB
 * @return array<string, CompetitionStanding>
 */
function fairPlayTable(CompetitionCategory $category, array $entries, array $cardsForA, array $cardsForB): array
{
    [$a, $b, $c, $d] = $entries;
    fairPlayMatch($category, $a, $c, 1, 0, $cardsForA);
    fairPlayMatch($category, $b, $d, 1, 0, $cardsForB);
    fairPlayMatch($category, $a, $d, 1, 0);
    fairPlayMatch($category, $b, $c, 1, 0);
    app(StandingsService::class)->rebuildCategory($category);

    return CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get()
        ->keyBy(fn (CompetitionStanding $row): string => $row->entry->display_name)->all();
}

/** @return list<CompetitionEntry> */
function fairPlayEntries(CompetitionCategory $category): array
{
    return array_map(fn (string $name): CompetitionEntry => fairPlayEntry($category, $name), ['A', 'B', 'C', 'D']);
}

test('fewer cards ranks higher when everything else is equal', function (): void {
    $category = fairPlayLeague(['goal_difference', 'goals_for', 'fair_play']);
    $entries = fairPlayEntries($category);
    [$a, $b] = $entries;

    $table = fairPlayTable($category, $entries, [[$a, MatchEventType::YellowCard]], [[$b, MatchEventType::RedCard]]);

    expect($table['A']->rank)->toBe(1)
        ->and($table['B']->rank)->toBe(2)
        ->and($table['A']->is_tied)->toBeFalse()
        ->and($table['B']->is_tied)->toBeFalse();
});

test('a second yellow weighs three and a straight red weighs four', function (): void {
    $category = fairPlayLeague(['goal_difference', 'goals_for', 'fair_play']);
    $entries = fairPlayEntries($category);
    [$a, $b] = $entries;

    $table = fairPlayTable($category, $entries, [[$a, MatchEventType::SecondYellowRed]], [[$b, MatchEventType::RedCard]]);

    expect($table['A']->rank)->toBe(1)
        ->and($table['B']->rank)->toBe(2);
});

test('three yellow cards weigh less than one straight red', function (): void {
    $category = fairPlayLeague(['goal_difference', 'goals_for', 'fair_play']);
    $entries = fairPlayEntries($category);
    [$a, $b] = $entries;
    $yellow = [$a, MatchEventType::YellowCard];

    $table = fairPlayTable($category, $entries, [$yellow, $yellow, $yellow], [[$b, MatchEventType::RedCard]]);

    expect($table['A']->rank)->toBe(1)
        ->and($table['B']->rank)->toBe(2);
});

test('equal card points leave the teams tied', function (): void {
    $category = fairPlayLeague(['goal_difference', 'goals_for', 'fair_play']);
    $entries = fairPlayEntries($category);
    [$a, $b] = $entries;

    $table = fairPlayTable($category, $entries, [[$a, MatchEventType::YellowCard]], [[$b, MatchEventType::YellowCard]]);

    expect($table['A']->is_tied)->toBeTrue()
        ->and($table['B']->is_tied)->toBeTrue();
});

test('cards from other group matches do not count', function (): void {
    $category = fairPlayLeague(['goal_difference', 'goals_for', 'fair_play']);
    $groupOne = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group 1']);
    $groupTwo = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group 2']);
    $a = fairPlayEntry($category, 'A');
    $b = fairPlayEntry($category, 'B');
    $c = fairPlayEntry($category, 'C');
    $d = fairPlayEntry($category, 'D');
    foreach ([[$groupOne, $a], [$groupOne, $b], [$groupTwo, $c], [$groupTwo, $d]] as [$group, $entry]) {
        DB::table('competition_group_entries')->insert([
            'id' => (string) Str::uuid(), 'competition_group_id' => $group->getKey(), 'competition_entry_id' => $entry->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    fairPlayMatch($category, $a, $b, 1, 1, [], $groupOne);
    fairPlayMatch($category, $c, $d, 1, 1, [[$c, MatchEventType::RedCard]], $groupTwo);

    app(StandingsService::class)->rebuildCategory($category);

    $rows = CompetitionStanding::query()->where('competition_group_id', $groupOne->getKey())->get();

    expect($rows->every(fn (CompetitionStanding $row): bool => $row->is_tied))->toBeTrue();
});

test('new age groups list fair play as the last tie breaker', function (): void {
    $category = CompetitionCategory::factory()->create()->refresh();

    expect(StandingsTieBreaker::defaults()[array_key_last(StandingsTieBreaker::defaults())])->toBe(StandingsTieBreaker::FairPlay)
        ->and($category->standings_tie_breakers[array_key_last($category->standings_tie_breakers)])->toBe('fair_play')
        ->and(StandingsTieBreaker::FairPlay->getLabel())->toBe('Fair play (kartu paling sedikit)');
});
