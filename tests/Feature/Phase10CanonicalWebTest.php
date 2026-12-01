<?php

use App\Exceptions\ApiException;
use App\Filament\App\Pages\TenantProfile;
use App\Filament\App\Resources\AgeClasses\AgeClassResource;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Filament\App\Resources\Roles\Pages\ManageRoles;
use App\Filament\App\Resources\Roles\RoleResource;
use App\Filament\App\Resources\Squads\SquadResource;
use App\Filament\App\Resources\Students\Pages\EditStudent;
use App\Filament\App\Resources\Students\Pages\ManageStudents;
use App\Filament\App\Resources\Students\RelationManagers\StudentGuardiansRelationManager;
use App\Filament\App\Resources\Students\StudentResource;
use App\Filament\App\Resources\TrainingSessions\TrainingSessionResource;
use App\Filament\App\Resources\Users\UserResource;
use App\Models\AgeClass;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Injury;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\EmployeeLeaveService;
use App\Services\TrainingSessionService;
use Database\Seeders\PermissionCatalog;
use Filament\Actions\CreateAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\Alignment;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('seeded roles match the canonical Web permission boundaries', function (): void {
    $roles = Role::query()->where('tenant_id', $this->tenant->id)->get()->keyBy('code');

    expect($roles)->toHaveCount(3)
        ->and(Permission::query()->count())->toBe(count(PermissionCatalog::all()))
        ->and($roles['admin']->permissions()->count())->toBe(count(PermissionCatalog::all()))
        ->and($roles['pelatih']->permissions()->pluck('code')->sort()->values()->all())->toBe(collect(PermissionCatalog::coachBaseline())->sort()->values()->all())
        ->and($roles['pelatih']->permissions()->whereIn('permissions.module', ['announcement', 'home_banner', 'notification'])->exists())->toBeFalse()
        ->and($roles['siswa']->permissions()->count())->toBe(0);

    $this->actingAs($this->admin);
    $customRole = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'custom_role',
        'is_system' => false,
    ]);

    expect(RoleResource::canDelete($roles['admin']))->toBeFalse()
        ->and(RoleResource::canDelete($customRole))->toBeTrue()
        ->and(UserResource::canDelete($this->admin))->toBeFalse();

    $regularUser = User::factory()->create(['tenant_id' => $this->tenant->id]);

    expect(UserResource::canDelete($regularUser))->toBeTrue();
});

test('role permission form follows current sidebar labels', function (): void {
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id]);
    $method = new ReflectionMethod(RoleResource::class, 'permissionFormRows');
    $method->setAccessible(true);
    $rows = collect($method->invoke(null, $role));

    expect($rows->pluck('module')->all())
        ->toContain(
            'Dashboard',
            'Data Master',
            'Akun & Akses',
            'Personel',
            'Siswa',
            'Latihan',
            'Kesehatan',
            'Rapor & Prestasi',
            'Keuangan',
            'Toko Merchandise',
            'Manajemen Konten',
            'Turnamen',
        );

    $trainingGroup = $rows->firstWhere('module', 'Latihan');
    $trainingFeatures = collect($trainingGroup['features'] ?? [])->pluck('feature')->all();

    expect($trainingFeatures)
        ->toContain('Manajemen Jadwal', 'Buat Jadwal', 'Periode Akademik', 'Kenaikan Tahunan');

    $healthGroup = $rows->firstWhere('module', 'Kesehatan');
    $healthFeatures = collect($healthGroup['features'] ?? [])->pluck('feature')->all();

    expect($healthFeatures)
        ->toContain('Cedera', 'Mitra Kesehatan', 'Rujukan Cedera');

    $permissionCodes = collect(PermissionCatalog::all())->pluck('code');

    expect($permissionCodes)
        ->not->toContain(
            'role.duplicate',
            'student.account.create',
            'squad.student.transfer',
            'session.attendance.override',
            'student_attendance.export',
            'employee_attendance.export',
            'coach_attendance.export',
            'injury.create',
            'injury.close',
            'finance_bill.generate',
            'finance_payment.reconcile',
            'home_banner.reorder',
        );
});

test('student resource exposes identifiers and keeps scholarships on the student detail', function (): void {
    expect((new Student)->getFillable())
        ->toContain('nik')
        ->toContain('nisn')
        ->not->toContain('player_number')
        ->and(StudentResource::getRelations())
        ->not->toContain('App\\Filament\\App\\Resources\\Students\\RelationManagers\\StudentSquadMembershipsRelationManager')
        ->and(StudentResource::getPages())
        ->toHaveKey('edit')
        ->not->toHaveKey('view')
        ->and(StudentGuardiansRelationManager::getTitle(new Student, EditStudent::class))
        ->toBe('Orang Tua / Wali');
});

test('student table groups by age and colors registration and player statuses', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($this->admin)->test(ManageStudents::class);
    $table = $component->instance()->getTable();

    expect($table->getDefaultGroup()?->getId())->toBe('age')
        ->and($table->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($table->areGroupingSettingsHidden())->toBeTrue()
        ->and($table->getColumn('registration_status')->getColor('accepted'))->toBe('success')
        ->and($table->getColumn('registration_status')->getColor('rejected'))->toBe('danger')
        ->and($table->getColumn('player_status')->getColor('active'))->toBe('success')
        ->and($table->getColumn('player_status')->getColor('inactive'))->toBe('gray');
});

test('role management uses user-friendly labels and shows role user counts', function (): void {
    Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'custom_role',
        'is_system' => false,
    ]);

    $this->actingAs($this->admin)
        ->get('/app/roles')
        ->assertOk()
        ->assertSee('Peran & Izin')
        ->assertSee('Nama')
        ->assertSee('Role')
        ->assertSee('Pengguna')
        ->assertSee('Akses Fitur Dashboard & API')
        ->assertSee('Atur Akses Fitur')
        ->assertSee('Hapus')
        ->assertSee('Tambah Role')
        ->assertDontSee('Jenis Role')
        ->assertDontSee('Is System');
});

test('role permission modal is centered in the application panel', function (): void {
    Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'custom_role',
        'is_system' => false,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $assignPermissionsAction = collect(Livewire::actingAs($this->admin)
        ->test(ManageRoles::class)
        ->instance()
        ->getTable()
        ->getActions())
        ->first(fn (object $action): bool => $action->getName() === 'assignPermissions');

    expect($assignPermissionsAction)
        ->not->toBeNull()
        ->and($assignPermissionsAction->getModalAlignment())->toBe(Alignment::Center)
        ->and($assignPermissionsAction->getModalHeading())->toBe('Atur Akses Modul')
        ->and($assignPermissionsAction->getExtraModalWindowAttributes()['class'])
        ->toContain('ssb-role-permissions-modal');

    $theme = file_get_contents(base_path('resources/css/filament/ssb/theme.css'));

    expect($theme)
        ->toContain('ssb-role-permissions-modal')
        ->toContain('var(--sidebar-width)');
});

test('role code is generated in lowercase with underscores from the role name', function (): void {
    expect(RoleResource::codeFromName('Admin Finance'))->toBe('admin_finance')
        ->and(RoleResource::codeFromName('Operator  Lapangan'))->toBe('operator_lapangan');
});

test('new custom roles receive complete permissions for coach dashboard modules', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageRoles::class)
        ->callAction(CreateAction::class, [
            'name' => 'Operator Siswa',
        ])
        ->assertHasNoFormErrors();

    $role = Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'operator_siswa')
        ->firstOrFail();
    $defaultModulePermissions = Permission::query()
        ->whereIn('module', PermissionCatalog::coachDashboardModules())
        ->pluck('code')
        ->sort()
        ->values()
        ->all();

    expect($role->permissions()->pluck('code')->sort()->values()->all())
        ->toBe($defaultModulePermissions)
        ->and($role->permissions()->where('code', 'student.create')->exists())->toBeTrue()
        ->and($role->permissions()->where('code', 'schedule.create')->exists())->toBeTrue()
        ->and($role->permissions()->where('code', 'injury.update')->exists())->toBeTrue()
        ->and($role->permissions()->where('code', 'announcement.view')->exists())->toBeFalse()
        ->and($role->permissions()->whereIn('permissions.module', ['announcement', 'home_banner'])->exists())->toBeFalse()
        ->and($role->permissions()->where('code', 'employee.view')->exists())->toBeFalse()
        ->and($role->permissions()->where('code', 'tournament.view')->exists())->toBeFalse();
});

test('age and team codes are generated in lowercase with underscores', function (): void {
    expect(AgeClassResource::codeFromName('Under 12'))->toBe('under_12')
        ->and(SquadResource::codeFromName('Kecil Yaa'))->toBe('kecil_yaa')
        ->and(SquadResource::getNavigationLabel())->toBe('Data Tim')
        ->and(SquadResource::getModelLabel())->toBe('Data Tim');
});

test('user management uses clear labels and a single role action', function (): void {
    User::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($this->admin)
        ->get('/app/users')
        ->assertOk()
        ->assertSee('Alamat Email')
        ->assertSee('Peran')
        ->assertSee('Status Akun')
        ->assertSee('Atur Peran')
        ->assertSee('Hapus Pengguna')
        ->assertSee('Username')
        ->assertDontSee('Roles');
});

test('custom Web role visibility is permission-driven and tenant-isolated', function (): void {
    $customUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $customUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false, 'code' => 'age_class_operator']);
    $customRole->permissions()->attach(Permission::query()->where('code', 'age_class.view')->value('id'));
    $customRole->users()->attach($customUser->id);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $otherAgeClass = AgeClass::factory()->create();

    $this->actingAs($customUser)
        ->get('/app/age-classes')
        ->assertOk();

    expect(AgeClassResource::canViewAny())->toBeTrue()
        ->and(AgeClassResource::canView($ageClass))->toBeTrue()
        ->and(AgeClassResource::canView($otherAgeClass))->toBeFalse();

    $customUser->forgetPermissionCache();
    expect(AgeClassResource::getEloquentQuery()->pluck('id')->all())->toBe([$ageClass->id]);

    $this->actingAs($customUser)
        ->get('/app/squads')
        ->assertForbidden();

    $this->actingAs($customUser)
        ->get('/app/dashboard')
        ->assertForbidden();
});

test('tenant profile visibility accepts canonical view permissions', function (): void {
    $customUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $customUser->id]);
    $customRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false, 'code' => 'profile_viewer']);
    $customRole->permissions()->attach(Permission::query()->where('code', 'tenant.profile.view')->value('id'));
    $customRole->users()->attach($customUser->id);

    $this->actingAs($customUser)
        ->get('/app/profile')
        ->assertOk();

    expect(TenantProfile::canView($this->tenant))->toBeTrue();
});

test('coach Web query is restricted to assigned squad context', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $assignedSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $unassignedSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'squad_id' => $assignedSquad->id,
        'is_active' => true,
    ]);
    $assignedStudent = Student::factory()->active()->create(['tenant_id' => $this->tenant->id]);
    $unassignedStudent = Student::factory()->active()->create(['tenant_id' => $this->tenant->id]);
    $assignedSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $assignedStudent->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $unassignedSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $unassignedStudent->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $assignedSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $assignedSquad->id,
        'training_period_id' => null,
    ]);
    $unassignedSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $unassignedSquad->id,
        'training_period_id' => null,
    ]);
    $assignedInjury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $assignedStudent->id,
    ]);
    $unassignedInjury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $unassignedStudent->id,
    ]);

    $this->actingAs($coach);

    expect(StudentResource::getEloquentQuery()->pluck('id')->all())->toBe([$assignedStudent->id])
        ->and(TrainingSessionResource::getEloquentQuery()->pluck('id')->all())->toBe([$assignedSession->id])
        ->and(StudentResource::canView($unassignedStudent))->toBeFalse()
        ->and(TrainingSessionResource::canView($unassignedSession))->toBeFalse()
        ->and(SquadResource::canView($assignedSquad))->toBeTrue()
        ->and(SquadResource::canView($unassignedSquad))->toBeFalse()
        ->and(InjuryResource::canView($assignedInjury))->toBeTrue()
        ->and(InjuryResource::canView($unassignedInjury))->toBeFalse();

    $adminCoach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $adminCoach->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));

    $this->actingAs($adminCoach);

    expect(SquadResource::getEloquentQuery()->pluck('id')->all())
        ->toEqualCanonicalizing([$assignedSquad->id, $unassignedSquad->id]);
});

test('training session Web service exposes canonical snapshot mutations and rejects invalid owner', function (): void {
    $service = app(TrainingSessionService::class);
    $period = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => now()->subMonth()->toDateString(),
        'end_date' => now()->addMonths(4)->toDateString(),
    ]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);

    expect(fn (): TrainingSession => $service->create($this->admin, [
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'tournament_team_id' => $squad->id,
        'session_date' => now()->addDay()->toDateString(),
        'start_time' => '16:00',
        'end_time' => '18:00',
    ]))->toThrow(ApiException::class);

    $session = $service->create($this->admin, [
        'training_period_id' => $period->id,
        'squad_id' => $squad->id,
        'session_date' => now()->addDay()->toDateString(),
        'start_time' => '16:00',
        'end_time' => '18:00',
        'location' => 'Lapangan utama',
    ]);
    $rescheduled = $service->reschedule($this->admin, $session, [
        'session_date' => now()->addDays(2)->toDateString(),
        'start_time' => '17:00',
        'end_time' => '19:00',
    ]);
    $service->openAttendance($this->admin, $rescheduled);

    expect($rescheduled->refresh()->session_date->toDateString())->toBe(now()->addDays(2)->toDateString())
        ->and($rescheduled->refresh()->attendance_opened_at)->not->toBeNull();
});

test('employee leave Web creation is constrained to the signed-in employee', function (): void {
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'user_id' => $employeeUser->id]);
    $otherEmployee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false, 'code' => 'employee_operator']);
    $role->permissions()->attach(Permission::query()->whereIn('code', ['employee_leave.view', 'employee_leave.create'])->pluck('id'));
    $role->users()->attach($employeeUser->id);

    $leave = app(EmployeeLeaveService::class)->createForWeb($employeeUser, [
        'employee_id' => $otherEmployee->id,
        'start_date' => now()->addDay()->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
        'reason' => 'Keperluan keluarga',
    ]);

    $this->actingAs($employeeUser);

    expect($leave)->toBeInstanceOf(EmployeeLeaveRequest::class)
        ->and($leave->employee_id)->toBe($employee->id)
        ->and(EmployeeLeaveResource::getEloquentQuery()->pluck('id')->all())->toBe([$leave->id]);
});
