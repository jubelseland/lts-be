<?php

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Services\CacheService;
use App\Enums\DeploymentMode;
use App\Filament\App\Pages\TenantProfile;
use App\Models\LtsRegion;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsZoneService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

function createTenantAdminForProfileValidation(Tenant $tenant): User
{
    $user = User::factory()->create(['tenant_id' => $tenant->getKey()]);
    $role = Role::query()->firstOrCreate([
        'tenant_id' => $tenant->getKey(),
        'code' => 'admin',
    ], [
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $user->roles()->attach($role->getKey());

    return $user;
}

function setProfileValidationDeploymentMode(DeploymentMode $mode): void
{
    PlatformSetting::query()->findOrFail(1)->forceFill([
        'deployment_mode' => $mode,
        'dedicated_tenant_id' => null,
    ])->save();
}

it('validates academy profile fields and shows danger notification on errors', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();

    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'name' => '',
            'academy_code' => str_repeat('A', 31),
            'owner_name' => str_repeat('B', 151),
            'founded_at' => now()->addDay()->toDateString(),
            'short_name' => str_repeat('C', 81),
            'official_nickname' => str_repeat('D', 101),
            'email' => 'bukan-email',
            'main_province_code' => '32',
            'main_regency_code' => null,
            'main_district_code' => null,
            'main_village_code' => null,
            'main_postal_code' => '123',
            'phone' => '12345',
            'admin_contacts' => [
                ['name' => '', 'number' => '12345'],
            ],
        ])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasFormErrors([
            'name',
            'academy_code',
            'owner_name',
            'founded_at',
            'short_name',
            'official_nickname',
            'email',
            'main_regency_code',
            'main_district_code',
            'main_village_code',
            'main_postal_code',
            'phone',
            'admin_contacts.0.name',
            'admin_contacts.0.number',
        ])
        ->assertNotified('Gagal menyimpan Profil Akademi');
});

it('rejects mismatched administrative region hierarchy in academy profile', function (): void {
    app(WilayahSeeder::class)->run();
    app(CacheService::class)->flush();

    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'name' => 'Akademi Validasi Wilayah',
            'main_province_code' => '32',
            'main_regency_code' => '35.78',
            'main_district_code' => '32.73.07',
            'main_village_code' => '32.73.07.1001',
        ])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasFormErrors(['main_regency_code'])
        ->assertNotified('Gagal menyimpan Profil Akademi');
});

it('rejects academy name exceeding 150 characters and saves valid academy profile data with wilayah sync', function (): void {
    app(WilayahSeeder::class)->run(['province' => '32']);
    app(CacheService::class)->flush();

    $region = LtsRegion::query()->create(['name' => 'Jawa Barat', 'is_active' => true]);
    $zone = app(LtsZoneService::class)->create([
        'lts_region_id' => $region->getKey(),
        'name' => 'Zona Bandung Raya',
        'description' => null,
        'is_active' => true,
        'coverage' => [['province_code' => '32', 'regency_code' => '32.73']],
    ]);

    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'name' => str_repeat('X', 151),
        ])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasFormErrors(['name'])
        ->assertNotified('Gagal menyimpan Profil Akademi');

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'name' => '  Akademi Juara  ',
            'academy_code' => 'AKD-99',
            'owner_name' => 'Budi Santoso',
            'founded_at' => '2020-05-01',
            'short_name' => 'Juara FC',
            'official_nickname' => 'Elang Muda',
            'description' => 'Akademi pembinaan usia dini.',
            'email' => '  ADMIN@AKADEMI-JUARA.TEST  ',
            'main_address' => 'Jl. Stadion Utama No. 1',
            'main_province_code' => '32',
            'main_regency_code' => '32.73',
            'main_district_code' => '32.73.07',
            'main_village_code' => '32.73.07.1001',
            'phone' => '081234567890',
            'admin_contacts' => [
                ['name' => 'Admin Utama', 'number' => '081234567891'],
            ],
        ])
        ->assertFormSet([
            'main_postal_code' => '40161',
        ])
        ->assertSee('Zona Bandung Raya')
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasNoFormErrors()
        ->assertNotified('Profil Akademi berhasil disimpan.');

    $tenant->refresh();

    expect($tenant->name)->toBe('Akademi Juara')
        ->and($tenant->email)->toBe('admin@akademi-juara.test')
        ->and($tenant->main_province_code)->toBe('32')
        ->and($tenant->main_province)->toBe('Jawa Barat')
        ->and($tenant->main_regency_code)->toBe('32.73')
        ->and($tenant->main_city)->toBe('Kota Bandung')
        ->and($tenant->main_district_code)->toBe('32.73.07')
        ->and($tenant->main_district)->toBe('Sukajadi')
        ->and($tenant->main_village_code)->toBe('32.73.07.1001')
        ->and($tenant->main_village)->toBe('Pasteur')
        ->and($tenant->main_postal_code)->toBe('40161')
        ->and($tenant->lts_zone_id)->toBe($zone->getKey())
        ->and($tenant->phone)->toBe('+6281234567890');
});

it('validates attendance settings including nested location tabs and coordinates', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'attendance_location_count' => 2,
            'location_name' => '',
            'location_address' => '',
            'location_postal_code' => '4012',
            'maps_latitude' => -91,
            'maps_longitude' => 181,
            'location_two_name' => '',
            'location_two_latitude' => 95,
            'location_two_longitude' => -185,
            'work_start_time' => '',
            'late_tolerance_minutes' => 1441,
            'student_late_tolerance_minutes' => 241,
            'attendance_radius_meters' => 0,
        ])
        ->callAction(TestAction::make('saveAttendanceSettings')->schemaComponent(true, 'form'))
        ->assertHasFormErrors([
            'location_name',
            'location_address',
            'location_postal_code',
            'maps_latitude',
            'maps_longitude',
            'location_two_name',
            'location_two_latitude',
            'location_two_longitude',
            'work_start_time',
            'late_tolerance_minutes',
            'student_late_tolerance_minutes',
            'attendance_radius_meters',
        ])
        ->assertNotified('Gagal menyimpan Pengaturan Absensi');
});

it('validates general settings timezone selection', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'timezone' => 'America/New_York',
        ])
        ->callAction(TestAction::make('saveGeneralSettings')->schemaComponent(true, 'form'))
        ->assertHasFormErrors(['timezone'])
        ->assertNotified('Gagal menyimpan Pengaturan Umum');

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'timezone' => 'Asia/Makassar',
        ])
        ->callAction(TestAction::make('saveGeneralSettings')->schemaComponent(true, 'form'))
        ->assertHasNoFormErrors()
        ->assertNotified('Pengaturan Umum berhasil disimpan.');

    expect($tenant->fresh()->settings?->timezone)->toBe('Asia/Makassar');
});

it('shows the receiving account tab only while the BTN provider is on', function (bool $providerEnabled): void {
    $tenant = Tenant::factory()->create();
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    setProfileValidationDeploymentMode(DeploymentMode::SaaSMultiTenant);
    PlatformSetting::query()->whereKey(1)->update(['btn_provider_enabled' => $providerEnabled]);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    $page = Livewire::test(TenantProfile::class)->assertSee('Pengaturan Umum');

    $providerEnabled
        ? $page->assertSee('Rekening Penerimaan')->assertSee('BTN Giro Tujuan')
        : $page->assertDontSee('Rekening Penerimaan')->assertDontSee('BTN Giro Tujuan');
})->with(['provider off' => false, 'provider on' => true]);

it('validates receiving account giro fields and paired completeness', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    setProfileValidationDeploymentMode(DeploymentMode::SaaSMultiTenant);
    PlatformSetting::query()->whereKey(1)->update(['btn_provider_enabled' => true]);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'giro_bank_identifier' => 'BCA',
            'giro_account_number' => 'BTN-ABC',
            'giro_account_name' => str_repeat('N', 151),
        ])
        ->callAction(TestAction::make('saveReceivingAccount')->schemaComponent(true, 'form'))
        ->assertHasFormErrors([
            'giro_bank_identifier',
            'giro_account_number',
            'giro_account_name',
        ])
        ->assertNotified('Gagal menyimpan Rekening Penerimaan');

    Livewire::test(TenantProfile::class)
        ->fillForm([
            'giro_bank_identifier' => 'BTN',
            'giro_account_number' => '00123456789012',
            'giro_account_name' => '',
        ])
        ->callAction(TestAction::make('saveReceivingAccount')->schemaComponent(true, 'form'))
        ->assertHasFormErrors(['giro_account_number'])
        ->assertNotified('Gagal menyimpan Rekening Penerimaan');
});

it('tells the SSB admin that location 1 becomes the main location shown on the public SSB page', function (): void {
    $tenant = Tenant::factory()->create();
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($tenant);

    Livewire::test(TenantProfile::class)
        ->assertSee('Titik Lokasi 1 adalah lokasi utama SSB')
        ->assertSee('ditampilkan pada peta di halaman detail SSB');
});
