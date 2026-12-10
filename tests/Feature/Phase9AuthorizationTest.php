<?php

use App\Filament\App\Resources\AchievementTypes\AchievementTypeResource;
use App\Filament\App\Resources\AgeClasses\AgeClassResource;
use App\Filament\App\Resources\Announcements\AnnouncementResource;
use App\Filament\App\Resources\CalendarEvents\CalendarEventResource;
use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Filament\App\Resources\PlayerAchievements\PlayerAchievementResource;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TrainingPeriods\TrainingPeriodResource;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DevelopmentAdminSeeder;
use Database\Seeders\PermissionCatalog;
use Database\Seeders\SystemRoleSeeder;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::factory()->create();
    $this->seed(SystemRoleSeeder::class);
});

test('unauthenticated pwa access is rejected', function (): void {
    $this->getJson('/api/v1/pwa/student/me')->assertStatus(401);
});

test('development admin seeder provisions employee actor for login', function (): void {
    $this->seed(DevelopmentAdminSeeder::class);

    $developmentTenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $admin = User::query()
        ->where('tenant_id', $developmentTenant->id)
        ->where('email', env('SSB_DEV_ADMIN_EMAIL', 'demo@gmail.com'))
        ->firstOrFail();

    expect($admin->employee)->not->toBeNull()
        ->and($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->roles()->where('code', 'admin')->value('name'))->toBe('Super Admin')
        ->and($admin->hasPermission('session.create'))->toBeTrue();

    $this->postJson('/api/v1/auth/login', [
        'login' => $admin->email,
        'password' => env('SSB_DEV_ADMIN_PASSWORD', 'password'),
        'active_actor' => 'employee',
    ])
        ->assertOk()
        ->assertJsonPath('data.active_actor', 'employee')
        ->assertJsonPath('data.actor_contexts.0', 'employee');
});

test('admin cannot access student pwa routes', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->sync([Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id')]);

    $this->withToken($admin->createToken('test')->plainTextToken)
        ->getJson('/api/v1/pwa/student/me')
        ->assertStatus(403);
});

test('admin can access employee pwa with its seeded employee profile', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $admin->id]);
    $admin->roles()->sync([Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id')]);

    $this->withToken($admin->createToken('admin-employee-pwa')->plainTextToken)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/sessions')
        ->assertOk();
});

test('admin can access the shared pwa shell', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $admin->id]);
    $admin->roles()->sync([Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id')]);

    $this->withToken($admin->createToken('admin-shared-pwa')->plainTextToken)
        ->getJson('/api/v1/pwa/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $admin->id);
});

test('admin without an employee profile cannot access employee pwa', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->sync([Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id')]);

    $this->withToken($admin->createToken('admin-without-employee')->plainTextToken)
        ->withHeaders(['X-Active-Actor' => 'employee'])
        ->getJson('/api/v1/pwa/employee/sessions')
        ->assertStatus(403)
        ->assertJsonPath('error_code', 'FORBIDDEN_ROLE');
});

test('student can access own pwa profile', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);

    expect($student->roleNames())->toBe(['siswa']);
    expect($student->student?->user_id)->toBe($student->id);

    $this->withToken($student->createToken('test')->plainTextToken)
        ->getJson('/api/v1/pwa/student/me')
        ->assertOk()
        ->assertJsonPath('data.user_id', $student->id);
});

test('tenant admin api is not exposed because tenant administration uses Filament', function (): void {
    $this->getJson('/api/v1/admin/employees')->assertNotFound();
});

test('removed tenant admin api routes remain unavailable', function (): void {
    $this->getJson('/api/v1/admin/training-periods')->assertNotFound();
});

test('coach cannot access removed tenant admin routes', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);

    expect($coach->roleNames())->toBe(['pelatih']);
    expect($coach->hasPermission('employee.view'))->toBeFalse();

    $this->withToken($coach->createToken('test')->plainTextToken)
        ->getJson('/api/v1/admin/employees')
        ->assertNotFound();
});

test('pelatih can access the requested web dashboard modules without content management', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($coach);

    expect($coach->permissionNames())
        ->toEqualCanonicalizing(PermissionCatalog::coachBaseline())
        ->not->toContain('announcement.view', 'home_banner.view')
        ->toContain('injury.view', 'injury.update')
        ->and(AgeClassResource::shouldRegisterNavigation())->toBeTrue()
        ->and(StudentResource::shouldRegisterNavigation())->toBeTrue()
        ->and(StudentAttendanceResource::shouldRegisterNavigation())->toBeTrue()
        ->and(StudentLeaveResource::shouldRegisterNavigation())->toBeTrue()
        ->and(SquadResource::shouldRegisterNavigation())->toBeTrue()
        ->and(TrainingPeriodResource::shouldRegisterNavigation())->toBeTrue()
        ->and(ScheduleResource::shouldRegisterNavigation())->toBeTrue()
        ->and(TrainingSessionResource::shouldRegisterNavigation())->toBeTrue()
        ->and(CalendarEventResource::shouldRegisterNavigation())->toBeTrue()
        ->and(InjuryResource::shouldRegisterNavigation())->toBeTrue()
        ->and(InjuryResource::getNavigationGroup())->toBe('Siswa')
        ->and(InjuryResource::getNavigationLabel())->toBe('Riwayat Cidera')
        ->and(AchievementTypeResource::shouldRegisterNavigation())->toBeTrue()
        ->and(PlayerAchievementResource::shouldRegisterNavigation())->toBeTrue()
        ->and(PlayerReportResource::shouldRegisterNavigation())->toBeTrue()
        ->and(AnnouncementResource::shouldRegisterNavigation())->toBeFalse();
});

test('custom employee role can access the shared pwa shell', function (): void {
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $customRole = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'operations_staff',
        'is_system' => false,
    ]);
    $customRole->users()->attach($employeeUser->id);

    $this->withToken($employeeUser->createToken('test')->plainTextToken)
        ->getJson('/api/v1/pwa/me')
        ->assertOk()
        ->assertJsonPath('data.actor_contexts.0', 'employee');
});
