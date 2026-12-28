<?php

use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Models\Competition;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function categoryFormOrderManager(CompetitionType $type): Testable
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::actingAs($user, 'lts')->test(CategoriesRelationManager::class, [
        'ownerRecord' => Competition::factory()->create(['type' => $type]),
        'pageClass' => EditCompetition::class,
    ])->mountTableAction('create');
}

/**
 * @param  list<string>  $labels
 */
function expectCategoryFormOrder(Testable $manager, array $labels): void
{
    $html = implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html();
    $offset = 0;

    foreach ($labels as $label) {
        $position = strpos($html, $label, $offset);

        expect($position)->not->toBeFalse("\"{$label}\" is missing or comes too early in the form.");

        $offset = $position + strlen($label);
    }
}

test('the cup form asks how the tournament runs first, then the knockout settings, then the team limit', function (): void {
    expectCategoryFormOrder(categoryFormOrderManager(CompetitionType::Tournament), [
        'Biaya pendaftaran',
        'Format pertandingan',
        'Bagaimana turnamen berjalan?',
        'Pertandingan knockout',
        'Perebutan juara 3',
        'Maksimal tim terdaftar',
        'Catatan',
    ]);
});

test('the cup form with a group stage puts the group settings before the knockout settings', function (): void {
    $manager = categoryFormOrderManager(CompetitionType::Tournament)->fillForm(['cup_flow' => 'group_knockout']);

    expectCategoryFormOrder($manager, [
        'Format pertandingan',
        'Bagaimana turnamen berjalan?',
        'Berapa kali tim bertemu di grup?',
        'Jumlah tim lolos ke knockout',
        'Pertandingan knockout',
        'Perebutan juara 3',
        'Maksimal tim terdaftar',
    ]);
});

test('the league form asks how the champion is decided first, then the rounds, then the playoff', function (): void {
    $manager = categoryFormOrderManager(CompetitionType::League)->fillForm(['league_flow' => 'playoff']);

    expectCategoryFormOrder($manager, [
        'Biaya pendaftaran',
        'Format pertandingan',
        'Bagaimana juara ditentukan?',
        'Berapa kali tim saling bertemu?',
        'Jumlah tim lolos ke playoff',
        'Pertandingan playoff',
        'Perebutan juara 3',
        'Maksimal tim terdaftar',
        'Catatan',
    ]);
});
