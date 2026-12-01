<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Models\LtsRegion;
use App\Services\LtsZoneService;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

test('LTS regions and zones keep business geography separate from administrative geography', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();

    $region = LtsRegion::query()->create([
        'name' => 'Jabodetabek',
        'description' => 'Operational grouping',
        'is_active' => true,
    ]);
    $zone = app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'Bandung',
        'description' => null,
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);

    expect($zone->region->is($region))->toBeTrue()
        ->and($zone->regencyCoverages()->pluck('regency_code')->all())->toBe(['32.73']);

    expect(fn () => $region->delete())->toThrow(QueryException::class)
        ->and(fn () => $zone->delete())->toThrow(QueryException::class);
});

test('zone coverage rejects unknown codes and overlapping coverage', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();

    $region = LtsRegion::query()->create(['name' => 'Central', 'is_active' => true]);
    $first = app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'First',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);

    expect(fn () => app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'Second',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]))->toThrow(ValidationException::class);

    expect(fn () => app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'Unknown',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '99.99']],
    ]))->toThrow(ValidationException::class);

    expect($first->fresh()->regencyCoverages)->toHaveCount(1);
});

test('inactive regions and zones retain coverage but cannot receive new coverage', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();

    $region = LtsRegion::query()->create(['name' => 'Inactive region', 'is_active' => false]);

    expect(fn () => app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'Blocked zone',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]))->toThrow(ValidationException::class);

    $activeRegion = LtsRegion::query()->create(['name' => 'Active region', 'is_active' => true]);
    $zone = app(LtsZoneService::class)->create([
        'lts_region_id' => $activeRegion->getKey(),
        'name' => 'Bandung',
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);
    $zone->update(['is_active' => false]);

    expect($zone->fresh()->regencyCoverages)->toHaveCount(1)
        ->and(fn () => app(LtsZoneService::class)->syncCoverage($zone->fresh(), [
            ['province_code' => '32', 'regency_code' => '32.73'],
            ['province_code' => '32', 'regency_code' => '32.74'],
        ]))->toThrow(ValidationException::class);
});
