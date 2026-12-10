<?php

use App\Filament\Lts\Resources\TenantApplications\TenantApplicationResource;
use App\Filament\Lts\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Lts\Resources\Tenants\Pages\EditTenant;
use App\Filament\Lts\Resources\Tenants\Pages\ListTenants;
use App\Filament\Lts\Resources\Tenants\RelationManagers\TenantAdminUsersRelationManager;
use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\LtsTenantImpersonationService;
use App\Services\TenantSystemRoleProvisioner;
use Database\Seeders\PermissionSeeder;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function createLtsTenantManager(string $roleKey = 'superadmin'): LtsUser
{
    app(LtsAuthorizationSynchronizer::class)->sync();

    $user = LtsUser::factory()->create();
    $user->roles()->attach(LtsRole::query()->where('key', $roleKey)->value('id'));

    return $user;
}

function createTenantWithSuperAdmin(string $name, string $subdomain, string $status = 'active', bool $withAdmin = true): array
{
    $tenant = Tenant::factory()->create([
        'name' => $name,
        'slug' => $subdomain,
        'subdomain' => $subdomain,
        'status' => $status,
    ]);

    if (! $withAdmin) {
        return [$tenant, null];
    }

    app(TenantSystemRoleProvisioner::class)->provision($tenant);

    $adminRole = Role::query()
        ->where('tenant_id', $tenant->getKey())
        ->where('code', 'admin')
        ->firstOrFail();

    $admin = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'email' => "admin@{$subdomain}.test",
        'is_active' => true,
    ]);
    $admin->roles()->sync([$adminRole->getKey()]);

    return [$tenant, $admin];
}

test('LTS Kelola SSB group exposes Daftar SSB to superadmin', function (): void {
    $this->seed(PermissionSeeder::class);
    $superAdmin = createLtsTenantManager('superadmin');

    [$tenant] = createTenantWithSuperAdmin('SSB Cendrawasih', 'cendrawasih');

    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    expect(TenantResource::getNavigationGroup())->toBe('Kelola SSB')
        ->and(TenantResource::getNavigationLabel())->toBe('Daftar SSB')
        ->and(TenantResource::getNavigationSort())->toBe(1)
        ->and(TenantApplicationResource::getNavigationGroup())->toBe('Kelola SSB')
        ->and(TenantApplicationResource::getNavigationSort())->toBe(2)
        ->and(TenantResource::shouldRegisterNavigation())->toBeTrue();

    $this->actingAs($superAdmin, 'lts')
        ->get('/lts/tenants')
        ->assertOk()
        ->assertSee('Kelola SSB')
        ->assertSee('Daftar SSB')
        ->assertSee('SSB Cendrawasih');

    $this->actingAs($superAdmin, 'lts')
        ->get("/lts/tenants/{$tenant->getKey()}/edit")
        ->assertOk()
        ->assertSee('Akun Super Admin SSB');
});

test('Daftar SSB denies non-tenant-management LTS roles', function (string $roleSlug): void {
    $this->seed(PermissionSeeder::class);
    $user = createLtsTenantManager($roleSlug);

    $this->actingAs($user, 'lts')
        ->get('/lts/tenants')
        ->assertForbidden();
})->with([
    'competition-admin',
    'finance-admin',
]);

test('Daftar SSB gives read-only view access to tenant-applications.view users', function (): void {
    $this->seed(PermissionSeeder::class);
    app(LtsAuthorizationSynchronizer::class)->sync();
    $viewer = LtsUser::factory()->create();
    $viewRole = LtsRole::factory()->create();
    $viewRole->permissions()->attach(LtsPermission::query()->where('key', 'tenant-applications.view')->value('id'));
    $viewer->roles()->attach($viewRole->getKey());

    [$tenant] = createTenantWithSuperAdmin('SSB Merpati', 'merpati');

    $this->actingAs($viewer, 'lts')->get('/lts/tenants')->assertOk();
    $this->actingAs($viewer, 'lts')->get('/lts/tenants/create')->assertForbidden();
    $this->actingAs($viewer, 'lts')->get("/lts/tenants/{$tenant->getKey()}")->assertOk();
    $this->actingAs($viewer, 'lts')->get("/lts/tenants/{$tenant->getKey()}/edit")->assertForbidden();
});

test('Daftar SSB page displays total stats, reacts to filters, and supports status toggling', function (): void {
    $this->seed(PermissionSeeder::class);
    $superAdmin = createLtsTenantManager('superadmin');

    [$activeWithAdmin] = createTenantWithSuperAdmin('SSB Garuda Jakarta', 'garuda-jakarta', 'active', true);
    [$pausedWithoutAdmin] = createTenantWithSuperAdmin('SSB Elang Bandung', 'elang-bandung', 'suspended', false);

    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    $component = Livewire::actingAs($superAdmin, 'lts')
        ->test(ListTenants::class)
        ->assertSee('Total SSB')
        ->assertSee('SSB Aktif')
        ->assertSee('Super Admin SSB Aktif')
        ->assertCanSeeTableRecords([$activeWithAdmin, $pausedWithoutAdmin]);

    $component
        ->set('tableFilters.superadmin_status.value', 'without_admin')
        ->assertCanSeeTableRecords([$pausedWithoutAdmin])
        ->assertCanNotSeeTableRecords([$activeWithAdmin]);

    $component
        ->set('tableFilters.superadmin_status.value', null)
        ->callTableAction('toggleStatus', $activeWithAdmin)
        ->assertHasNoTableActionErrors();

    expect($activeWithAdmin->fresh()->status)->toBe('suspended');
});

test('LTS admin can manage SSB Super Admin accounts, reset passwords, and impersonate SSB dashboard', function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
    $superAdmin = createLtsTenantManager('superadmin');

    [$tenant, $primaryAdmin] = createTenantWithSuperAdmin('SSB Nusantara', 'nusantara', 'active', true);

    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    // 1. Update tenant profile in EditTenant
    Livewire::actingAs($superAdmin, 'lts')
        ->test(EditTenant::class, ['record' => $tenant->getKey()])
        ->fillForm([
            'name' => 'SSB Nusantara Utama',
            'subdomain' => 'nusantara',
            'status' => 'active',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($tenant->fresh()->name)->toBe('SSB Nusantara Utama');

    // 2. Manage SSB Super Admin accounts inside TenantAdminUsersRelationManager
    $rm = Livewire::actingAs($superAdmin, 'lts')
        ->test(TenantAdminUsersRelationManager::class, [
            'ownerRecord' => $tenant->fresh(),
            'pageClass' => EditTenant::class,
        ])
        ->assertCanSeeTableRecords([$primaryAdmin]);

    // Create secondary Super Admin without password -> sends password setup link
    $rm->callTableAction('create', data: [
        'name' => 'Admin Kedua',
        'email' => 'admin2@nusantara.test',
        'password' => '',
        'is_active' => true,
    ])->assertHasNoTableActionErrors();

    $secondAdmin = User::query()->where('email', 'admin2@nusantara.test')->firstOrFail();

    expect((string) $secondAdmin->tenant_id)->toBe((string) $tenant->getKey())
        ->and($secondAdmin->hasRole('admin'))->toBeTrue()
        ->and($secondAdmin->employee?->full_name)->toBe('Admin Kedua');

    Notification::assertSentTo($secondAdmin, ResetPassword::class);

    // Update secondary Super Admin with explicit password & inactive status
    $rm->callTableAction('edit', $secondAdmin, data: [
        'name' => 'Admin Kedua Revisi',
        'email' => 'admin2-revisi@nusantara.test',
        'password' => 'RahasiaBaru123!',
        'is_active' => false,
    ])->assertHasNoTableActionErrors();

    $secondAdmin->refresh();

    expect($secondAdmin->email)->toBe('admin2-revisi@nusantara.test')
        ->and($secondAdmin->is_active)->toBeFalse()
        ->and($secondAdmin->employee?->full_name)->toBe('Admin Kedua Revisi')
        ->and(Hash::check('RahasiaBaru123!', $secondAdmin->password))->toBeTrue();

    // Send reset link explicitly
    Notification::fake();
    $rm->callTableAction('sendResetLink', $primaryAdmin)
        ->assertHasNoTableActionErrors();
    Notification::assertSentTo($primaryAdmin, ResetPassword::class);

    // Toggle active status directly via quick action
    $rm->callTableAction('toggleActive', $secondAdmin->fresh())
        ->assertHasNoTableActionErrors();

    expect($secondAdmin->fresh()->is_active)->toBeTrue();

    // Employee-linked Super Admin cannot be hard-deleted
    expect($secondAdmin->fresh()->canBeDeletedBy())->toBeFalse();
    $rm->assertTableActionHidden('delete', $secondAdmin->fresh());

    // A standalone secondary admin without employee/history can be deleted
    $adminRole = Role::query()->where('tenant_id', $tenant->getKey())->where('code', 'admin')->firstOrFail();
    $orphanAdmin = User::factory()->create([
        'tenant_id' => $tenant->getKey(),
        'email' => 'orphan-admin@nusantara.test',
        'is_active' => true,
    ]);
    $orphanAdmin->roles()->sync([$adminRole->getKey()]);

    $rm->callTableAction('delete', $orphanAdmin)
        ->assertHasNoTableActionErrors();

    expect(User::query()->whereKey($orphanAdmin->getKey())->exists())->toBeFalse();

    // When only one Super Admin remains, the last Super Admin is protected from hard deletion
    $secondAdmin->roles()->detach();

    expect($primaryAdmin->fresh()->isLastSuperAdmin())->toBeTrue()
        ->and($primaryAdmin->fresh()->canBeDeletedBy())->toBeFalse();
    $rm->assertTableActionHidden('delete', $primaryAdmin->fresh());

    // 3. Impersonate SSB dashboard from Daftar SSB table
    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListTenants::class)
        ->callTableAction('enterDashboard', $tenant->fresh())
        ->assertRedirect(route('filament.ssb.pages.dashboard'));

    expect(session()->get(LtsTenantImpersonationService::SESSION_KEY . '.tenant_id'))
        ->toBe((string) $tenant->getKey());
});

test('LTS admin can create an SSB directly and delete empty SSBs while operational SSBs are protected', function (): void {
    Notification::fake();
    $this->seed(PermissionSeeder::class);
    $superAdmin = createLtsTenantManager('superadmin');

    $this->actingAs($superAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListTenants::class)
        ->assertActionExists('create');

    Livewire::actingAs($superAdmin, 'lts')
        ->test(CreateTenant::class)
        ->fillForm([
            'name' => 'SSB Rajawali Timur',
            'short_name' => 'Rajawali',
            'subdomain' => 'rajawali-timur',
            'status' => 'active',
            'email' => 'kontak@rajawali.test',
            'phone' => '081234567890',
            'main_city' => 'Surabaya',
            'main_province' => 'Jawa Timur',
            'admin_name' => 'Budi Rajawali',
            'admin_email' => 'admin@rajawali.test',
            'admin_password' => 'Rahasia123!',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $createdTenant = Tenant::query()->where('subdomain', 'rajawali-timur')->firstOrFail();
    $createdAdmin = User::query()->where('email', 'admin@rajawali.test')->firstOrFail();

    expect($createdTenant->name)->toBe('SSB Rajawali Timur')
        ->and($createdTenant->status)->toBe('active')
        ->and($createdAdmin->tenant_id)->toBe($createdTenant->getKey())
        ->and($createdAdmin->hasRole('admin'))->toBeTrue()
        ->and(Hash::check('Rahasia123!', $createdAdmin->password))->toBeTrue();

    // Deleting a freshly created SSB without operational data succeeds cleanly
    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListTenants::class)
        ->callTableAction('delete', $createdTenant)
        ->assertHasNoTableActionErrors();

    expect(Tenant::query()->whereKey($createdTenant->getKey())->exists())->toBeFalse()
        ->and(User::query()->whereKey($createdAdmin->getKey())->exists())->toBeFalse();

    // SSB with students is protected from hard deletion
    [$protectedTenant] = createTenantWithSuperAdmin('SSB Dilindungi', 'dilindungi');
    Student::factory()->create(['tenant_id' => $protectedTenant->getKey()]);

    Livewire::actingAs($superAdmin, 'lts')
        ->test(ListTenants::class)
        ->callTableAction('delete', $protectedTenant)
        ->assertHasNoTableActionErrors()
        ->assertNotified('SSB tidak dapat dihapus');

    expect(Tenant::query()->whereKey($protectedTenant->getKey())->exists())->toBeTrue();
});
