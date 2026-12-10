<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Filament\Lts\Forms\AdministrativeAddressFields;
use App\Filament\Lts\Resources\Regions\Pages\CreateLtsRegion;
use App\Filament\Lts\Resources\Zones\Pages\CreateLtsZone;
use App\Filament\Lts\Resources\Zones\Pages\EditLtsZone;
use App\Models\LtsRegion;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\LtsZoneService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

test('region and zone Filament forms create LTS-owned records with code-backed coverage', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();
    app(LtsAuthorizationSynchronizer::class)->sync();
    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'competition-admin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($user, 'lts')
        ->test(CreateLtsRegion::class)
        ->fillForm([
            'name' => 'Central Region',
            'description' => null,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $region = LtsRegion::query()->where('name', 'Central Region')->firstOrFail();

    Livewire::actingAs($user, 'lts')
        ->test(CreateLtsZone::class)
        ->fillForm([
            'lts_region_id' => $region->getKey(),
            'name' => 'Bandung Zone',
            'description' => null,
            'is_active' => true,
            'coverage' => [['province_code' => '32', 'regency_codes' => ['32.73']]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($region->zones()->where('name', 'Bandung Zone')->firstOrFail()
        ->regencyCoverages()->pluck('regency_code')->all())->toBe(['32.73']);
});

test('the reusable address schema exposes ordered free-text and administrative fields', function (): void {
    $names = array_map(fn ($field): ?string => $field->getName(), AdministrativeAddressFields::make());

    expect($names)->toBe([
        'address_line',
        'province_code',
        'regency_code',
        'district_code',
        'village_code',
        'postal_code',
    ]);
});

test('zone form supports selecting all available cities globally and per province', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(WilayahSeeder::class)->run(['province' => '31']);
    app(CacheService::class)->flush();
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'competition-admin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $region = LtsRegion::query()->create(['name' => 'Nasional', 'is_active' => true]);

    app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'Zona Bandung Khusus',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);

    Livewire::actingAs($user, 'lts')
        ->test(CreateLtsZone::class)
        ->assertActionDoesNotExist(TestAction::make('selectAllProvinces')->schemaComponent('coverage'))
        ->fillForm([
            'lts_region_id' => $region->getKey(),
            'name' => 'Zona Nusantara',
            'is_active' => true,
        ])
        ->callAction(TestAction::make('selectAllCitiesGlobal')->schemaComponent('coverage'))
        ->assertSet('data.coverage', function (mixed $coverage): bool {
            return is_array($coverage)
                && count($coverage) === 2
                && collect($coverage)->pluck('province_code')->sort()->values()->all() === ['31', '32'];
        })
        ->call('create')
        ->assertHasNoFormErrors();

    $created = $region->zones()->where('name', 'Zona Nusantara')->firstOrFail();
    $codes = $created->regencyCoverages()->pluck('regency_code')->all();

    expect($codes)->toContain('31.71')
        ->and($codes)->toContain('32.04')
        ->and($codes)->not->toContain('32.73');

    Livewire::actingAs($user, 'lts')
        ->test(EditLtsZone::class, ['record' => $created->getKey()])
        ->callAction(TestAction::make('clearCoverage')->schemaComponent('coverage'))
        ->assertSet('data.coverage', []);
});

test('editing a zone saves newly added province and cities and surfaces clear validation errors on invalid inputs', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(WilayahSeeder::class)->run(['province' => '31']);
    app(CacheService::class)->flush();
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'competition-admin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $activeRegion = LtsRegion::query()->create(['name' => 'Jabodetabek', 'is_active' => true]);
    $inactiveRegion = LtsRegion::query()->create(['name' => 'Wilayah Nonaktif', 'is_active' => false]);

    $otherZone = app(LtsZoneService::class)->create([
        'lts_region_id' => $activeRegion->getKey(),
        'name' => 'Zona Bandung',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);

    $zone = app(LtsZoneService::class)->create([
        'lts_region_id' => $activeRegion->getKey(),
        'name' => 'Zona Jabodetabek',
        'is_active' => true,
        'coverage' => [],
    ]);

    // 1. Editing succeeds when valid province + multiple cities are added and saved
    Livewire::actingAs($user, 'lts')
        ->test(EditLtsZone::class, ['record' => $zone->getKey()])
        ->fillForm([
            'lts_region_id' => $activeRegion->getKey(),
            'name' => 'Zona Jabodetabek',
            'is_active' => true,
            'coverage' => [
                ['province_code' => '31', 'regency_codes' => ['31.71', '31.74']],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($zone->fresh()->regencyCoverages()->orderBy('regency_code')->pluck('regency_code')->all())
        ->toBe(['31.71', '31.74']);

    // Re-opening EditLtsZone hydrates saved coverage back into the repeater
    Livewire::actingAs($user, 'lts')
        ->test(EditLtsZone::class, ['record' => $zone->getKey()])
        ->assertSet('data.coverage', function (mixed $coverage): bool {
            return is_array($coverage)
                && count($coverage) === 1
                && collect($coverage)->first()['province_code'] === '31'
                && collect($coverage)->first()['regency_codes'] === ['31.71', '31.74'];
        });

    // 2. Adding a province row without selecting cities fails with a clear field error & notification
    Livewire::actingAs($user, 'lts')
        ->test(EditLtsZone::class, ['record' => $zone->getKey()])
        ->fillForm([
            'lts_region_id' => $activeRegion->getKey(),
            'name' => 'Zona Jabodetabek',
            'is_active' => true,
            'coverage' => [
                ['province_code' => '31', 'regency_codes' => []],
            ],
        ])
        ->call('save')
        ->assertHasFormErrors(['coverage.0.regency_codes'])
        ->assertNotified('Periksa kembali isian Zona LTS');

    // 3. Selecting a city already assigned to another zone surfaces the conflict error clearly
    Livewire::actingAs($user, 'lts')
        ->test(EditLtsZone::class, ['record' => $zone->getKey()])
        ->fillForm([
            'lts_region_id' => $activeRegion->getKey(),
            'name' => 'Zona Jabodetabek',
            'is_active' => true,
            'coverage' => [
                ['province_code' => '32', 'regency_codes' => ['32.73']],
            ],
        ])
        ->call('save')
        ->assertHasFormErrors(['coverage'])
        ->assertSee($otherZone->name)
        ->assertNotified('Periksa kembali isian Zona LTS');

    // 4. Adding new cities while Zona aktif is turned off fails with clear guidance
    Livewire::actingAs($user, 'lts')
        ->test(EditLtsZone::class, ['record' => $zone->getKey()])
        ->fillForm([
            'lts_region_id' => $activeRegion->getKey(),
            'name' => 'Zona Jabodetabek',
            'is_active' => false,
            'coverage' => [
                ['province_code' => '31', 'regency_codes' => ['31.71', '31.74', '31.75']],
            ],
        ])
        ->call('save')
        ->assertHasFormErrors(['coverage'])
        ->assertNotified('Periksa kembali isian Zona LTS');

    // 5. Creating a duplicate zone name or selecting an inactive region fails with clear field errors
    Livewire::actingAs($user, 'lts')
        ->test(CreateLtsZone::class)
        ->fillForm([
            'lts_region_id' => $inactiveRegion->getKey(),
            'name' => 'Zona Jabodetabek',
            'is_active' => true,
            'coverage' => [],
        ])
        ->call('create')
        ->assertHasFormErrors(['lts_region_id'])
        ->assertNotified('Periksa kembali isian Zona LTS');

    Livewire::actingAs($user, 'lts')
        ->test(CreateLtsZone::class)
        ->fillForm([
            'lts_region_id' => $activeRegion->getKey(),
            'name' => 'Zona Jabodetabek',
            'is_active' => true,
            'coverage' => [],
        ])
        ->call('create')
        ->assertHasFormErrors(['name'])
        ->assertNotified('Periksa kembali isian Zona LTS');
});
