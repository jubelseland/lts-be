<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use App\Models\Tenant;

test('landing page exposes all wilayah regencies across provinces and syncs tenant regency codes for city filtering', function (): void {
    app(WilayahSeeder::class)->run();

    Tenant::factory()->create([
        'name' => 'SSB Bandung Raya',
        'slug' => 'ssb-bandung-raya',
        'subdomain' => 'bandung-raya',
        'status' => 'active',
        'main_province_code' => '32',
        'main_province' => 'Jawa Barat',
        'main_regency_code' => '32.73',
        'main_city' => 'Kota Bandung',
    ]);

    Tenant::factory()->create([
        'name' => 'SSB Makassar Muda',
        'slug' => 'ssb-makassar-muda',
        'subdomain' => 'makassar-muda',
        'status' => 'active',
        'main_province_code' => '73',
        'main_province' => 'Sulawesi Selatan',
        'main_regency_code' => '73.71',
        'main_city' => 'Kota Makassar',
    ]);

    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('Pilih Kota')
        ->assertSee('Pilihan Cepat:');

    $cities = $response->viewData('cities');
    $ssbList = $response->viewData('ssbList');

    expect($cities)->toBeArray()
        ->and(count($cities))->toBeGreaterThan(500)
        ->and(collect($cities)->firstWhere('code', '32.73'))->toBe(['code' => '32.73', 'name' => 'Kota Bandung'])
        ->and(collect($cities)->firstWhere('code', '73.71'))->toBe(['code' => '73.71', 'name' => 'Kota Makassar'])
        ->and(collect($cities)->firstWhere('code', '11.05'))->toBe(['code' => '11.05', 'name' => 'Kabupaten Aceh Barat']);

    $bandungSsb = collect($ssbList)->firstWhere('slug', 'ssb-bandung-raya');
    $makassarSsb = collect($ssbList)->firstWhere('slug', 'ssb-makassar-muda');

    expect($bandungSsb)->not->toBeNull()
        ->and($bandungSsb['regency_code'])->toBe('32.73')
        ->and($bandungSsb['city'])->toBe('Kota Bandung')
        ->and($bandungSsb['province'])->toBe('Jawa Barat')
        ->and($makassarSsb)->not->toBeNull()
        ->and($makassarSsb['regency_code'])->toBe('73.71')
        ->and($makassarSsb['city'])->toBe('Kota Makassar');
});
