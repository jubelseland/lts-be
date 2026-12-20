<?php

use App\Enums\CompetitionCategoryFormat;
use App\Enums\CompetitionTemplateFormat;
use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Models\Competition;
use App\Models\CompetitionAgeGroup;
use App\Models\CompetitionCategory;
use App\Models\CompetitionTemplate;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use Database\Seeders\CompetitionTemplateSeeder;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

test('category format follows the competition type', function (CompetitionType $type, ?CompetitionCategoryFormat $expected): void {
    $category = CompetitionCategory::factory()->for(Competition::factory()->create(['type' => $type]))->create();

    expect($category->refresh()->format())->toBe($expected);
})->with([
    'cup' => [CompetitionType::Tournament, CompetitionCategoryFormat::Knockout],
    'league' => [CompetitionType::League, CompetitionCategoryFormat::League],
    'friendly' => [CompetitionType::Friendly, null],
    'festival' => [CompetitionType::Festival, null],
]);

test('only league shows standings and only knockout shows a bracket', function (): void {
    expect(CompetitionCategoryFormat::League->showsStandings())->toBeTrue()
        ->and(CompetitionCategoryFormat::League->showsBracket())->toBeFalse()
        ->and(CompetitionCategoryFormat::Knockout->showsStandings())->toBeFalse()
        ->and(CompetitionCategoryFormat::Knockout->showsBracket())->toBeTrue();
});

function formatTestManager(Competition $competition): Testable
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

function formatTestModalHtml(Testable $manager): string
{
    return implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html();
}

test('creating a cup age group stores the template matching the chosen knockout format', function (): void {
    $this->seed(CompetitionTemplateSeeder::class);
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);

    formatTestManager($cup)->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::HomeAway->value,
        'team_limit_preset' => '8',
    ])->assertHasNoTableActionErrors();

    $category = CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail();

    expect($category->competitionTemplate->key)->toBe(CompetitionTemplate::CUP_HOME_AWAY);
});

test('creating a league age group stores the template for how often teams meet', function (): void {
    $this->seed(CompetitionTemplateSeeder::class);
    $league = Competition::factory()->create(['type' => CompetitionType::League]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);

    formatTestManager($league)->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::LeagueHomeAway->value,
    ])->assertHasNoTableActionErrors();

    $category = CompetitionCategory::query()->where('competition_id', $league->getKey())->firstOrFail();

    expect($category->competitionTemplate->key)->toBe(CompetitionTemplate::LEAGUE_HOME_AWAY);
});

test('editing a category whose template is not seeded shows the choice from its format', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $template = CompetitionTemplate::factory()->create([
        'key' => 'custom-knockout',
        'format' => CompetitionTemplateFormat::SingleMatch,
        'is_active' => true,
    ]);
    $category = CompetitionCategory::factory()->for($cup)->create([
        'competition_template_id' => $template->getKey(),
        'team_limit' => 8,
    ]);

    formatTestManager($cup)->mountTableAction('edit', $category)
        ->assertTableActionDataSet(['match_format' => CompetitionTemplateFormat::SingleMatch->value]);
});

test('the age group form speaks about matches instead of templates', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    $html = formatTestModalHtml(formatTestManager($cup)->mountTableAction('create'));

    expect($html)->toContain('Pertandingan knockout')
        ->toContain('1 laga — kalah langsung gugur')
        ->not->toContain('Template CUP');
});

test('the standings rules are hidden for cup and offered as advanced settings for league', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $league = Competition::factory()->create(['type' => CompetitionType::League]);

    $cupHtml = formatTestModalHtml(formatTestManager($cup)->mountTableAction('create'));
    $leagueHtml = formatTestModalHtml(formatTestManager($league)->mountTableAction('create'));

    expect($cupHtml)->not->toContain('Poin menang')
        ->and($leagueHtml)->toContain('Pengaturan lanjutan: poin &amp; pemecah seri')
        ->toContain('Berapa kali tim saling bertemu?');
});

test('a new category is not finished and has no champion', function (): void {
    $category = CompetitionCategory::factory()->for(Competition::factory()->create(['type' => CompetitionType::League]))->create();

    expect($category->refresh()->isFinished())->toBeFalse()
        ->and($category->champion)->toBeNull()
        ->and($category->runnerUp)->toBeNull()
        ->and($category->thirdPlace)->toBeNull();
});
