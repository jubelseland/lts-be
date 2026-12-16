<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\MatchResultStatus;
use App\Filament\Lts\Pages\CompetitionStatistics;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRoster;
use App\Models\CompetitionRound;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Student;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\PlayerStatisticsService;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function ltsPlayerStatisticsRoster(CompetitionCategory $category, string $label): CompetitionRoster
{
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'display_name' => $label,
    ]);

    return CompetitionRoster::factory()->create([
        'competition_entry_id' => $entry->getKey(),
        'student_id' => Student::factory()->create(['name' => $label])->getKey(),
    ]);
}

function ltsPlayerStatisticsEvent(CompetitionMatch $match, CompetitionEntry $entry, string $type, ?CompetitionRoster $primary, ?CompetitionRoster $secondary, int $sequence): void
{
    DB::table('match_events')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'competition_entry_id' => $entry->getKey(),
        'type' => $type,
        'primary_competition_roster_id' => $primary?->getKey(),
        'secondary_competition_roster_id' => $secondary?->getKey(),
        'minute' => $sequence,
        'stoppage_minute' => null,
        'sequence_number' => $sequence,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('statistics rebuild counts official player facts while excluding unconfirmed matches', function () {
    $category = CompetitionCategory::factory()->for(Competition::factory())->create();
    $starter = ltsPlayerStatisticsRoster($category, 'Starter');
    $substitute = ltsPlayerStatisticsRoster($category, 'Substitute');
    $unusedSubstitute = ltsPlayerStatisticsRoster($category, 'Unused');
    $dismissedBenchPlayer = ltsPlayerStatisticsRoster($category, 'Bench card');
    $ownGoalPlayer = ltsPlayerStatisticsRoster($category, 'Own goal');
    $homeEntry = $starter->entry;
    $awayEntry = $substitute->entry;

    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($homeEntry, $awayEntry)->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => MatchResultStatus::Confirmed->value,
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'confirmed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    foreach ([[$starter, 'starter'], [$substitute, 'substitute'], [$unusedSubstitute, 'substitute'], [$dismissedBenchPlayer, 'substitute'], [$ownGoalPlayer, 'substitute']] as [$roster, $role]) {
        DB::table('match_lineups')->insert([
            'id' => (string) Str::uuid(),
            'competition_match_id' => $match->getKey(),
            'competition_roster_id' => $roster->getKey(),
            'role' => $role,
            'is_captain' => false,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    ltsPlayerStatisticsEvent($match, $homeEntry, 'goal', $starter, null, 1);
    ltsPlayerStatisticsEvent($match, $homeEntry, 'own_goal', $ownGoalPlayer, null, 2);
    ltsPlayerStatisticsEvent($match, $awayEntry, 'substitution', $starter, $substitute, 3);
    ltsPlayerStatisticsEvent($match, $awayEntry, 'substitution', $starter, $substitute, 4);
    ltsPlayerStatisticsEvent($match, $homeEntry, 'yellow_card', $starter, null, 5);
    ltsPlayerStatisticsEvent($match, $homeEntry, 'second_yellow_red', $starter, null, 6);
    ltsPlayerStatisticsEvent($match, $homeEntry, 'red_card', $dismissedBenchPlayer, null, 7);

    $unconfirmedMatch = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($homeEntry, $awayEntry)->create();
    DB::table('matches')->where('id', $unconfirmedMatch->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $unconfirmedMatch->getKey(),
        'status' => MatchResultStatus::Draft->value,
        'home_score' => 0,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    ltsPlayerStatisticsEvent($unconfirmedMatch, $homeEntry, 'goal', $starter, null, 1);

    $statistics = app(PlayerStatisticsService::class)->rebuildCategory($category)->keyBy('competition_roster_id');

    expect($statistics)->toHaveCount(4)
        ->and($statistics[$starter->getKey()]->appearances)->toBe(1)
        ->and($statistics[$starter->getKey()]->starts)->toBe(1)
        ->and($statistics[$starter->getKey()]->goals)->toBe(1)
        ->and($statistics[$starter->getKey()]->yellow_cards)->toBe(1)
        ->and($statistics[$starter->getKey()]->second_yellow_reds)->toBe(1)
        ->and($statistics[$substitute->getKey()]->appearances)->toBe(1)
        ->and($statistics[$substitute->getKey()]->substitute_appearances)->toBe(1)
        ->and(isset($statistics[$unusedSubstitute->getKey()]))->toBeFalse()
        ->and($statistics[$dismissedBenchPlayer->getKey()]->appearances)->toBe(0)
        ->and($statistics[$dismissedBenchPlayer->getKey()]->straight_red_cards)->toBe(1)
        ->and($statistics[$ownGoalPlayer->getKey()]->goals)->toBe(0)
        ->and($statistics[$ownGoalPlayer->getKey()]->own_goals)->toBe(1);
});

test('statistics projection rejects direct model mutations and enforces unique category roster identity', function () {
    $category = CompetitionCategory::factory()->for(Competition::factory())->create();
    $roster = ltsPlayerStatisticsRoster($category, 'Player');

    expect(fn () => CompetitionPlayerStatistic::query()->create([
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
    ]))->toThrow(ValidationException::class);

    DB::table('competition_player_statistics')->insert([
        'id' => (string) Str::uuid(),
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
        'appearances' => 0,
        'starts' => 0,
        'substitute_appearances' => 0,
        'goals' => 0,
        'own_goals' => 0,
        'yellow_cards' => 0,
        'second_yellow_reds' => 0,
        'straight_red_cards' => 0,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(fn () => DB::table('competition_player_statistics')->insert([
        'id' => (string) Str::uuid(),
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
        'appearances' => 0,
        'starts' => 0,
        'substitute_appearances' => 0,
        'goals' => 0,
        'own_goals' => 0,
        'yellow_cards' => 0,
        'second_yellow_reds' => 0,
        'straight_red_cards' => 0,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);

});

test('postgres prevents negative player statistic counters', function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL check constraints are verified in the PostgreSQL test run.');
    }

    $category = CompetitionCategory::factory()->for(Competition::factory())->create();
    $roster = ltsPlayerStatisticsRoster($category, 'Negative counter');

    expect(fn () => DB::table('competition_player_statistics')->insert([
        'id' => (string) Str::uuid(),
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
        'appearances' => 0,
        'starts' => -1,
        'substitute_appearances' => 1,
        'goals' => 0,
        'own_goals' => 0,
        'yellow_cards' => 0,
        'second_yellow_reds' => 0,
        'straight_red_cards' => 0,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('postgres prevents projection appearances that do not equal starts and substitute appearances', function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL check constraints are verified in the PostgreSQL test run.');
    }

    $category = CompetitionCategory::factory()->for(Competition::factory())->create();
    $roster = ltsPlayerStatisticsRoster($category, 'Mismatched appearances');

    expect(fn () => DB::table('competition_player_statistics')->insert([
        'id' => (string) Str::uuid(),
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
        'appearances' => 0,
        'starts' => 1,
        'substitute_appearances' => 0,
        'goals' => 0,
        'own_goals' => 0,
        'yellow_cards' => 0,
        'second_yellow_reds' => 0,
        'straight_red_cards' => 0,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

test('category rebuild includes confirmed group and knockout round matches', function () {
    $category = CompetitionCategory::factory()->for(Competition::factory())->create();
    $home = ltsPlayerStatisticsRoster($category, 'Category scorer');
    $away = ltsPlayerStatisticsRoster($category, 'Opponent');
    $group = CompetitionGroup::factory()->for($category, 'category')->create();
    $round = CompetitionRound::factory()->for($category, 'category')->create();

    foreach ([
        CompetitionMatch::factory()->forCategory($category)->inGroup($group)->withDirectEntries($home->entry, $away->entry)->create(),
        CompetitionMatch::factory()->forCategory($category)->inRound($round)->withDirectEntries($home->entry, $away->entry)->create(),
    ] as $index => $match) {
        DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
        DB::table('match_results')->insert([
            'id' => (string) Str::uuid(),
            'competition_match_id' => $match->getKey(),
            'status' => MatchResultStatus::Confirmed->value,
            'home_score' => 1,
            'away_score' => 0,
            'decision_method' => 'regular_time',
            'confirmed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        ltsPlayerStatisticsEvent($match, $home->entry, 'goal', $home, null, $index + 1);
    }

    $statistics = app(PlayerStatisticsService::class)->rebuildCategory($category);

    expect($statistics)->toHaveCount(1)
        ->and($statistics->first()->goals)->toBe(2);
});

test('statistics page is protected by LTS permission and is not registered in other panels', function () {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $permission = LtsPermission::query()->where('key', 'statistics.view')->firstOrFail();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach($permission->getKey());
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach($role->getKey());

    $this->actingAs($actor, 'lts')->get('/lts/statistics')->assertOk()->assertSee('Statistik Pemain');
    $this->get('/platform/statistics')->assertNotFound();
    $this->get('/app/statistics')->assertNotFound();
});

test('statistics page denies an LTS user without view permission', function () {
    $this->actingAs(LtsUser::factory()->create(), 'lts')->get('/lts/statistics')->assertForbidden();
});

test('statistics manual rebuild requires rebuild permission and repairs stale rows', function () {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $category = CompetitionCategory::factory()->for(Competition::factory())->create();
    $roster = ltsPlayerStatisticsRoster($category, 'Stale projection');
    $viewPermission = LtsPermission::query()->where('key', 'statistics.view')->firstOrFail();
    $rebuildPermission = LtsPermission::query()->where('key', 'statistics.rebuild')->firstOrFail();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach([$viewPermission->getKey(), $rebuildPermission->getKey()]);
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach($role->getKey());
    DB::table('competition_player_statistics')->insert([
        'id' => (string) Str::uuid(),
        'competition_category_id' => $category->getKey(),
        'competition_roster_id' => $roster->getKey(),
        'appearances' => 0,
        'starts' => 0,
        'substitute_appearances' => 0,
        'goals' => 7,
        'own_goals' => 0,
        'yellow_cards' => 0,
        'second_yellow_reds' => 0,
        'straight_red_cards' => 0,
        'rebuilt_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $staleRow = CompetitionPlayerStatistic::query()->where('competition_roster_id', $roster->getKey())->firstOrFail();
    $viewerRole = LtsRole::factory()->create();
    $viewerRole->permissions()->attach($viewPermission->getKey());
    $viewer = LtsUser::factory()->create();
    $viewer->roles()->attach($viewerRole->getKey());

    Livewire::actingAs($viewer, 'lts')->test(CompetitionStatistics::class)
        ->fillForm(['competition_id' => $category->competition_id, 'competition_category_id' => $category->getKey()])
        ->assertCanSeeTableRecords([$staleRow])
        ->assertActionHidden('rebuildPlayerStatistics');

    Livewire::actingAs($actor, 'lts')->test(CompetitionStatistics::class)
        ->fillForm(['competition_id' => $category->competition_id, 'competition_category_id' => $category->getKey()])
        ->assertCanSeeTableRecords([$staleRow])
        ->assertActionVisible('rebuildPlayerStatistics')
        ->callAction('rebuildPlayerStatistics')
        ->assertNotified();

    expect(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->exists())->toBeFalse();
});

test('top scorer table shows shared competition ranks for tied goals', function () {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $category = CompetitionCategory::factory()->for(Competition::factory())->create();
    $leaders = [
        [ltsPlayerStatisticsRoster($category, 'Zeta'), 5, 1],
        [ltsPlayerStatisticsRoster($category, 'Alpha'), 5, 8],
        [ltsPlayerStatisticsRoster($category, 'Third'), 3, 9],
    ];
    $permission = LtsPermission::query()->where('key', 'statistics.view')->firstOrFail();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach($permission->getKey());
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach($role->getKey());

    foreach ($leaders as [$roster, $goals, $appearances]) {
        DB::table('competition_player_statistics')->insert([
            'id' => (string) Str::uuid(),
            'competition_category_id' => $category->getKey(),
            'competition_roster_id' => $roster->getKey(),
            'appearances' => $appearances,
            'starts' => $appearances,
            'substitute_appearances' => 0,
            'goals' => $goals,
            'own_goals' => 0,
            'yellow_cards' => 0,
            'second_yellow_reds' => 0,
            'straight_red_cards' => 0,
            'rebuilt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    Filament::setCurrentPanel(Filament::getPanel('lts'));
    $rows = CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->get()->keyBy('competition_roster_id');

    Livewire::actingAs($actor, 'lts')->test(CompetitionStatistics::class)
        ->fillForm(['competition_id' => $category->competition_id, 'competition_category_id' => $category->getKey()])
        ->assertCanSeeTableRecords($rows->all())
        ->assertTableColumnStateSet('scorer_rank', 1, $rows[$leaders[0][0]->getKey()])
        ->assertTableColumnStateSet('scorer_rank', 1, $rows[$leaders[1][0]->getKey()])
        ->assertTableColumnStateSet('scorer_rank', 3, $rows[$leaders[2][0]->getKey()]);
});
