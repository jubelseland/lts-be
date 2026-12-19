<?php

use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionGroup;
use App\Models\CompetitionMatch;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\CompetitionCategoryFinishService;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function manualChampionActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function manualChampionEntry(CompetitionCategory $category, string $name, ?CompetitionGroup $group = null): CompetitionEntry
{
    $entry = CompetitionEntry::factory()->for($category, 'category')->create(['display_name' => $name]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'approved']);

    if ($group !== null) {
        DB::table('competition_group_entries')->insert([
            'id' => (string) Str::uuid(), 'competition_group_id' => $group->getKey(), 'competition_entry_id' => $entry->getKey(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $entry->refresh();
}

function manualChampionPlay(CompetitionCategory $category, CompetitionEntry $home, CompetitionEntry $away, ?CompetitionGroup $group, bool $confirmed): CompetitionMatch
{
    $match = CompetitionMatch::factory()->forCategory($category)->withDirectEntries($home, $away)
        ->when($group !== null, fn ($factory) => $factory->inGroup($group))
        ->create();

    if ($confirmed) {
        DB::table('matches')->where('id', $match->getKey())->update(['status' => CompetitionMatchStatus::Completed->value]);
        DB::table('match_results')->insert([
            'id' => (string) Str::uuid(), 'competition_match_id' => $match->getKey(), 'status' => 'confirmed',
            'home_score' => 1, 'away_score' => 0, 'decision_method' => 'regular_time', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $match->refresh();
}

/** @return array{CompetitionCategory, array<string, CompetitionEntry>} */
function manualChampionGroupedLeague(bool $allPlayed = true): array
{
    $category = CompetitionCategory::factory()
        ->for(Competition::factory()->state(['type' => CompetitionType::League]), 'competition')
        ->create();
    $groupOne = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group 1']);
    $groupTwo = CompetitionGroup::factory()->for($category, 'category')->create(['name' => 'Group 2']);
    $entries = [
        'A' => manualChampionEntry($category, 'A', $groupOne),
        'B' => manualChampionEntry($category, 'B', $groupOne),
        'C' => manualChampionEntry($category, 'C', $groupTwo),
        'D' => manualChampionEntry($category, 'D', $groupTwo),
    ];
    manualChampionPlay($category, $entries['A'], $entries['B'], $groupOne, true);
    manualChampionPlay($category, $entries['C'], $entries['D'], $groupTwo, $allPlayed);
    Competition::query()->whereKey($category->competition_id)->update(['status' => CompetitionStatus::Active->value]);

    return [$category->refresh(), $entries];
}

test('a grouped league is closed by picking the podium', function (): void {
    [$category, $entries] = manualChampionGroupedLeague();

    $finished = app(CompetitionCategoryFinishService::class)->finishLeagueManually(
        $category,
        manualChampionActor(),
        $entries['C']->getKey(),
        $entries['A']->getKey(),
        $entries['D']->getKey(),
    );

    expect($finished->champion_entry_id)->toBe($entries['C']->getKey())
        ->and($finished->runner_up_entry_id)->toBe($entries['A']->getKey())
        ->and($finished->third_place_entry_id)->toBe($entries['D']->getKey())
        ->and($finished->finished_at)->not->toBeNull();
});

test('the third place is optional for a manual podium', function (): void {
    [$category, $entries] = manualChampionGroupedLeague();

    $finished = app(CompetitionCategoryFinishService::class)->finishLeagueManually(
        $category,
        manualChampionActor(),
        $entries['C']->getKey(),
        $entries['A']->getKey(),
        null,
    );

    expect($finished->third_place_entry_id)->toBeNull()
        ->and($finished->isFinished())->toBeTrue();
});

test('the manual podium needs different teams from this age group', function (): void {
    [$category, $entries] = manualChampionGroupedLeague();
    [$otherCategory, $otherEntries] = manualChampionGroupedLeague();
    $service = app(CompetitionCategoryFinishService::class);
    $actor = manualChampionActor();

    expect(fn () => $service->finishLeagueManually($category, $actor, $entries['A']->getKey(), $entries['A']->getKey(), null))
        ->toThrow(ValidationException::class, 'Pilih tim berbeda dari kelompok usia ini untuk setiap peringkat.')
        ->and(fn () => $service->finishLeagueManually($category, $actor, $entries['A']->getKey(), $otherEntries['A']->getKey(), null))
        ->toThrow(ValidationException::class, 'Pilih tim berbeda dari kelompok usia ini untuk setiap peringkat.')
        ->and($category->refresh()->isFinished())->toBeFalse();
});

test('a grouped league with pending results cannot be closed manually', function (): void {
    [$category, $entries] = manualChampionGroupedLeague(allPlayed: false);
    $service = app(CompetitionCategoryFinishService::class);

    expect($service->manualFinishBlocker($category))->toBe('Masih ada 1 pertandingan yang belum punya hasil resmi.')
        ->and(fn () => $service->finishLeagueManually($category, manualChampionActor(), $entries['A']->getKey(), $entries['B']->getKey(), null))
        ->toThrow(ValidationException::class, 'Masih ada 1 pertandingan yang belum punya hasil resmi.');
});

test('a league without groups is not closed manually', function (): void {
    $category = CompetitionCategory::factory()
        ->for(Competition::factory()->state(['type' => CompetitionType::League]), 'competition')
        ->create();

    expect(app(CompetitionCategoryFinishService::class)->manualFinishBlocker($category))
        ->toBe('Liga tanpa grup ditutup otomatis dari klasemen.');
});

test('a grouped league points to manual champions when closing automatically', function (): void {
    [$category] = manualChampionGroupedLeague();

    expect(app(CompetitionCategoryFinishService::class)->leagueFinishBlocker($category))
        ->toBe('Liga dengan grup ditutup dengan memilih juara secara manual.');
});

test('the league page offers manual champions for a grouped league only', function (): void {
    [$category, $entries] = manualChampionGroupedLeague();
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $page = Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs(manualChampionActor(), 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionVisible('finishLeagueManually')
        ->assertActionHidden('finishLeague')
        ->assertActionEnabled('finishLeagueManually')
        ->callAction('finishLeagueManually', data: [
            'champion_entry_id' => $entries['C']->getKey(),
            'runner_up_entry_id' => $entries['A']->getKey(),
            'third_place_entry_id' => $entries['B']->getKey(),
        ])
        ->assertNotified('Juara ditetapkan');

    expect($category->refresh()->champion_entry_id)->toBe($entries['C']->getKey());

    $page->assertActionHidden('finishLeagueManually')
        ->assertActionVisible('reopenLeague');
});

test('the manual champion action explains why it is disabled', function (): void {
    [$category] = manualChampionGroupedLeague(allPlayed: false);
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs(manualChampionActor(), 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionDisabled('finishLeagueManually')
        ->assertSee('Masih ada 1 pertandingan yang belum punya hasil resmi.');
});
