<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Filament\Lts\Resources\Venues\Pages\CreateVenue;
use App\Filament\Lts\Resources\Venues\Pages\EditVenue;
use App\Filament\Lts\Resources\Venues\Pages\ListVenues;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Venue;
use App\Services\AdministrativeAddressValidator;
use App\Services\LtsAuthorizationSynchronizer;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('venue schema stores address fields and LTS admins can create and edit venues with partial address', function (): void {
    expect(Schema::hasColumns('venues', [
        'address_line',
        'province_code',
        'regency_code',
        'district_code',
        'village_code',
        'postal_code',
        'latitude',
        'longitude',
    ]))->toBeTrue();

    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $createVenue = Livewire::actingAs($user, 'lts')
        ->test(CreateVenue::class)
        ->fillForm([
            'name' => 'Bandung Training Ground',
            'is_active' => true,
            'address_line' => 'Jalan Lapangan Utama',
            'province_code' => '32',
            'regency_code' => '32.73',
        ])
        ->assertFormSet([
            'province_code' => '32',
            'regency_code' => '32.73',
            'district_code' => null,
            'village_code' => null,
        ]);

    expect(app(AdministrativeAddressValidator::class)->errors($createVenue->get('data')))->toBe([]);

    $createVenue->call('create')->assertHasNoFormErrors();

    $venue = Venue::query()->where('name', 'Bandung Training Ground')->firstOrFail();

    expect($venue->province_code)->toBe('32')
        ->and($venue->regency_code)->toBe('32.73')
        ->and($venue->district_code)->toBeNull()
        ->and($venue->village_code)->toBeNull();

    Livewire::actingAs($user, 'lts')
        ->test(EditVenue::class, ['record' => $venue->getKey()])
        ->fillForm(['name' => 'Updated Training Ground', 'is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    $venue->refresh();

    expect($venue->name)->toBe('Updated Training Ground')
        ->and($venue->is_active)->toBeFalse();

    Livewire::actingAs($user, 'lts')
        ->test(ListVenues::class)
        ->assertTableActionHidden('delete', $venue);

    expect(fn () => $venue->delete())->toThrow(ValidationException::class)
        ->and(Venue::query()->whereKey($venue->getKey())->exists())->toBeTrue();
});
