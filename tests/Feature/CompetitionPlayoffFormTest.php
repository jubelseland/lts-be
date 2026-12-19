<?php

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use Database\Seeders\CompetitionTemplateSeeder;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function playoffFormManager(Competition $competition): Testable
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::actingAs($user, 'lts')->test(CategoriesRelationManager::class, [
        'ownerRecord' => $competition,
        'pageClass' => EditCompetition::class,
    ]);
}

function playoffFormHtml(Testable $manager): string
{
    return implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html();
}

function playoffFormLeague(): array
{
    test()->seed(CompetitionTemplateSeeder::class);
    $league = Competition::factory()->create(['type' => CompetitionType::League]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);

    return [$league, $ageGroup];
}

test('creating a league plus playoff age group stores the qualifiers and the playoff template', function (): void {
    [$league, $ageGroup] = playoffFormLeague();

    playoffFormManager($league)->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
        'league_flow' => 'playoff',
        'knockout_qualifier_count' => 4,
        'playoff_match_format' => CompetitionTemplateFormat::HomeAway->value,
    ])->assertHasNoTableActionErrors();

    $category = CompetitionCategory::query()->where('competition_id', $league->getKey())->firstOrFail();

    expect($category->knockout_qualifier_count)->toBe(4)
        ->and($category->phaseTemplate->format)->toBe(CompetitionTemplateFormat::HomeAway)
        ->and($category->format())->toBe(CompetitionCategoryFormat::LeaguePlayoff);
});

test('choosing league only leaves the playoff settings empty', function (): void {
    [$league, $ageGroup] = playoffFormLeague();

    playoffFormManager($league)->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
        'league_flow' => 'league',
        'knockout_qualifier_count' => 4,
    ])->assertHasNoTableActionErrors();

    $category = CompetitionCategory::query()->where('competition_id', $league->getKey())->firstOrFail();

    expect($category->knockout_qualifier_count)->toBeNull()
        ->and($category->phase_template_id)->toBeNull()
        ->and($category->format())->toBe(CompetitionCategoryFormat::League);
});

test('a league plus playoff needs a qualifier count', function (): void {
    [$league, $ageGroup] = playoffFormLeague();

    playoffFormManager($league)->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
        'league_flow' => 'playoff',
        'knockout_qualifier_count' => null,
    ])->assertHasTableActionErrors(['knockout_qualifier_count' => 'required']);
});

test('editing a league plus playoff age group shows its choices', function (): void {
    [$league, $ageGroup] = playoffFormLeague();
    $manager = playoffFormManager($league);
    $manager->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
        'league_flow' => 'playoff',
        'knockout_qualifier_count' => 4,
        'playoff_match_format' => CompetitionTemplateFormat::SingleMatch->value,
    ]);
    $category = CompetitionCategory::query()->where('competition_id', $league->getKey())->firstOrFail();

    playoffFormManager($league)->mountTableAction('edit', $category)
        ->assertTableActionDataSet([
            'league_flow' => 'playoff',
            'knockout_qualifier_count' => 4,
            'playoff_match_format' => CompetitionTemplateFormat::SingleMatch->value,
        ]);
});

test('the league form explains the playoff choice without technical words', function (): void {
    $league = Competition::factory()->create(['type' => CompetitionType::League]);

    $html = playoffFormHtml(playoffFormManager($league)->mountTableAction('create'));

    expect($html)->toContain('Liga lalu playoff')
        ->toContain('Bagaimana juara ditentukan?')
        ->not->toContain('Template');
});

test('the cup form has no playoff choice', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    $html = playoffFormHtml(playoffFormManager($cup)->mountTableAction('create'));

    expect($html)->not->toContain('Liga lalu playoff');
});

test('the playoff choice is locked once the competition is active', function (): void {
    [$league, $ageGroup] = playoffFormLeague();
    $manager = playoffFormManager($league);
    $manager->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
        'league_flow' => 'league',
    ]);
    $category = CompetitionCategory::query()->where('competition_id', $league->getKey())->firstOrFail();
    Competition::query()->whereKey($league->getKey())->update(['status' => CompetitionStatus::Active->value]);

    playoffFormManager($league->refresh())->mountTableAction('edit', $category)
        ->assertFormFieldDisabled('league_flow', 'mountedActionSchema0');
});
