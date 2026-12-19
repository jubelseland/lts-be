<?php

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

function advManager(Competition $competition): Testable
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

function advHtml(Testable $manager): string
{
    return implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html();
}

test('the points and tie-break settings stay hidden for a straight knockout cup', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    $manager = advManager($cup)->mountTableAction('create');

    expect(advHtml($manager))->not->toContain('Poin menang');

    $manager->fillForm(['cup_flow' => 'knockout']);

    expect(advHtml($manager))->not->toContain('Poin menang');
});

test('the points and tie-break settings appear for a cup with a group stage', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);

    $manager = advManager($cup)->mountTableAction('create');
    $manager->fillForm(['cup_flow' => 'group_knockout']);

    expect(advHtml($manager))->toContain('Poin menang')->toContain('Urutan pemecah seri');
});

test('the points and tie-break settings stay available for a league', function (): void {
    $league = Competition::factory()->create(['type' => CompetitionType::League]);

    expect(advHtml(advManager($league)->mountTableAction('create')))->toContain('Poin menang');
});

test('a cup with a group stage keeps the points chosen by the organiser', function (): void {
    $this->seed(CompetitionTemplateSeeder::class);
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $ageGroup = CompetitionAgeGroup::factory()->create(['age' => 12, 'name' => 'U12', 'is_active' => true]);

    advManager($cup)->callTableAction('create', data: [
        'competition_age_group_ids' => [$ageGroup->getKey()],
        'match_format' => CompetitionTemplateFormat::SingleMatch->value,
        'cup_flow' => 'group_knockout',
        'group_match_format' => CompetitionTemplateFormat::LeagueSingleRound->value,
        'team_limit_preset' => '12',
        'knockout_qualifier_count' => 8,
        'points_for_win' => 2,
        'points_for_draw' => 1,
        'points_for_loss' => 0,
    ])->assertHasNoTableActionErrors();

    expect(CompetitionCategory::query()->where('competition_id', $cup->getKey())->firstOrFail()->points_for_win)->toBe(2);
});
