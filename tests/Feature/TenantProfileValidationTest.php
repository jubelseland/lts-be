<?php

use App\Enums\DeploymentMode;
use App\Filament\App\Pages\TenantProfile;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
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
            'main_province' => str_repeat('P', 101),
            'main_city' => str_repeat('K', 101),
            'main_district' => str_repeat('M', 101),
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
            'main_province',
            'main_city',
            'main_district',
            'main_postal_code',
            'phone',
            'admin_contacts.0.name',
            'admin_contacts.0.number',
        ])
        ->assertNotified('Gagal menyimpan Profil Akademi');
});

it('rejects academy name exceeding 150 characters and saves valid academy profile data', function (): void {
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
            'main_province' => 'Jawa Barat',
            'main_city' => 'Kota Bandung',
            'main_district' => 'Coblong',
            'main_postal_code' => '40132',
            'phone' => '081234567890',
            'admin_contacts' => [
                ['name' => 'Admin Utama', 'number' => '081234567891'],
            ],
        ])
        ->callAction(TestAction::make('saveAcademyProfile')->schemaComponent(true, 'form'))
        ->assertHasNoFormErrors()
        ->assertNotified('Profil Akademi berhasil disimpan.');

    $tenant->refresh();

    expect($tenant->name)->toBe('Akademi Juara')
        ->and($tenant->email)->toBe('admin@akademi-juara.test')
        ->and($tenant->main_postal_code)->toBe('40132')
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

it('validates receiving account giro fields and paired completeness', function (): void {
    $tenant = Tenant::factory()->create(['phone' => null]);
    $this->actingAs(createTenantAdminForProfileValidation($tenant));
    setProfileValidationDeploymentMode(DeploymentMode::SaaSMultiTenant);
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
