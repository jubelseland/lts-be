<?php

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionRoundKind;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionBracketTie;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionMatch;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Tenant;
use App\Models\TournamentTeam;
use App\Services\CompetitionBracketService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\MatchResultService;
use App\Support\CompetitionCategoryStepGuide;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function thirdAdminActor(): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $actor = LtsUser::factory()->create();
    $actor->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));

    return $actor;
}

function thirdAdminCategory(Competition $competition): CompetitionCategory
{
    $template = CompetitionTemplate::factory()->create(['format' => CompetitionTemplateFormat::SingleMatch, 'is_active' => true]);

    return CompetitionCategory::factory()->for($competition)->create([
        'competition_age_group_id' => CompetitionAgeGroup::query()->firstOrCreate(['age' => 12], ['name' => 'U12', 'is_active' => true])->getKey(),
        'competition_template_id' => $template->getKey(),
        'team_limit' => 4,
    ]);
}

/** @return array{CompetitionCategory, App\Models\CompetitionBracket, LtsUser} */
function thirdAdminBracket(): array
{
    $competition = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $category = thirdAdminCategory($competition);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Registration->value]);

    foreach (['Alpha', 'Bravo', 'Charlie', 'Delta'] as $name) {
        $tenant = Tenant::factory()->create(['name' => $name, 'status' => 'active']);
        $team = TournamentTeam::factory()->create(['tenant_id' => $tenant->getKey(), 'name' => $name . ' U12']);
        $entry = CompetitionEntry::factory()->create([
            'competition_category_id' => $category->getKey(),
            'tenant_id' => $tenant->getKey(),
            'tournament_team_id' => $team->getKey(),
            'display_name' => $name,
        ]);
        CompetitionEntry::query()->whereKey($entry->getKey())->update(['status' => CompetitionEntryStatus::Approved->value]);
    }

    $actor = thirdAdminActor();
    $service = app(CompetitionBracketService::class);
    $bracket = $service->generate($category->refresh(), $actor);
    $service->lock($bracket, $actor);
    Competition::query()->whereKey($competition->getKey())->update(['status' => CompetitionStatus::Active->value]);

    return [$category->refresh(), $bracket->refresh(), $actor];
}

function thirdAdminManager(Competition $competition): Testable
{
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::actingAs(thirdAdminActor(), 'lts')->test(CategoriesRelationManager::class, [
        'ownerRecord' => $competition,
        'pageClass' => EditCompetition::class,
    ]);
}

function thirdAdminWinHome(CompetitionBracketTie $tie, LtsUser $actor): void
{
    $match = $tie->refresh()->matches()->firstOrFail();
    CompetitionMatch::query()->whereKey($match->getKey())->update(['status' => CompetitionMatchStatus::AwaitingResult->value]);
    $results = app(MatchResultService::class);
    $draft = $results->saveDraft($match->refresh(), [
        'home_score' => 1,
        'away_score' => 0,
        'decision_method' => 'regular_time',
        'discrepancy_reason' => 'Sesuai berita acara.',
    ], $actor);
    $results->confirm($draft, $actor);
}

test('the cup age group form offers the third place option on by default', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $league = Competition::factory()->create(['type' => CompetitionType::League]);

    $cupManager = thirdAdminManager($cup)->mountTableAction('create')
        ->assertTableActionDataSet(['has_third_place_match' => true]);
    $leagueManager = thirdAdminManager($league)->mountTableAction('create');
    $modalHtml = fn (Testable $manager): string => implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html();

    expect($modalHtml($cupManager))->toContain('Perebutan juara 3')
        ->toContain('Final dan perebutan juara 3 selalu 1 laga.')
        ->and($modalHtml($leagueManager))->not->toContain('Perebutan juara 3');
});

test('the third place option is locked once a bracket exists', function (): void {
    [$category] = thirdAdminBracket();

    thirdAdminManager($category->competition)->mountTableAction('edit', $category)
        ->assertFormFieldDisabled('has_third_place_match', 'mountedActionSchema0');
});

test('the bracket page shows the third place match separately', function (): void {
    [$category, $bracket, $actor] = thirdAdminBracket();
    $semis = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('sort_order', 1))->orderBy('tie_number')->get();
    foreach ($semis as $semi) {
        thirdAdminWinHome($semi, $actor);
    }
    $thirdPlace = CompetitionBracketTie::query()->where('competition_bracket_id', $bracket->getKey())
        ->whereHas('round', fn ($query) => $query->where('kind', CompetitionRoundKind::Placement->value))->firstOrFail();

    Filament::setCurrentPanel(Filament::getPanel('lts'));
    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionBracket::class)
        ->assertSeeInOrder(['Final', 'Perebutan Juara 3', $thirdPlace->homeEntry->display_name, $thirdPlace->awayEntry->display_name]);
});

test('empty slots read waiting for result', function (): void {
    [$category, , $actor] = thirdAdminBracket();

    Filament::setCurrentPanel(Filament::getPanel('lts'));
    Livewire::withQueryParams(['category' => $category->getKey()])
        ->actingAs($actor, 'lts')
        ->test(CompetitionBracket::class)
        ->assertSee('Menunggu hasil')
        ->assertDontSee('Menunggu pemenang')
        ->assertSee('sampai final dan perebutan juara 3.');
});

test('the cup guide moves on to playing matches once the bracket is locked and the competition runs', function (): void {
    [$category] = thirdAdminBracket();

    expect(app(CompetitionCategoryStepGuide::class)->current($category)->key)->toBe('play_matches');
});
