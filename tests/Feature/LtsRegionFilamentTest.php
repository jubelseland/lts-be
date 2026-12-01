<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Filament\Lts\Forms\AdministrativeAddressFields;
use App\Filament\Lts\Resources\Regions\Pages\CreateLtsRegion;
use App\Filament\Lts\Resources\Zones\Pages\CreateLtsZone;
use App\Models\LtsRegion;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Services\LtsAuthorizationSynchronizer;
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
            'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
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
