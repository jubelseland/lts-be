<?php

use App\Enums\CmsPublicationStatus;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\TenantLocation;

function publishedTenantWithLocations(): Tenant
{
    $tenant = Tenant::factory()->create(['slug' => 'ssb-lokasi', 'status' => 'active']);

    TenantCmsProfile::query()->create([
        'tenant_id' => $tenant->getKey(),
        'status' => CmsPublicationStatus::Published,
        'published_at' => now(),
    ]);

    return $tenant;
}

test('the SSB portal map uses location 1 from the academy profile, not the other attendance locations', function (): void {
    $tenant = publishedTenantWithLocations();

    TenantLocation::query()->create([
        'tenant_id' => $tenant->getKey(),
        'slot' => 2,
        'name' => 'Lapangan Cabang',
        'address' => 'Alamat cabang',
        'maps_latitude' => '-7.0000000',
        'maps_longitude' => '110.0000000',
        'maps_embed_url' => 'https://maps.google.com/maps?q=-7.0000000,110.0000000&z=16&output=embed',
    ]);
    TenantLocation::query()->create([
        'tenant_id' => $tenant->getKey(),
        'slot' => 1,
        'name' => 'Lapangan Utama',
        'address' => 'Jl. Stadion Utama No. 1',
        'maps_latitude' => '-6.2088000',
        'maps_longitude' => '106.8456000',
        'maps_embed_url' => 'https://maps.google.com/maps?q=-6.2088000,106.8456000&z=16&output=embed',
    ]);

    $this->get(route('ssb.detail', ['slug' => 'ssb-lokasi']))
        ->assertOk()
        ->assertSee('Lapangan Utama')
        ->assertSee('Jl. Stadion Utama No. 1')
        ->assertSee('maps.google.com/maps?q=-6.2088000,106.8456000', false)
        ->assertSee('query=-6.2088000,106.8456000', false)
        ->assertDontSee('-7.0000000', false);
});

test('the SSB portal labels a default "Lokasi 1" location as Alamat', function (): void {
    $tenant = publishedTenantWithLocations();

    TenantLocation::query()->create([
        'tenant_id' => $tenant->getKey(),
        'slot' => 1,
        'name' => 'Lokasi 1',
        'address' => 'Jl. Blora No. 7',
    ]);

    $this->get(route('ssb.detail', ['slug' => 'ssb-lokasi']))
        ->assertOk()
        ->assertSee('>Alamat</h3>', false)
        ->assertSee('Jl. Blora No. 7')
        ->assertDontSee('>Lokasi 1</h3>', false);
});

test('the SSB portal no longer shows the homebase photo', function (): void {
    publishedTenantWithLocations();

    $this->get(route('ssb.detail', ['slug' => 'ssb-lokasi']))
        ->assertOk()
        ->assertDontSee('Homebase Lapangan');
});

test('without a location point the portal shows the address with a search link instead of a guessed map', function (): void {
    $tenant = publishedTenantWithLocations();
    $tenant->forceFill(['main_address' => 'Jl. Melati No. 7'])->save();

    $this->get(route('ssb.detail', ['slug' => 'ssb-lokasi']))
        ->assertOk()
        ->assertSee('Jl. Melati No. 7')
        ->assertSee('Titik peta belum ditentukan')
        ->assertSee('Cari Alamat di Google Maps')
        ->assertSee('maps.google.com/?q=Jl.+Melati+No.+7', false)
        ->assertDontSee('output=embed', false);
});

test('without any location data the portal shows a neutral empty state and no map or link', function (): void {
    $tenant = publishedTenantWithLocations();
    $tenant->forceFill(['address' => null, 'main_address' => null])->save();

    $this->get(route('ssb.detail', ['slug' => 'ssb-lokasi']))
        ->assertOk()
        ->assertSee('Lokasi belum diisi')
        ->assertDontSee('Buka Rute di Google Maps')
        ->assertDontSee('Cari Alamat di Google Maps')
        ->assertDontSee('output=embed', false);
});
