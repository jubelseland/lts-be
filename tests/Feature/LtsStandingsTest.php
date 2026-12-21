<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Enums\StandingsTieBreaker;
use App\Filament\Lts\Pages\CompetitionStandings as CompetitionStandingsPage;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPlayerStatistic;
use App\Models\CompetitionRound;
use App\Models\CompetitionStanding;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use App\Services\PlayerStatisticsService;
use App\Services\StandingsService;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('competition categories default standings points and ordered tie breakers', function (): void {
    $category = CompetitionCategory::factory()->create();

    expect($category->points_for_win)->toBe(3)
        ->and($category->points_for_draw)->toBe(1)
        ->and($category->points_for_loss)->toBe(0)
        ->and($category->standings_tie_breakers)->toBe(array_map(
            fn (StandingsTieBreaker $criterion): string => $criterion->value,
            StandingsTieBreaker::defaults(),
        ));
});

test('competition categories reject invalid points and duplicate or unsupported tie breakers', function (): void {
    $category = CompetitionCategory::factory()->create();

    expect(fn () => $category->forceFill(['points_for_win' => -1])->save())
        ->toThrow(ValidationException::class);

    $category->refresh();

    expect(fn () => $category->forceFill([
        'standings_tie_breakers' => [
            StandingsTieBreaker::GoalsFor->value,
            StandingsTieBreaker::GoalsFor->value,
        ],
    ])->save())->toThrow(ValidationException::class);

    $category->refresh();

    expect(fn () => $category->forceFill(['standings_tie_breakers' => ['unknown_rule']])->save())
        ->toThrow(ValidationException::class);
});

test('competition categories reject malformed nested tie breaker input', function (): void {
    $category = CompetitionCategory::factory()->create();

    expect(fn () => $category->forceFill(['standings_tie_breakers' => [['not-a-code']]])->save())
        ->toThrow(ValidationException::class);
});

test('competition category standings rules cannot change after competition activates', function (): void {
    $category = CompetitionCategory::factory()->create();

    DB::table('competitions')->where('id', $category->competition_id)->update([
        'status' => CompetitionStatus::Active->value,
    ]);

    expect(fn () => $category->forceFill(['points_for_win' => 4])->save())
        ->toThrow(ValidationException::class);
});

test('standings rebuild aggregates official scores and configured points for approved entries', function (): void {
    $category = CompetitionCategory::factory()->create([
        'points_for_win' => 2,
        'points_for_draw' => 1,
        'points_for_loss' => 0,
    ]);
    $home = standingsApprovedEntry($category, 'Home');
    $away = standingsApprovedEntry($category, 'Away');
    $idle = standingsApprovedEntry($category, 'Idle');
    standingsOfficialMatch($category, $home, $away, 3, 1);

    app(StandingsService::class)->rebuildCategory($category);

    $standings = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get()->keyBy('competition_entry_id');

    expect($standings)->toHaveCount(3)
        ->and($standings[$home->getKey()]->played)->toBe(1)
        ->and($standings[$home->getKey()]->wins)->toBe(1)
        ->and($standings[$home->getKey()]->goals_for)->toBe(3)
        ->and($standings[$home->getKey()]->goals_against)->toBe(1)
        ->and($standings[$home->getKey()]->goal_difference)->toBe(2)
        ->and($standings[$home->getKey()]->points)->toBe(2)
        ->and($standings[$away->getKey()]->losses)->toBe(1)
        ->and($standings[$away->getKey()]->points)->toBe(0)
        ->and($standings[$idle->getKey()]->played)->toBe(0)
        ->and($standings[$idle->getKey()]->points)->toBe(0);
});

test('standings excludes cancelled, unconfirmed, and round matches from a category table', function (): void {
    $category = CompetitionCategory::factory()->create();
    $home = standingsApprovedEntry($category, 'Home');
    $away = standingsApprovedEntry($category, 'Away');
    $cancelled = standingsOfficialMatch($category, $home, $away, 9, 0, CompetitionMatchStatus::Cancelled);
    $draft = standingsOfficialMatch($category, $home, $away, 0, 8, CompetitionMatchStatus::Completed, 'draft');
    $round = CompetitionRound::factory()->for($category, 'category')->create();
    standingsOfficialMatch($category, $home, $away, 7, 0, CompetitionMatchStatus::Completed, 'confirmed', $round);

    app(StandingsService::class)->rebuildCategory($category);

    $standings = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get()->keyBy('competition_entry_id');

    expect($standings[$home->getKey()]->played)->toBe(0)
        ->and($standings[$away->getKey()]->played)->toBe(0)
        ->and($cancelled->refresh()->status)->toBe(CompetitionMatchStatus::Cancelled)
        ->and($draft->refresh()->status)->toBe(CompetitionMatchStatus::Completed);
});

test('categories with groups rebuild one isolated table per group and never a merged category table', function (): void {
    $category = CompetitionCategory::factory()->create();
    $groupA = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group A']);
    $groupB = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group B']);
    $a1 = standingsApprovedEntry($category, 'A1');
    $a2 = standingsApprovedEntry($category, 'A2');
    $b1 = standingsApprovedEntry($category, 'B1');
    $b2 = standingsApprovedEntry($category, 'B2');
    DB::table('competition_group_entries')->insert([
        ['id' => (string) Str::uuid(), 'competition_group_id' => $groupA->getKey(), 'competition_entry_id' => $a1->getKey(), 'created_at' => now(), 'updated_at' => now()],
        ['id' => (string) Str::uuid(), 'competition_group_id' => $groupA->getKey(), 'competition_entry_id' => $a2->getKey(), 'created_at' => now(), 'updated_at' => now()],
        ['id' => (string) Str::uuid(), 'competition_group_id' => $groupB->getKey(), 'competition_entry_id' => $b1->getKey(), 'created_at' => now(), 'updated_at' => now()],
        ['id' => (string) Str::uuid(), 'competition_group_id' => $groupB->getKey(), 'competition_entry_id' => $b2->getKey(), 'created_at' => now(), 'updated_at' => now()],
    ]);
    standingsOfficialMatch($category, $a1, $a2, 2, 0, CompetitionMatchStatus::Completed, 'confirmed', null, $groupA);
    standingsOfficialMatch($category, $b1, $b2, 0, 1, CompetitionMatchStatus::Completed, 'confirmed', null, $groupB);

    app(StandingsService::class)->rebuildCategory($category);

    $rows = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get();

    expect($rows)->toHaveCount(4)
        ->and($rows->where('competition_group_id', $groupA->getKey())->pluck('competition_entry_id')->all())
        ->toContain($a1->getKey(), $a2->getKey())
        ->and($rows->where('competition_group_id', $groupB->getKey())->pluck('competition_entry_id')->all())
        ->toContain($b1->getKey(), $b2->getKey())
        ->and($rows->whereNull('competition_group_id'))->toBeEmpty();
});

test('standings rebuild repairs totals and removes rows for entries no longer approved', function (): void {
    $category = CompetitionCategory::factory()->create();
    $winner = standingsApprovedEntry($category, 'Winner');
    $withdrawn = standingsApprovedEntry($category, 'Withdrawn');
    standingsOfficialMatch($category, $winner, $withdrawn, 2, 0);
    $service = app(StandingsService::class);
    $service->rebuildCategory($category);

    DB::table('competition_standings')->where('competition_entry_id', $winner->getKey())->update(['points' => 88]);
    DB::table('competition_entries')->where('id', $withdrawn->getKey())->update(['status' => 'withdrawn']);

    $service->rebuildCategory($category);

    expect(CompetitionStanding::query()->where('competition_entry_id', $winner->getKey())->value('points'))->toBe(0)
        ->and(CompetitionStanding::query()->where('competition_entry_id', $withdrawn->getKey())->exists())->toBeFalse();
});

test('projection rows cannot be directly mutated and category scope uniqueness is enforced', function (): void {
    $category = CompetitionCategory::factory()->create();
    $entry = standingsApprovedEntry($category, 'Entry');
    app(StandingsService::class)->rebuildCategory($category);
    $standing = CompetitionStanding::query()->where('competition_entry_id', $entry->getKey())->firstOrFail();

    expect(fn () => $standing->save())->toThrow(ValidationException::class)
        ->and(fn () => $standing->delete())->toThrow(ValidationException::class)
        ->and(fn () => DB::table('competition_standings')->insert([
            'id' => (string) Str::uuid(),
            'competition_category_id' => $category->getKey(),
            'competition_group_id' => null,
            'competition_entry_id' => $entry->getKey(),
            'rank' => 1,
            'rebuilt_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]))->toThrow(QueryException::class);
});

test('head to head breaks a two entry tie using only their confirmed category meetings', function (): void {
    $category = CompetitionCategory::factory()->create();
    $alpha = standingsApprovedEntry($category, 'Alpha');
    $bravo = standingsApprovedEntry($category, 'Bravo');
    $charlie = standingsApprovedEntry($category, 'Charlie');
    $alphaId = 'ffffffff-ffff-4fff-8fff-ffffffffffff';
    $bravoId = '00000000-0000-4000-8000-000000000000';
    DB::table('competition_entries')->where('id', $alpha->getKey())->update(['id' => $alphaId]);
    DB::table('competition_entries')->where('id', $bravo->getKey())->update(['id' => $bravoId]);
    $alpha = CompetitionEntry::query()->findOrFail($alphaId);
    $bravo = CompetitionEntry::query()->findOrFail($bravoId);
    standingsOfficialMatch($category, $alpha, $bravo, 1, 0);
    standingsOfficialMatch($category, $alpha, $charlie, 1, 2);
    standingsOfficialMatch($category, $bravo, $charlie, 2, 1);

    app(StandingsService::class)->rebuildCategory($category);

    $alphaStanding = CompetitionStanding::query()->where('competition_entry_id', $alpha->getKey())->firstOrFail();
    $bravoStanding = CompetitionStanding::query()->where('competition_entry_id', $bravo->getKey())->firstOrFail();

    expect($alphaStanding->points)->toBe($bravoStanding->points)
        ->and($alphaStanding->goal_difference)->toBe($bravoStanding->goal_difference)
        ->and($alphaStanding->goals_for)->toBe($bravoStanding->goals_for)
        ->and($alphaStanding->rank)->toBeLessThan($bravoStanding->rank)
        ->and($alphaStanding->is_tied)->toBeFalse()
        ->and($bravoStanding->is_tied)->toBeFalse();
});

test('multi entry unresolved head to head tie is marked without using penalty tally', function (): void {
    $category = CompetitionCategory::factory()->create();
    $alpha = standingsApprovedEntry($category, 'Alpha');
    $bravo = standingsApprovedEntry($category, 'Bravo');
    $charlie = standingsApprovedEntry($category, 'Charlie');
    standingsOfficialMatch($category, $alpha, $bravo, 2, 0);
    standingsOfficialMatch($category, $bravo, $charlie, 2, 0);
    standingsOfficialMatch($category, $charlie, $alpha, 2, 0);

    app(StandingsService::class)->rebuildCategory($category);

    $rows = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get();
    expect($rows->pluck('points')->unique()->all())->toBe([3])
        ->and($rows->pluck('goal_difference')->unique()->all())->toBe([0])
        ->and($rows->pluck('goals_for')->unique()->all())->toBe([2])
        ->and($rows->pluck('is_tied')->unique()->all())->toBe([true]);
});

test('head to head criteria continue only within the still tied subgroup', function (): void {
    $category = CompetitionCategory::factory()->create([
        'standings_tie_breakers' => [
            StandingsTieBreaker::HeadToHeadPoints->value,
            StandingsTieBreaker::HeadToHeadGoalsFor->value,
        ],
    ]);
    $alpha = standingsApprovedEntry($category, 'Alpha');
    $bravo = standingsApprovedEntry($category, 'Bravo');
    $charlie = standingsApprovedEntry($category, 'Charlie');
    $outsideOne = standingsApprovedEntry($category, 'Outside One');
    $outsideTwo = standingsApprovedEntry($category, 'Outside Two');
    standingsOfficialMatch($category, $alpha, $bravo, 0, 0);
    standingsOfficialMatch($category, $alpha, $charlie, 2, 0);
    standingsOfficialMatch($category, $bravo, $charlie, 1, 0);
    standingsOfficialMatch($category, $charlie, $outsideOne, 1, 0);
    standingsOfficialMatch($category, $charlie, $outsideTwo, 0, 0);

    app(StandingsService::class)->rebuildCategory($category);

    $standings = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get()->keyBy('competition_entry_id');
    expect($standings[$alpha->getKey()]->points)->toBe(4)
        ->and($standings[$bravo->getKey()]->points)->toBe(4)
        ->and($standings[$charlie->getKey()]->points)->toBe(4)
        ->and($standings[$alpha->getKey()]->is_tied)->toBeTrue()
        ->and($standings[$bravo->getKey()]->is_tied)->toBeTrue()
        ->and($standings[$charlie->getKey()]->is_tied)->toBeFalse()
        ->and($standings[$alpha->getKey()]->rank)->toBeLessThan($standings[$charlie->getKey()]->rank)
        ->and($standings[$bravo->getKey()]->rank)->toBeLessThan($standings[$charlie->getKey()]->rank);
});

test('penalty shootout winner does not alter standings base score outcome', function (): void {
    $category = CompetitionCategory::factory()->create();
    $home = standingsApprovedEntry($category, 'Home');
    $away = standingsApprovedEntry($category, 'Away');
    standingsOfficialMatch($category, $home, $away, 1, 1, CompetitionMatchStatus::Completed, 'confirmed', null, null, 'penalties', 5, 4);

    app(StandingsService::class)->rebuildCategory($category);

    $standings = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get()->keyBy('competition_entry_id');
    expect($standings[$home->getKey()]->draws)->toBe(1)
        ->and($standings[$away->getKey()]->draws)->toBe(1)
        ->and($standings[$home->getKey()]->wins)->toBe(0)
        ->and($standings[$home->getKey()]->points)->toBe(1)
        ->and($standings[$away->getKey()]->points)->toBe(1);
});

test('confirm and reopen rebuild standalone standings in the same result lifecycle', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $permission = LtsPermission::query()->where('key', 'results.manage')->firstOrFail();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach($permission->getKey());
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach($role->getKey());
    $category = CompetitionCategory::factory()->create();
    $home = standingsApprovedEntry($category, 'Home');
    $away = standingsApprovedEntry($category, 'Away');
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $match->refresh();
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match, [
        'home_score' => 2,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil diperiksa.',
    ], $actor);
    $confirmed = $service->confirm($result, $actor);

    $homeStanding = CompetitionStanding::query()->where('competition_entry_id', $home->getKey())->firstOrFail();
    expect($confirmed->isOfficial())->toBeTrue()
        ->and($homeStanding->wins)->toBe(1)
        ->and($homeStanding->points)->toBe(3);

    $service->reopen($confirmed, 'Koreksi skor.', $actor);
    expect(CompetitionStanding::query()->where('competition_entry_id', $home->getKey())->firstOrFail()->played)->toBe(0);

    $corrected = $service->saveDraft($match->refresh(), [
        'home_score' => 0,
        'away_score' => 2,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Koreksi diverifikasi.',
    ], $actor);
    $service->confirm($corrected, $actor);

    expect(CompetitionStanding::query()->where('competition_entry_id', $home->getKey())->firstOrFail()->losses)->toBe(1)
        ->and(CompetitionStanding::query()->where('competition_entry_id', $away->getKey())->firstOrFail()->wins)->toBe(1);
});

test('confirming a group match rebuilds only its group table', function (): void {
    $actor = standingsOperator(['results.manage']);
    $category = CompetitionCategory::factory()->create();
    $home = standingsApprovedEntry($category, 'Group Home');
    $away = standingsApprovedEntry($category, 'Group Away');
    $group = CompetitionGroup::factory()->for($category, 'category')->create();
    DB::table('competition_group_entries')->insert([
        ['id' => (string) Str::uuid(), 'competition_group_id' => $group->getKey(), 'competition_entry_id' => $home->getKey(), 'created_at' => now(), 'updated_at' => now()],
        ['id' => (string) Str::uuid(), 'competition_group_id' => $group->getKey(), 'competition_entry_id' => $away->getKey(), 'created_at' => now(), 'updated_at' => now()],
    ]);
    $match = CompetitionMatch::factory()->forCategory($category)->inGroup($group)->withDirectEntries($home, $away)->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match->refresh(), [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil diperiksa.',
    ], $actor);
    $service->confirm($result, $actor);

    $rows = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get();
    expect($rows)->toHaveCount(2)
        ->and($rows->where('competition_group_id', $group->getKey()))->toHaveCount(2)
        ->and($rows->whereNull('competition_group_id'))->toBeEmpty();
});

test('confirming a round match does not create standings', function (): void {
    $actor = standingsOperator(['results.manage']);
    $category = CompetitionCategory::factory()->create();
    $home = standingsApprovedEntry($category, 'Round Home');
    $away = standingsApprovedEntry($category, 'Round Away');
    $round = CompetitionRound::factory()->for($category, 'category')->create();
    $match = CompetitionMatch::factory()->forCategory($category)->inRound($round)->withDirectEntries($home, $away)->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match->refresh(), [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil diperiksa.',
    ], $actor);
    $service->confirm($result, $actor);

    expect(CompetitionStanding::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);
});

test('result confirmation rolls back when the standings rebuild fails', function (): void {
    $actor = standingsOperator(['results.manage']);
    $category = CompetitionCategory::factory()->create();
    $home = standingsApprovedEntry($category, 'Rollback Home');
    $away = standingsApprovedEntry($category, 'Rollback Away');
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match->refresh(), [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil diperiksa.',
    ], $actor);
    $standings = Mockery::mock(StandingsService::class);
    $standings->shouldReceive('rebuildForMatch')->once()->andThrow(new RuntimeException('Rebuild failed.'));
    app()->instance(StandingsService::class, $standings);

    expect(fn () => app(MatchResultService::class)->confirm($result, $actor))->toThrow(RuntimeException::class);

    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($result->refresh()->status->value)->toBe('draft')
        ->and(CompetitionStanding::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);
});

test('result and standings roll back when player statistics rebuild fails', function (): void {
    $actor = standingsOperator(['results.manage']);
    $category = CompetitionCategory::factory()->create();
    $home = standingsApprovedEntry($category, 'Atomic Home');
    $away = standingsApprovedEntry($category, 'Atomic Away');
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $service = app(MatchResultService::class);
    $result = $service->saveDraft($match->refresh(), [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Hasil diperiksa.',
    ], $actor);
    $statistics = Mockery::mock(PlayerStatisticsService::class);
    $statistics->shouldReceive('rebuildCategory')->once()->andThrow(new RuntimeException('Player statistics rebuild failed.'));
    app()->instance(PlayerStatisticsService::class, $statistics);

    expect(fn () => app(MatchResultService::class)->confirm($result, $actor))->toThrow(RuntimeException::class);

    expect($match->refresh()->status)->toBe(CompetitionMatchStatus::AwaitingResult)
        ->and($result->refresh()->status->value)->toBe('draft')
        ->and(CompetitionStanding::query()->where('competition_category_id', $category->getKey())->count())->toBe(0)
        ->and(CompetitionPlayerStatistic::query()->where('competition_category_id', $category->getKey())->count())->toBe(0);
});

test('standings page is LTS-only and requires statistics view permission', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $permission = LtsPermission::query()->where('key', 'statistics.view')->firstOrFail();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach($permission->getKey());
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach($role->getKey());

    $this->actingAs($actor, 'lts')
        ->get('/lts/standings')
        ->assertOk()
        ->assertSee('Klasemen');

    $this->get('/platform/standings')->assertNotFound();
    $this->get('/app/standings')->assertNotFound();
});

test('standings page denies an LTS user without statistics view permission', function (): void {
    $this->actingAs(LtsUser::factory()->create(), 'lts')
        ->get('/lts/standings')
        ->assertForbidden();
});

test('standings table is read only and has no manual rebuild action', function (): void {
    $category = standingsLeagueCategory();
    $home = standingsApprovedEntry($category, 'Home');
    $away = standingsApprovedEntry($category, 'Away');
    standingsOfficialMatch($category, $home, $away, 1, 0);
    app(StandingsService::class)->rebuildCategory($category);
    $rows = CompetitionStanding::query()->where('competition_category_id', $category->getKey())->get();
    $manager = standingsOperator(['statistics.view', 'statistics.rebuild']);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($manager, 'lts')->test(CompetitionStandingsPage::class)
        ->fillForm(['competition_id' => $category->competition_id, 'competition_category_id' => $category->getKey()])
        ->assertCanSeeTableRecords($rows)
        ->assertActionDoesNotExist('rebuildStandings')
        ->assertDontSee('Bangun Ulang Klasemen');
});

test('standings page preselects a competition and category and shows a summary', function (): void {
    $category = standingsLeagueCategory();
    $home = standingsApprovedEntry($category, 'Home');
    $away = standingsApprovedEntry($category, 'Away');
    standingsOfficialMatch($category, $home, $away, 3, 1);
    app(StandingsService::class)->rebuildCategory($category);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs(standingsOperator(['statistics.view']), 'lts')->test(CompetitionStandingsPage::class)
        ->assertSet('data.competition_id', (string) $category->competition_id)
        ->assertSet('data.competition_category_id', (string) $category->getKey())
        ->assertSee('Pemuncak klasemen')
        ->assertSee($home->load(['tenant', 'tournamentTeam'])->participantLabel())
        ->assertSee('Rata-rata 4 gol per pertandingan');
});

test('standings page falls back to valid filters when the url holds a mismatched category', function (): void {
    $category = standingsLeagueCategory();
    $other = standingsLeagueCategory();
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::withQueryParams(['filter' => [
        'competition_id' => (string) $category->competition_id,
        'competition_category_id' => (string) $other->getKey(),
    ]])->actingAs(standingsOperator(['statistics.view']), 'lts')->test(CompetitionStandingsPage::class)
        ->assertSet('data.competition_id', (string) $category->competition_id)
        ->assertSet('data.competition_category_id', (string) $category->getKey());
});

test('changing the group filter refreshes the standings table', function (): void {
    $category = standingsLeagueCategory();
    $entries = [];

    foreach (['Grup A' => 'Elang', 'Grup B' => 'Garuda'] as $groupName => $teamName) {
        $group = CompetitionGroup::factory()->for($category, 'category')->create(['name' => $groupName]);
        $home = standingsApprovedEntry($category, $teamName . ' Satu');
        $away = standingsApprovedEntry($category, $teamName . ' Dua');
        DB::table('competition_group_entries')->insert(collect([$home, $away])->map(fn (CompetitionEntry $entry, int $index): array => [
            'id' => (string) Str::uuid(),
            'competition_group_id' => $group->getKey(),
            'competition_entry_id' => $entry->getKey(),
            'sort_order' => $index + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ])->all());
        standingsOfficialMatch($category, $home, $away, 1, 0, group: $group);
        $entries[$groupName] = ['group' => $group, 'home' => $home];
    }

    app(StandingsService::class)->rebuildCategory($category);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $page = Livewire::actingAs(standingsOperator(['statistics.view']), 'lts')->test(CompetitionStandingsPage::class)
        ->set('data.competition_group_id', (string) $entries['Grup B']['group']->getKey());

    $rows = $page->instance()->getTableRecords()->pluck('competition_entry_id');

    expect($rows)->toContain($entries['Grup B']['home']->getKey())
        ->not->toContain($entries['Grup A']['home']->getKey())
        ->and($page->instance()->getSchema('form')->getFlatFields(withHidden: true)['competition_group_id']->isLive())->toBeTrue();
});

function standingsLeagueCategory(): CompetitionCategory
{
    return CompetitionCategory::factory()
        ->for(Competition::factory()->state(['type' => CompetitionType::League]), 'competition')
        ->create();
}

function standingsApprovedEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => $name]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'approved']);

    return $entry->refresh();
}

/** @param list<string> $permissionKeys */
function standingsOperator(array $permissionKeys): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $role = LtsRole::factory()->create();
    $permissionIds = LtsPermission::query()->whereIn('key', $permissionKeys)->pluck('id')->all();
    $role->permissions()->attach($permissionIds);
    $operator = LtsUser::factory()->create();
    $operator->roles()->attach($role->getKey());

    return $operator;
}

function standingsOfficialMatch(
    CompetitionCategory $category,
    CompetitionEntry $home,
    CompetitionEntry $away,
    int $homeScore,
    int $awayScore,
    CompetitionMatchStatus $matchStatus = CompetitionMatchStatus::Completed,
    string $resultStatus = 'confirmed',
    ?CompetitionRound $round = null,
    ?CompetitionGroup $group = null,
    string $decisionMethod = 'regular_time',
    ?int $homePenaltyScore = null,
    ?int $awayPenaltyScore = null,
): CompetitionMatch {
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)
        ->when($round !== null, fn ($factory) => $factory->inRound($round))
        ->when($group !== null, fn ($factory) => $factory->inGroup($group))
        ->create();
    DB::table('matches')->where('id', $match->getKey())->update(['status' => $matchStatus->value]);

    DB::table('match_results')->insert([
        'id' => (string) Str::uuid(),
        'competition_match_id' => $match->getKey(),
        'status' => $resultStatus,
        'home_score' => $homeScore,
        'away_score' => $awayScore,
        'decision_method' => $decisionMethod,
        'home_penalty_score' => $homePenaltyScore,
        'away_penalty_score' => $awayPenaltyScore,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $match->refresh();
}
