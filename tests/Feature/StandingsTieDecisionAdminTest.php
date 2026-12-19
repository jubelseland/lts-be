<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionStandings as CompetitionStandingsPage;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionStanding;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\StandingsService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** @param list<string> $permissionKeys */
function tieAdminOperator(array $permissionKeys): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->whereIn('key', $permissionKeys)->pluck('id')->all());
    $operator = LtsUser::factory()->create();
    $operator->roles()->attach($role->getKey());

    return $operator;
}

/**
 * A and B each beat C 1-0, so A and B are level on everything and C is third.
 *
 * @return array{CompetitionCategory, array<string, CompetitionEntry>, array<string, CompetitionStanding>}
 */
function tieAdminTable(): array
{
    $category = CompetitionCategory::factory()
        ->for(Competition::factory()->state(['type' => CompetitionType::League]), 'competition')
        ->create(['standings_tie_breakers' => ['goal_difference', 'goals_for']]);
    $entries = [];
    foreach (['A', 'B', 'C'] as $name) {
        $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => $name]);
        DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'approved']);
        $entries[$name] = $entry->refresh();
    }
    foreach (['A', 'B'] as $winner) {
        $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($entries[$winner], $entries['C'])->create();
        DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
        DB::table('match_results')->insert([
            'id' => (string) Str::uuid(), 'competition_match_id' => $match->getKey(), 'status' => 'confirmed',
            'home_score' => 1, 'away_score' => 0, 'decision_method' => 'regular_time', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    app(StandingsService::class)->rebuildCategory($category);

    return [$category, $entries, tieAdminRows($category)];
}

/** @return array<string, CompetitionStanding> */
function tieAdminRows(CompetitionCategory $category): array
{
    return CompetitionStanding::query()->where('competition_category_id', $category->getKey())->with('entry')->get()
        ->keyBy(fn (CompetitionStanding $row): string => $row->entry->display_name)->all();
}

function tieAdminPage(LtsUser $actor, CompetitionCategory $category): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::actingAs($actor, 'lts')->test(CompetitionStandingsPage::class)
        ->fillForm(['competition_id' => $category->competition_id, 'competition_category_id' => $category->getKey()]);
}

test('tied rows offer to decide the order', function (): void {
    [$category, , $rows] = tieAdminTable();

    tieAdminPage(tieAdminOperator(['statistics.view', 'competitions.manage']), $category)
        ->assertActionVisible(TestAction::make('decideTie')->table($rows['A']))
        ->assertActionHidden(TestAction::make('decideTie')->table($rows['C']))
        ->assertSee('Masih seri');
});

test('deciding the order from the standings page saves the draw', function (): void {
    [$category, $entries, $rows] = tieAdminTable();

    tieAdminPage(tieAdminOperator(['statistics.view', 'competitions.manage']), $category)
        ->callAction(TestAction::make('decideTie')->table($rows['A']), data: [
            'position_1' => $entries['B']->getKey(),
            'position_2' => $entries['A']->getKey(),
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Urutan disimpan')
        ->assertSee('Diundi');

    $after = tieAdminRows($category);

    expect($after['B']->rank)->toBe(1)
        ->and($after['A']->rank)->toBe(2)
        ->and($after['A']->decided_by_draw)->toBeTrue();
});

test('a duplicate pick is rejected and the standings stay the same', function (): void {
    [$category, $entries, $rows] = tieAdminTable();

    tieAdminPage(tieAdminOperator(['statistics.view', 'competitions.manage']), $category)
        ->callAction(TestAction::make('decideTie')->table($rows['A']), data: [
            'position_1' => $entries['A']->getKey(),
            'position_2' => $entries['A']->getKey(),
        ])
        ->assertNotNotified('Urutan disimpan');

    expect(tieAdminRows($category)['A']->is_tied)->toBeTrue();
});

test('a decided order can be cancelled from the standings page', function (): void {
    [$category, $entries, $rows] = tieAdminTable();
    $page = tieAdminPage(tieAdminOperator(['statistics.view', 'competitions.manage']), $category)
        ->callAction(TestAction::make('decideTie')->table($rows['A']), data: [
            'position_1' => $entries['B']->getKey(),
            'position_2' => $entries['A']->getKey(),
        ]);
    $decided = tieAdminRows($category);

    $page->assertActionVisible(TestAction::make('clearTieDecision')->table($decided['A']))
        ->callAction(TestAction::make('clearTieDecision')->table($decided['A']))
        ->assertNotified('Urutan undian dibatalkan');

    expect(tieAdminRows($category)['A']->is_tied)->toBeTrue();
});

test('viewers without manage permission cannot decide', function (): void {
    [$category, , $rows] = tieAdminTable();

    tieAdminPage(tieAdminOperator(['statistics.view']), $category)
        ->assertActionHidden(TestAction::make('decideTie')->table($rows['A']));
});

test('the order cannot be decided once the league has a champion', function (): void {
    [$category, , $rows] = tieAdminTable();
    CompetitionCategory::query()->whereKey($category->getKey())->update(['finished_at' => now()]);

    tieAdminPage(tieAdminOperator(['statistics.view', 'competitions.manage']), $category)
        ->assertActionHidden(TestAction::make('decideTie')->table($rows['A']));
});
