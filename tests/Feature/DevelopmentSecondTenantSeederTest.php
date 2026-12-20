<?php

use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\BootstrapTenantSeeder;
use Database\Seeders\DevelopmentSecondTenantSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\SystemRoleSeeder;
use Illuminate\Support\Facades\Hash;

test('second tenant seeder creates an idempotent admin account for another tenant', function (): void {
    $this->seed([
        PermissionSeeder::class,
        BootstrapTenantSeeder::class,
        SystemRoleSeeder::class,
        DevelopmentSecondTenantSeeder::class,
    ]);

    $this->seed(DevelopmentSecondTenantSeeder::class);

    $primaryTenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $secondTenant = Tenant::query()->where('slug', 'development-alt')->firstOrFail();
    $admin = User::query()->where('email', 'admin@tunascakrawala.id')->firstOrFail();
    $coach = User::query()->where('email', 'andri.firmansyah@tunascakrawala.id')->firstOrFail();
    $student = User::query()->where('email', 'rafi.nugraha@tunascakrawala.id')->firstOrFail();
    $official = User::query()->where('email', 'official@tunascakrawala.id')->firstOrFail();
    $adminEmployee = Employee::query()->where('user_id', $admin->id)->firstOrFail();
    $employee = Employee::query()->where('user_id', $coach->id)->firstOrFail();
    $studentProfile = Student::query()->where('user_id', $student->id)->firstOrFail();
    $officialProfile = Employee::query()->where('user_id', $official->id)->firstOrFail();

    expect($secondTenant->id)->not->toBe($primaryTenant->id)
        ->and($admin->tenant_id)->toBe($secondTenant->id)
        ->and($admin->roleNames())->toBe(['admin'])
        ->and($admin->hasPermission('dashboard.view'))->toBeTrue()
        ->and(Hash::check('password', $admin->password))->toBeTrue()
        ->and($adminEmployee->employee_number)->toBe('TCB-ADMIN-001')
        ->and($adminEmployee->full_name)->toBe('Fajar Nugraha')
        ->and($coach->tenant_id)->toBe($secondTenant->id)
        ->and($coach->roleNames())->toBe(['pelatih'])
        ->and($employee->full_name)->toBe('Andri Firmansyah')
        ->and(CoachProfile::query()->where('employee_id', $employee->id)->value('license_number'))->toBe('PSSI-JBR-2024-0187')
        ->and($student->tenant_id)->toBe($secondTenant->id)
        ->and($student->roleNames())->toBe(['siswa'])
        ->and($student->username)->toMatch('/^rafi.nugraha\d{5}$/')
        ->and(Hash::check('170413', $student->password))->toBeTrue()
        ->and($studentProfile->name)->toBe('Rafi Alfarizi Nugraha')
        ->and($studentProfile->player_status)->toBe('active')
        ->and($official->tenant_id)->toBe($secondTenant->id)
        ->and($official->roleNames())->toBe(['official'])
        ->and($officialProfile->full_name)->toBe('Siti Rahmawati')
        ->and(User::query()->where('email', 'admin@tunascakrawala.id')->count())->toBe(1)
        ->and(User::query()->where('email', 'andri.firmansyah@tunascakrawala.id')->count())->toBe(1)
        ->and(User::query()->where('email', 'rafi.nugraha@tunascakrawala.id')->count())->toBe(1)
        ->and(User::query()->where('email', 'official@tunascakrawala.id')->count())->toBe(1)
        ->and(Permission::query()->count())->toBeGreaterThan(0);
});

test('second tenant seeder upgrades the legacy admin email instead of creating a duplicate', function (): void {
    $this->seed([
        PermissionSeeder::class,
        BootstrapTenantSeeder::class,
    ]);

    $tenant = Tenant::query()->create([
        'name' => 'Development Tenant 2',
        'slug' => 'development-alt',
        'status' => 'active',
    ]);
    $legacyAdmin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'email' => 'demo-alt@ssb.test',
    ]);

    $this->seed([
        SystemRoleSeeder::class,
        DevelopmentSecondTenantSeeder::class,
    ]);

    expect($legacyAdmin->refresh()->email)->toBe('admin@tunascakrawala.id')
        ->and(User::query()->where('tenant_id', $tenant->id)->count())->toBe(4);
});
