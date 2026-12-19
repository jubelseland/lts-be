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

function helpManager(Competition $competition): Testable
{
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    return Livewire::actingAs($user, 'lts')->test(CategoriesRelationManager::class, [
        'ownerRecord' => $competition,
        'pageClass' => EditCompetition::class,
    ])->mountTableAction('create');
}

function helpHtml(Testable $manager): string
{
    return html_entity_decode(implode("\n", $manager->effects['partials'] ?? []) . "\n" . $manager->html());
}

test('the group stage form explains one round and home-away in plain words', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $manager = helpManager($cup)->fillForm(['cup_flow' => 'group_knockout']);

    expect(helpHtml($manager))
        ->toContain('1× = tiap tim bertemu satu kali dengan tiap tim lain di grupnya.')
        ->toContain('2× = bertemu dua kali (kandang dan tandang), jadwalnya dua kali lebih banyak.');
});

test('the qualifier count explains what seeding means for a cup with a group stage', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $manager = helpManager($cup)->fillForm(['cup_flow' => 'group_knockout']);

    expect(helpHtml($manager))
        ->toContain('Tim dengan peringkat teratas jadi unggulan: dipasangkan dengan lawan paling lemah')
        ->toContain('lolos langsung ke babak berikutnya');
});

test('the qualifier count explains what seeding means for a league with playoff', function (): void {
    $league = Competition::factory()->create(['type' => CompetitionType::League]);
    $manager = helpManager($league)->fillForm(['league_flow' => 'playoff']);

    expect(helpHtml($manager))
        ->toContain('Contoh: 4 tim = peringkat 1–4 bertanding di semifinal.')
        ->toContain('Tim dengan peringkat teratas jadi unggulan: dipasangkan dengan lawan paling lemah');
});

test('a straight knockout cup does not show the group explanations', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $html = helpHtml(helpManager($cup));

    expect($html)->not->toContain('tiap tim bertemu satu kali')
        ->and($html)->toContain('Pilih 2 leg bila tiap pertandingan sebelum final dimainkan kandang dan tandang.');
});

test('none of the explanations use internal words', function (): void {
    $cup = Competition::factory()->create(['type' => CompetitionType::Tournament]);
    $html = helpHtml(helpManager($cup)->fillForm(['cup_flow' => 'group_knockout']));

    expect(strip_tags($html))->not->toMatch('/\b(template|seed|entry|tie-break|override)\b/i');
});
