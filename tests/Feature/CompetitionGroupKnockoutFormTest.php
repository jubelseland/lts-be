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

function gkFormManager(Competition $competition): Testable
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

function gkFormHtml(Testable $manager): string
{
    return implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html();
}

/** @return array{0: Competition, 1: CompetitionAgeGroup} */
function gkFormCup(): array
{
    test()->seed(CompetitionTemplateSeeder::class);
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);

    return [$cup, $ageGroup];
}

/** @return array<string, mixed> */
function gkFormGroupData(CompetitionAgeGroup $ageGroup, array $overrides = []): array
{
    return [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::SingleMatch->value,
        'cup_flow' => 'group_knockout',
        'group_match_format' => CompetitionTemplateFormat::LeagueHomeAway->value,
        'team_limit_preset' => '12',
        'knockout_qualifier_count' => 8,
        ...$overrides,
    ];
}

test('creating a cup with a group stage stores the qualifiers and the group template', function (): void {
    [$cup, $ageGroup] = gkFormCup();

    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup))
        ->assertHasNoTableActionErrors();

    $category = CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail();

    expect($category->uses_group_stage)->toBeTrue()
        ->and($category->knockout_qualifier_count)->toBe(8)
        ->and($category->phaseTemplate->format)->toBe(CompetitionTemplateFormat::LeagueHomeAway)
        ->and($category->competitionTemplate->format)->toBe(CompetitionTemplateFormat::SingleMatch)
        ->and($category->team_limit)->toBe(12)
        ->and($category->format())->toBe(CompetitionCategoryFormat::GroupKnockout);
});

test('choosing knockout only leaves the group settings empty', function (): void {
    [$cup, $ageGroup] = gkFormCup();

    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup, [
        'cup_flow' => 'knockout',
        'team_limit_preset' => '8',
        'knockout_qualifier_count' => 8,
    ]))->assertHasNoTableActionErrors();

    $category = CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail();

    expect($category->uses_group_stage)->toBeFalse()
        ->and($category->knockout_qualifier_count)->toBeNull()
        ->and($category->phase_template_id)->toBeNull()
        ->and($category->team_limit)->toBe(8)
        ->and($category->format())->toBe(CompetitionCategoryFormat::Knockout);
});

test('a cup with a group stage needs a qualifier count', function (): void {
    [$cup, $ageGroup] = gkFormCup();

    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup, ['knockout_qualifier_count' => null]))
        ->assertHasTableActionErrors(['knockout_qualifier_count' => 'required']);
});

test('the team limit can be entered manually for a group stage', function (): void {
    [$cup, $ageGroup] = gkFormCup();

    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup, [
        'team_limit_preset' => 'custom',
        'team_limit' => 14,
    ]))->assertHasNoTableActionErrors();

    expect(CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail()->team_limit)->toBe(14);

    [$otherCup, $otherAgeGroup] = [Competition::factory()->create(['type' => CompetitionType::Tournament]), $ageGroup];

    gkFormManager($otherCup)->callTableAction('create', data: gkFormGroupData($otherAgeGroup, [
        'team_limit_preset' => 'custom',
        'team_limit' => 3,
        'knockout_qualifier_count' => 2,
    ]))->assertHasTableActionErrors(['team_limit']);
});

test('editing a cup with a group stage shows its choices', function (): void {
    [$cup, $ageGroup] = gkFormCup();
    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup, [
        'group_match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
    ]));
    $category = CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail();

    gkFormManager($cup)->mountTableAction('edit', $category)
        ->assertTableActionDataSet([
            'cup_flow' => 'group_knockout',
            'group_match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
            'knockout_qualifier_count' => 8,
            'team_limit_preset' => '12',
        ]);
});

test('the cup form explains the group choice without technical words', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    $html = gkFormHtml(gkFormManager($cup)->mountTableAction('create'));

    expect($html)->toContain('Fase grup lalu knockout')
        ->toContain('Bagaimana turnamen berjalan?')
        ->not->toContain('Template');
});

test('the group question appears only after choosing the group flow', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    $manager = gkFormManager($cup)->mountTableAction('create');

    expect(gkFormHtml($manager))->not->toContain('Berapa kali tim bertemu di grup?');

    $manager->fillForm(['cup_flow' => 'group_knockout']);

    expect(gkFormHtml($manager))->toContain('Berapa kali tim bertemu di grup?')
        ->toContain('Jumlah tim lolos ke knockout');
});

test('the league form still shows the league flow and not the cup flow', function (): void {
    $league = Competition::factory()->create(['type' => CompetitionType::League]);

    $html = gkFormHtml(gkFormManager($league)->mountTableAction('create'));

    expect($html)->toContain('Bagaimana juara ditentukan?')
        ->not->toContain('Bagaimana turnamen berjalan?');
});

test('the cup flow is locked once the competition is active', function (): void {
    [$cup, $ageGroup] = gkFormCup();
    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup));
    $category = CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail();
    Competition::query()->whereKey($cup->getKey())->update(['status' => CompetitionStatus::Active->value]);

    gkFormManager($cup->refresh())->mountTableAction('edit', $category)
        ->assertFormFieldDisabled('cup_flow', 'mountedActionSchema0');
});

test('a cup with a group stage has no bracket action until the bracket exists', function (): void {
    [$cup, $ageGroup] = gkFormCup();
    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup));
    $category = CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail();

    gkFormManager($cup)->assertTableActionHidden('viewBracket', $category);
});

test('a plain cup keeps its bracket action', function (): void {
    [$cup, $ageGroup] = gkFormCup();
    gkFormManager($cup)->callTableAction('create', data: gkFormGroupData($ageGroup, [
        'cup_flow' => 'knockout',
        'team_limit_preset' => '8',
    ]));
    $category = CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail();

    gkFormManager($cup)->assertTableActionVisible('viewBracket', $category);
});
