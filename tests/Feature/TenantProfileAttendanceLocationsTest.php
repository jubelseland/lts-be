<?php

use App\Filament\App\Pages\TenantProfile;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TenantLocation;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

test('tenant profile persists ten attendance locations', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);
    $this->actingAs($user);

    $page = app(TenantProfile::class);
    $fieldNames = new ReflectionMethod(TenantProfile::class, 'attendanceLocationFieldNames');
    $handleRecordUpdate = new ReflectionMethod(TenantProfile::class, 'handleRecordUpdate');
    $data = [
        'attendance_location_count' => 10,
        'timezone' => 'Asia/Jakarta',
        'work_start_time' => '07:00',
        'late_tolerance_minutes' => 30,
        'attendance_radius_meters' => 100,
        'attendance_require_selfie' => true,
    ];

    for ($slot = 1; $slot <= 10; $slot++) {
        /** @var array<string, string> $fields */
        $fields = $fieldNames->invoke($page, $slot);
        $data[$fields['name']] = "Lapangan {$slot}";
        $data[$fields['address']] = "Alamat {$slot}";
        $data[$fields['latitude']] = number_format(-6.2 - ($slot / 1000), 7, '.', '');
        $data[$fields['longitude']] = number_format(106.8 + ($slot / 1000), 7, '.', '');
        $data[$fields['formatted_address']] = "Alamat Google {$slot}";
        $data[$fields['place_id']] = "place-{$slot}";

        foreach (['province', 'city', 'district', 'postal_code'] as $fieldName) {
            if ($fields[$fieldName] !== '') {
                $data[$fields[$fieldName]] = null;
            }
        }
    }

    $handleRecordUpdate->invoke($page, $tenant, $data);

    expect(TenantLocation::query()->where('tenant_id', $tenant->id)->count())->toBe(10)
        ->and(TenantLocation::query()->where('tenant_id', $tenant->id)->where('slot', 10)->value('name'))->toBe('Lapangan 10')
        ->and(TenantLocation::query()->where('tenant_id', $tenant->id)->where('slot', 10)->value('maps_place_id'))->toBe('place-10');
});

test('tenant profile rejects out of range attendance coordinates before saving', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);
    $this->actingAs($user);

    $page = app(TenantProfile::class);
    $handleRecordUpdate = new ReflectionMethod(TenantProfile::class, 'handleRecordUpdate');

    expect(fn () => $handleRecordUpdate->invoke($page, $tenant, [
        'attendance_location_count' => 1,
        'location_name' => 'Lapangan Utama',
        'location_address' => 'Alamat Akademi',
        'maps_latitude' => '141141.0000000',
        'maps_longitude' => '-13423532.0000000',
    ]))->toThrow(ValidationException::class);

    expect($tenant->locations()->count())->toBe(0);
});

test('every attendance location map mounts when it is added and survives a re-render', function (): void {
    $tenant = Tenant::factory()->create();
    $role = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->attach($role->id);
    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    $html = Livewire::test(TenantProfile::class)
        ->set('data.attendance_location_count', 2)
        ->assertSeeHtml('data-latitude-field="location_two_latitude"')
        ->html();

    expect(substr_count($html, "x-init=\"\$dispatch('ssb-google-map-picker-added')\""))->toBe(2)
        ->and(preg_match_all('/data-google-map-(?:canvas|search|status|current)\s+wire:ignore/', $html))->toBe(8);
});

test('the map picker sends the coordinates and the address of one pick in a single request', function (): void {
    $script = file_get_contents(resource_path('js/ssb-google-map-picker.js'));

    expect($script)
        ->toContain('component.set(`data.${field}`, value, false)')
        ->toContain('component.$commit()')
        ->toContain('...coordinateUpdates(element, nextLatitude, nextLongitude)')
        ->toContain('...(place ? addressUpdates(element, place) : {})')
        ->not->toContain('setCoordinates(latitude, longitude)')
        ->and(substr_count($script, 'component.$commit()'))->toBe(1)
        ->and(preg_match('/getCurrentPosition\(\s*\(position\) => \{(?:(?!\(error\)).)*setLivewireState/s', $script))->toBe(0);
});
