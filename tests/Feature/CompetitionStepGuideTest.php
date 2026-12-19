<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionCategoryFinishService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use App\Support\CompetitionCategoryStepGuide;
use Filament\Facades\Filament;
use Livewire\Livewire;

function guideActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return $actor;
}

function guideCategory(CompetitionType $type, CompetitionStatus $status): CompetitionCategory
{
    $competition = Competition::factory()->create(['type' => $type]);
    $template = CompetitionTemplate::factory()->create([
        'format' => $type === CompetitionType::League ? CompetitionTemplateFormat::LeagueSingleRound : CompetitionTemplateFormat::SingleMatch,
        'is_active' => true,
    ]);
    $category = CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 8,
    ]);
    Competition::query()->whereKey($competition->getKey())->update(['status' => $status->value]);

    return $category->refresh();
}

function guideEntry(CompetitionCategory $category, string $name): CompetitionEntry
{
    $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
    $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
    $entry = CompetitionEntry::factory()->create([
        'competition_category_id' => $category->getKey(),
        'tenant_id' => $tenant->getKey(),
        'tournament_team_id' => $team->getKey(),
        'display_name' => $name,
    ]);
    CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);

    return $entry->refresh();
}

/** @return array{CompetitionCategory, LtsUser, CompetitionMatch} */
function guideLeagueWithMatch(bool $played): array
{
    $actor = guideActor();
    $category = guideCategory(CompetitionType::League, CompetitionStatus::Active);
    $home = guideEntry($category, 'Garuda');
    $away = guideEntry($category, 'Elang');
    $match = CompetitionMatch::factory()->create([
        'competition_category_id' => $category->getKey(),
        'home_entry_id' => $home->getKey(),
        'away_entry_id' => $away->getKey(),
        'match_number' => 1,
    ]);

    if ($played) {
        CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
        $results = app(MatchResultService::class);
        $draft = $results->saveDraft($match->refresh(), [
            'home_score' => 2,
            'away_score' => 0,
            'decision_method' => 'regular_time',
            'discrepancy_reason' => 'Sesuai berita acara.',
        ], $actor);
        $results->confirm($draft, $actor);
    }

    return [$category->refresh(), $actor, $match->refresh()];
}

test('knockout guide moves from approving teams to creating the bracket', function (): void {
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');

    $guide = app(CompetitionCategoryStepGuide::class);
    $steps = $guide->steps($category);

    expect(array_column($steps, 'key'))->toBe(['approve_teams', 'create_bracket', 'lock_and_start', 'play_matches', 'champion'])
        ->and($steps[0]->state)->toBe('done')
        ->and($steps[1]->state)->toBe('current')
        ->and($steps[2]->state)->toBe('upcoming')
        ->and($guide->current($category)->key)->toBe('create_bracket')
        ->and($guide->current($category)->url)->toBe(CompetitionBracket::getUrl(['category' => $category->getKey()], panel: 'lts'));
});

test('knockout guide stays on approving teams while a registration awaits review', function (): void {
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');
    $pending = guideEntry($category, 'Rajawali');
    CompetitionEntry::query()->whereKey($pending->getKey())->update(['status' => CompetitionEntryStatus::Submitted->value]);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('approve_teams');
});

test('league guide points to finishing the league once all results are confirmed', function (): void {
    [$category] = guideLeagueWithMatch(played: true);

    $current = app(CompetitionCategoryStepGuide::class)->current($category);

    expect($current->key)->toBe('finish')
        ->and($current->actionLabel)->toBe('Tutup liga')
        ->and($current->url)->toBe(CompetitionLeague::getUrl(['category' => $category->getKey()], panel: 'lts'));
});

test('league guide waits on results while a match has none', function (): void {
    [$category] = guideLeagueWithMatch(played: false);

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('play_matches');
});

test('the guide is complete after the champion is recorded', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);
    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    $guide = app(CompetitionCategoryStepGuide::class);

    expect($guide->current($category->refresh()))->toBeNull()
        ->and(collect($guide->steps($category))->every(fn ($step): bool => $step->state === 'done'))->toBeTrue();
});

test('the league page disables finishing with the blocking reason', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: false);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionDisabled('finishLeague')
        ->assertSee('Masih ada 1 pertandingan yang belum punya hasil resmi.');
});

test('finishing from the league page records the champion', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionEnabled('finishLeague')
        ->callAction('finishLeague')
        ->assertNotified();

    expect($category->refresh()->isFinished())->toBeTrue()
        ->and($category->champion->display_name)->toBe('Garuda');
});

test('a finished league can be reopened from the league page', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);
    app(CompetitionCategoryFinishService::class)->finishLeague($category, $actor);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertActionVisible('reopenLeague')
        ->callAction('reopenLeague')
        ->assertNotified();

    expect($category->refresh()->isFinished())->toBeFalse();
});

test('the league page shows the step guide for the selected category', function (): void {
    [$category, $actor] = guideLeagueWithMatch(played: true);

    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionLeague::class)
        ->assertSee('Panduan langkah')
        ->assertSee('Tutup liga &amp; tetapkan juara', false);
});

test('admin navigation uses the new page names', function (): void {
    expect(CompetitionLeague::getNavigationLabel())->toBe('Grup & Jadwal')
        ->and(CompetitionBracket::getNavigationLabel())->toBe('Bagan Knockout');
});

test('the age group table shows the next step', function (): void {
    $actor = guideActor();
    $category = guideCategory(CompetitionType::Tournament, CompetitionStatus::Registration);
    guideEntry($category, 'Garuda');
    guideEntry($category, 'Elang');

    Livewire::actingAs($actor, 'lts')
        ->test(CategoriesRelationManager::class, [
            'ownerRecord' => $category->competition,
            'pageClass' => EditCompetition::class,
        ])
        ->assertSee('Langkah berikutnya')
        ->assertSee('Buat bagan (undian)')
        ->assertTableActionHasUrl('nextStep', CompetitionBracket::getUrl(['category' => $category->getKey()], panel: 'lts'), $category);
});
