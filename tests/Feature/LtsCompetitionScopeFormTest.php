<?php

use App\Enums\CompetitionType;
use App\Filament\Lts\Resources\Competitions\Pages\CreateCompetition;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Models\Competition;
use App\Models\LtsRegion;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\LtsZone;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Livewire\Livewire;

test('LTS admins create and edit a competition by selecting only its zone', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $firstRegion = LtsRegion::query()->create(['name' => 'Bandung Raya', 'is_active' => true]);
    $secondRegion = LtsRegion::query()->create(['name' => 'Jakarta Raya', 'is_active' => true]);
    $firstZone = LtsZone::query()->create([
        'lts_region_id' => $firstRegion->getKey(),
        'name' => 'Zona Bandung',
        'is_active' => true,
    ]);
    $secondZone = LtsZone::query()->create([
        'lts_region_id' => $secondRegion->getKey(),
        'name' => 'Zona Jakarta',
        'is_active' => true,
    ]);

    Livewire::actingAs($user, 'lts')
        ->test(CreateCompetition::class)
        ->assertFormFieldExists('lts_zone_id')
        ->assertFormFieldDoesNotExist('lts_region_id')
        ->fillForm([
            'name' => 'Liga Zona Bandung',
            'season_label' => '2026',
            'type' => CompetitionType::League->value,
            'lts_zone_id' => $firstZone->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $competition = Competition::query()->where('name', 'Liga Zona Bandung')->firstOrFail();

    expect($competition->lts_zone_id)->toBe($firstZone->getKey())
        ->and($competition->lts_region_id)->toBe($firstRegion->getKey());

    Livewire::actingAs($user, 'lts')
        ->test(EditCompetition::class, ['record' => $competition->getKey()])
        ->fillForm(['lts_zone_id' => $secondZone->getKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    $competition->refresh();

    expect($competition->lts_zone_id)->toBe($secondZone->getKey())
        ->and($competition->lts_region_id)->toBe($secondRegion->getKey());
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
