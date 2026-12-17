<?php

use App\Filament\Lts\Resources\Tenants\RelationManagers\TenantAdminUsersRelationManager;
use App\Filament\Platform\Resources\TenantApplications\Pages\ListTenantApplications;
use App\Filament\Platform\Resources\TenantApplications\TenantApplicationResource;
use App\Filament\Platform\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Platform\Resources\Tenants\Pages\EditTenant;
use App\Filament\Platform\Resources\Tenants\Pages\ListTenants;
use App\Filament\Platform\Resources\Tenants\TenantResource;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function signInPlatformOperator(): PlatformUser
{
    $operator = PlatformUser::factory()->create();

    test()->actingAs($operator, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return $operator;
}

beforeEach(function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
});

test('platform exposes the Kelola SSB group with both modules', function (): void {
    signInPlatformOperator();

    expect(TenantResource::getNavigationGroup())->toBe('Kelola SSB')
        ->and(TenantResource::getNavigationLabel())->toBe('Daftar SSB')
        ->and(TenantApplicationResource::getNavigationGroup())->toBe('Kelola SSB')
        ->and(TenantApplicationResource::getNavigationLabel())->toBe('Pendaftaran SSB');

    $this->get('/platform/tenants')->assertOk();
    $this->get('/platform/tenant-applications')->assertOk();
});

test('an inactive platform user cannot use the modules', function (): void {
    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform');

    expect(TenantResource::canViewAny())->toBeFalse()
        ->and(TenantApplicationResource::canViewAny())->toBeFalse();
});

test('platform user can approve an application and is recorded as the reviewer', function (): void {
    $operator = signInPlatformOperator();
    $application = makeTenantApplication();

    Livewire::test(ListTenantApplications::class)
        ->assertCanSeeTableRecords([$application])
        ->callTableAction('approve', $application, data: [
            'slug' => $application->slug,
            'admin_name' => 'Budi Santoso',
            'admin_email' => 'admin@ssb-baru.test',
            'admin_password' => 'KataSandiAwal1',
        ])
        ->assertHasNoTableActionErrors();

    $application->refresh();

    expect($application->status)->toBe(TenantApplication::STATUS_APPROVED)
        ->and($application->tenant_id)->not->toBeNull()
        ->and($application->reviewed_by)->toBeNull()
        ->and($application->reviewed_by_platform_user_id)->toBe($operator->getKey())
        ->and($application->reviewerName())->toBe($operator->name);
});

test('platform user can reject an application', function (): void {
    $operator = signInPlatformOperator();
    $application = makeTenantApplication();

    Livewire::test(ListTenantApplications::class)
        ->callTableAction('reject', $application, data: ['review_note' => 'Data belum lengkap.'])
        ->assertHasNoTableActionErrors();

    expect($application->refresh()->status)->toBe(TenantApplication::STATUS_REJECTED)
        ->and($application->reviewed_by_platform_user_id)->toBe($operator->getKey());
});

test('platform user can create an SSB, manage its status and Super Admins, and delete it', function (): void {
    signInPlatformOperator();

    Livewire::test(CreateTenant::class)
        ->fillForm([
            'name' => 'SSB Rajawali Timur',
            'slug' => 'rajawali-timur',
            'status' => 'active',
            'admin_name' => 'Budi Rajawali',
            'admin_email' => 'admin@rajawali.test',
            'admin_password' => 'Rahasia123!',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $tenant = Tenant::query()->where('slug', 'rajawali-timur')->firstOrFail();

    Livewire::test(ListTenants::class)
        ->assertCanSeeTableRecords([$tenant])
        ->assertTableActionVisible('enterDashboard', $tenant)
        ->callTableAction('toggleStatus', $tenant)
        ->assertHasNoTableActionErrors();

    expect($tenant->refresh()->status)->toBe('suspended');

    Livewire::test(TenantAdminUsersRelationManager::class, ['ownerRecord' => $tenant, 'pageClass' => EditTenant::class])
        ->callTableAction('create', data: ['name' => 'Admin Kedua', 'email' => 'admin2@rajawali.test', 'password' => '', 'is_active' => true])
        ->assertHasNoTableActionErrors()
        ->assertTableActionVisible('impersonateAdmin', User::query()->where('email', 'admin@rajawali.test')->firstOrFail());

    expect(User::query()->where('email', 'admin2@rajawali.test')->value('tenant_id'))->toBe($tenant->getKey());

    $emptyTenant = Tenant::factory()->create();

    Livewire::test(ListTenants::class)->callTableAction('delete', $emptyTenant);

    expect(Tenant::query()->whereKey($emptyTenant->getKey())->exists())->toBeFalse();
});
