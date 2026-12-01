<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Contracts\AdministrativeRegionProvider;
use App\Filament\Lts\Forms\AdministrativeAddressFields;
use App\Services\AdministrativeAddressValidator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

test('the administrative region provider returns normalized hierarchy and validates parent codes', function (): void {
    app(WilayahSeeder::class)->run();
    app(CacheService::class)->flush();

    $provider = app(AdministrativeRegionProvider::class);
    $provinces = $provider->provinces();
    $regencies = $provider->regencies('32');
    $districts = $provider->districts('32.73');
    $villages = $provider->villages('32.73.07');

    expect($provinces)->not->toBeEmpty()
        ->and($provider->findProvince('32'))->toBe(['code' => '32', 'name' => 'Jawa Barat'])
        ->and($regencies)->toContain(['code' => '32.73', 'name' => 'Kota Bandung'])
        ->and($districts)->toContain(['code' => '32.73.07', 'name' => 'Sukajadi'])
        ->and($villages)->toContain(['code' => '32.73.07.1001', 'name' => 'Pasteur', 'postal_code' => '40161'])
        ->and($provider->villagesWithPostalCode('40161'))->toContain([
            'code' => '32.73.07.1001',
            'name' => 'Pasteur',
            'postal_code' => '40161',
        ])
        ->and($provider->findVillage('99.99.99.9999'))->toBeNull()
        ->and(array_keys($provinces[0]))->toBe(['code', 'name']);

    expect(AdministrativeAddressFields::preview([
        'province_code' => '32',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
    ], $provider))->toBe('Pasteur, Sukajadi, Kota Bandung, Jawa Barat');

    expect(fn () => app(AdministrativeAddressValidator::class)->validate([
        'province_code' => '31',
        'regency_code' => '32.73',
        'district_code' => '32.73.07',
        'village_code' => '32.73.07.1001',
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(AdministrativeAddressValidator::class)->validate([
        'province_code' => '99',
    ]))->toThrow(ValidationException::class);
});

test('the seeded administrative dataset has complete levels and intact parent links', function (): void {
    app(WilayahSeeder::class)->run();
    app(CacheService::class)->flush();

    $provider = app(AdministrativeRegionProvider::class);

    expect($provider->provinces())->toHaveCount(38)
        ->and(DB::table(config('wilayah.table_names.regencies'))->count())->toBe(514)
        ->and(DB::table(config('wilayah.table_names.districts'))->count())->toBe(7285)
        ->and(DB::table(config('wilayah.table_names.villages'))->count())->toBe(83762)
        ->and($provider->regencies('32'))->not->toBeEmpty()
        ->and($provider->districts('32.73'))->not->toBeEmpty()
        ->and($provider->villages('32.73.07'))->not->toBeEmpty();

    $this->artisan('wilayah:sync', ['--dry-run' => true])->assertSuccessful();
});

test('package cache clearing is isolated from the default application cache', function (): void {
    Cache::store('array')->put('application-cache-sentinel', 'retained');

    app(CacheService::class)->flush();

    expect(Cache::store('array')->get('application-cache-sentinel'))->toBe('retained');
});

test('region and zone routes are registered only in the LTS panel', function (): void {
    expect(Route::has('filament.lts.resources.regions.index'))->toBeTrue()
        ->and(Route::has('filament.lts.resources.zones.index'))->toBeTrue()
        ->and(Route::has('filament.platform.resources.regions.index'))->toBeFalse()
        ->and(Route::has('filament.ssb.resources.regions.index'))->toBeFalse();
});
