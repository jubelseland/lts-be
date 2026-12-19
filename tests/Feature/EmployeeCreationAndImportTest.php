<?php

use App\Actions\Employee\CreateEmployeeWithAccount;
use App\Exports\EmployeeExport;
use App\Exports\EmployeeImportTemplateExport;
use App\Filament\App\Resources\Coaches\CoachResource;
use App\Filament\App\Resources\Coaches\Pages\ManageCoaches;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Filament\App\Resources\Employees\Pages\EditEmployee;
use App\Filament\App\Resources\Employees\Pages\ManageEmployees;
use App\Filament\App\Resources\Roles\RoleResource;
use App\Imports\EmployeeImport;
use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EmployeeNumberService;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Validators\ValidationException as ExcelValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
});

test('creating an employee creates an account and a custom role', function (): void {
    $this->tenant->update(['name' => 'Bina Banua']);

    $employee = app(CreateEmployeeWithAccount::class)($this->admin, [
        'full_name' => 'Sari Keuangan',
        'employee_number' => 'EMP-100',
        'role_name' => 'Operator Keuangan',
        'employment_status' => 'active',
        'account_mode' => 'create',
        'account_email' => ' Sari@Example.COM ',
        'account_password' => 'password123',
    ]);

    expect($employee->user)->not->toBeNull()
        ->and($employee->user->email)->toBe('sari@example.com')
        ->and($employee->user->hasRole('operator_keuangan'))->toBeTrue()
        ->and($employee->employee_number)->toMatch('/^operator_keuangan_66\d{4}$/')
        ->and(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'operator_keuangan')->value('is_system'))->toBeFalse();

    $role = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'operator_keuangan')->firstOrFail();
    $defaultPermissionCodes = Permission::query()->whereIn('id', RoleResource::defaultPermissionIds())->pluck('code')->all();

    expect($role->permissions()->pluck('code')->all())->toEqualCanonicalizing($defaultPermissionCodes);

    $this->postJson('/api/v1/auth/login', [
        'login' => 'SARI@EXAMPLE.COM',
        'password' => 'password123',
    ])->assertOk()
        ->assertJsonPath('data.user.email', 'sari@example.com')
        ->assertJsonPath('data.active_actor', 'employee');
});

test('employee numbers are generated from the role with a random six-digit suffix', function (): void {
    $this->tenant->update(['name' => 'Bina Banua']);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_number' => 'ADMINISTRASI-007',
    ]);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_number' => 'ADMINISTRASI-100',
    ]);

    $generatedNumber = app(EmployeeNumberService::class)->nextNumber((string) $this->tenant->id, 'official');

    expect($generatedNumber)->toMatch('/^official_66\d{4}$/');

    $employee = app(CreateEmployeeWithAccount::class)($this->admin, [
        'full_name' => 'Nomor Otomatis',
        'role_name' => 'Administrasi',
        'employment_status' => 'active',
        'account_mode' => 'create',
        'account_email' => 'nomor.otomatis@example.com',
        'account_password' => 'password123',
    ]);

    expect($employee->employee_number)->toMatch('/^administrasi_66\d{4}$/');
});

test('employee table shows the newest employees first', function (): void {
    $older = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_at' => '2026-09-10 08:00:00',
    ]);
    $newer = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'created_at' => '2026-09-11 08:00:00',
    ]);

    expect(EmployeeResource::getEloquentQuery()->whereKey([$newer->id, $older->id])->pluck('id')->all())
        ->toBe([$newer->id, $older->id]);
});

test('employee table filters by status role gender and religion', function (): void {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $adminRole = Role::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Admin',
    ]);
    $admin->roles()->attach($adminRole->id);
    $coachRole = Role::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'pelatih',
        'name' => 'Pelatih',
    ]);
    $staffRole = Role::factory()->create([
        'tenant_id' => $tenant->id,
        'code' => 'staff',
        'name' => 'Staff',
    ]);
    $coachUser = User::factory()->create(['tenant_id' => $tenant->id]);
    $coachUser->roles()->attach($coachRole->id);
    $staffUser = User::factory()->create(['tenant_id' => $tenant->id]);
    $staffUser->roles()->attach($staffRole->id);
    $coach = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $coachUser->id,
        'is_active' => true,
        'gender' => 'laki-laki',
        'religion' => 'islam',
    ]);
    $inactive = Employee::factory()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $staffUser->id,
        'is_active' => false,
        'employment_status' => 'inactive',
        'gender' => 'perempuan',
        'religion' => 'kristen',
    ]);
    $unassigned = Employee::factory()->create(['tenant_id' => $tenant->id]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $statusTable = Livewire::actingAs($admin)
        ->test(ManageEmployees::class)
        ->assertTableFilterExists('status')
        ->assertTableFilterExists('employee_role')
        ->assertTableFilterExists('gender')
        ->assertTableFilterExists('religion')
        ->filterTable('status', 'inactive');
    $statusIds = $statusTable->instance()->getFilteredTableQuery()->pluck('employees.id')->all();
    expect($statusIds)->toContain($inactive->id)
        ->not->toContain($coach->id)
        ->not->toContain($unassigned->id);

    $coachRoleTable = Livewire::actingAs($admin)
        ->test(ManageEmployees::class)
        ->filterTable('employee_role', $coachRole->id);
    $coachRoleIds = $coachRoleTable->instance()->getFilteredTableQuery()->pluck('employees.id')->all();
    expect($coachRoleIds)->toContain($coach->id)
        ->not->toContain($inactive->id)
        ->not->toContain($unassigned->id);

    $unassignedRoleTable = Livewire::actingAs($admin)
        ->test(ManageEmployees::class)
        ->filterTable('employee_role', '__unassigned__');
    $unassignedRoleIds = $unassignedRoleTable->instance()->getFilteredTableQuery()->pluck('employees.id')->all();
    expect($unassignedRoleIds)->toContain($unassigned->id)
        ->not->toContain($coach->id)
        ->not->toContain($inactive->id);

    $personalDataTable = Livewire::actingAs($admin)
        ->test(ManageEmployees::class)
        ->filterTable('gender', 'perempuan')
        ->filterTable('religion', 'kristen');
    $personalDataIds = $personalDataTable->instance()->getFilteredTableQuery()->pluck('employees.id')->all();
    expect($personalDataIds)->toBe([$inactive->id]);

    $exportedNames = (new EmployeeExport($admin, [
        'status' => ['value' => 'inactive'],
        'employee_role' => ['value' => $staffRole->id],
        'gender' => ['value' => 'perempuan'],
        'religion' => ['value' => 'kristen'],
    ]))->collection()->pluck(0)->all();
    expect($exportedNames)->toBe([$inactive->full_name]);

    Excel::fake();
    $this->get(route('employees.export', [
        'filters' => [
            'status' => ['value' => 'inactive'],
            'employee_role' => ['value' => $staffRole->id],
            'gender' => ['value' => 'perempuan'],
            'religion' => ['value' => 'kristen'],
        ],
    ]))->assertOk();
    Excel::assertDownloaded('data-employee.xlsx', fn (EmployeeExport $export): bool => $export->collection()->pluck(0)->all() === [$inactive->full_name]);

    $groupedTable = Livewire::actingAs($admin)->test(ManageEmployees::class);
    expect($groupedTable->instance()->getTable()->getDefaultGroup()?->getId())
        ->toBe('employee_role_group')
        ->and($groupedTable->instance()->getAllTableRecordsCount())
        ->toBe(3);

    $getExportFilters = new ReflectionMethod(ManageEmployees::class, 'getExportFilters');
    $getExportFilters->setAccessible(true);
    $statusFilters = $getExportFilters->invoke($statusTable->instance());
    expect($statusFilters)->toBe(['status' => ['value' => 'inactive']]);
});

test('employee list supports bulk status changes and skips related records during deletion', function (): void {
    $employees = Employee::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => true,
        'employment_status' => 'active',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageEmployees::class)
        ->assertTableBulkActionExists('activateEmployees')
        ->assertTableBulkActionExists('deactivateEmployees')
        ->assertTableBulkActionExists('deleteEmployees')
        ->callTableBulkAction('deactivateEmployees', $employees)
        ->assertNotified();

    expect(Employee::query()->whereKey($employees->pluck('id'))->pluck('is_active')->unique()->all())
        ->toEqual([false])
        ->and(Employee::query()->whereKey($employees->pluck('id'))->pluck('employment_status')->unique()->all())
        ->toEqual(['inactive']);

    $blocked = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $free = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $currentUserEmployee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
    ]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $blocked->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageEmployees::class)
        ->callTableBulkAction('deleteEmployees', collect([$blocked, $free, $currentUserEmployee]))
        ->assertNotified('Menghapus 1 dari 3 Official/Pelatih');

    expect(Employee::query()->whereKey($blocked->id)->exists())->toBeTrue()
        ->and(Employee::query()->whereKey($currentUserEmployee->id)->exists())->toBeTrue()
        ->and(Employee::query()->whereKey($free->id)->exists())->toBeFalse();
});

test('employee table eager loads roles and deletion counters', function (): void {
    $officialRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->firstOrFail();
    $coachRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();

    $officialUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $officialUser->roles()->attach($officialRole);
    $official = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $officialUser->id,
    ]);

    $coachUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachUser->roles()->attach($coachRole);
    $coach = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $coachUser->id,
    ]);
    CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coach->id,
    ]);

    Model::preventLazyLoading();

    try {
        $records = EmployeeResource::getEloquentQuery()
            ->whereKey([$official->id, $coach->id])
            ->get();

        foreach ($records as $record) {
            $record->user?->roles->pluck('name')->all();
            $record->hasRelatedRecords();
        }
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($records->firstWhere('id', $official->id)->user->roles->pluck('name')->all())
        ->toContain($officialRole->name)
        ->and($records->firstWhere('id', $coach->id)->coachProfile)->not->toBeNull();
});

test('coach table eager loads employee and squad data', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Model::preventLazyLoading();

    try {
        $component = Livewire::actingAs($this->admin)
            ->test(ManageCoaches::class)
            ->assertCanSeeTableRecords([$coach]);
        $record = $component->instance()->getTableRecords()->firstWhere('id', $coach->id);
        $employeeName = $record->employee->full_name;
        $squadNames = $record->squads->pluck('name')->all();
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($employeeName)->toBe($employee->full_name)
        ->and($squadNames)->toBeArray()
        ->and(CoachResource::getNavigationLabel())->toBe('List Pelatih');
});

test('creating an employee with the pelatih role supports coach profiles', function (): void {
    $role = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();

    $employee = app(CreateEmployeeWithAccount::class)($this->admin, [
        'full_name' => 'Budi Pelatih',
        'role_id' => $role->id,
        'employment_status' => 'active',
        'account_mode' => 'create',
        'account_email' => 'budi@example.com',
        'account_password' => 'password123',
    ]);

    expect($employee->user->hasRole('pelatih'))->toBeTrue();

    $this->postJson('/api/v1/auth/login', [
        'login' => 'budi@example.com',
        'password' => 'password123',
    ])->assertOk()
        ->assertJsonPath('data.user.email', 'budi@example.com')
        ->assertJsonPath('data.active_actor', 'coach');
});

test('creating an employee can assign the admin role', function (): void {
    $adminRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->firstOrFail();

    $employee = app(CreateEmployeeWithAccount::class)($this->admin, [
        'full_name' => 'Admin Official',
        'role_id' => $adminRole->id,
        'employment_status' => 'active',
        'account_mode' => 'create',
        'account_email' => 'admin.official@example.com',
        'account_password' => 'password123',
    ]);

    expect($employee->user->hasRole('admin'))->toBeTrue()
        ->and($employee->user->roleNames())->toBe(['admin']);
});

test('employee role creation rejects a duplicate role in the current tenant', function (): void {
    Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Operator Lapangan',
        'code' => 'operator_lapangan',
        'is_system' => false,
    ]);

    $createOptionUsing = EmployeeResource::roleField()->getCreateOptionUsing();

    expect($createOptionUsing)->not->toBeNull()
        ->and(fn (): mixed => $createOptionUsing(['name' => 'Operator Lapangan']))
        ->toThrow(ValidationException::class, 'Role tersebut sudah ada');
});

test('employee role creation assigns the default permissions', function (): void {
    $createOptionUsing = EmployeeResource::roleField()->getCreateOptionUsing();

    $roleId = $createOptionUsing(['name' => 'Operator Lapangan']);
    $role = Role::query()->findOrFail($roleId);
    $defaultPermissionCodes = Permission::query()->whereIn('id', RoleResource::defaultPermissionIds())->pluck('code')->all();

    expect($role->permissions()->pluck('code')->all())->toEqualCanonicalizing($defaultPermissionCodes);
});

test('creating a pelatih can assign the active team by code', function (): void {
    $role = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'U12']);

    $employee = app(CreateEmployeeWithAccount::class)($this->admin, [
        'full_name' => 'Pelatih U12',
        'role_id' => $role->id,
        'squad_code' => 'U12',
        'employment_status' => 'active',
        'account_mode' => 'create',
        'account_email' => 'pelatih.u12@example.com',
        'account_password' => 'password123',
    ]);

    expect(CoachSquadAssignment::query()
        ->where('coach_profile_id', $employee->coachProfile->id)
        ->where('squad_id', $squad->id)
        ->where('is_active', true)
        ->exists())->toBeTrue();
});

test('employee creation page is full page and shows account and role setup', function (): void {
    $response = $this->get('/app/employees/create');

    $response->assertOk()
        ->assertSee('Tambah Official')
        ->assertSee('Pilihan akun')
        ->assertSee('Peran Official')
        ->assertSee('Buat akun pengguna baru');
});

test('editing an admin employee shows and preserves the admin role', function (): void {
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
    ]);
    $adminRoleId = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id');
    $oldPasswordHash = auth('web')->hashPasswordForCookie($this->admin->getAuthPassword());
    $this->withSession(['password_hash_web' => $oldPasswordHash]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(EditEmployee::class, ['record' => $employee->id])
        ->assertFormSet([
            'user_id' => $this->admin->id,
            'user_email' => $this->admin->email,
            'user_password' => null,
            'role_id' => $adminRoleId,
        ])
        ->fillForm([
            'full_name' => 'Admin Diperbarui',
            'user_email' => 'admin.updated@example.com',
            'user_password' => 'admin-new-password',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->refresh()->full_name)->toBe('Admin Diperbarui')
        ->and($this->admin->refresh()->email)->toBe('admin.updated@example.com')
        ->and(Hash::check('admin-new-password', $this->admin->refresh()->password))->toBeTrue()
        ->and(session('password_hash_web'))->toBe(auth('web')->hashPasswordForCookie($this->admin->refresh()->getAuthPassword()))
        ->and($this->admin->refresh()->roleNames())->toBe(['admin']);

    $this->get('/app/employees/' . $employee->id . '/edit?tenant=' . $this->tenant->id)
        ->assertOk()
        ->assertSee('Ubah Official & Pelatih');

    $this->followingRedirects()->get('/app')->assertOk();
});

test('editing an employee keeps a current account that also has a student profile', function (): void {
    $coachRole = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'pelatih')->firstOrFail();
    $account = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'username' => 'coach.student',
        'email' => 'coach.student@example.com',
    ]);
    $account->roles()->attach([$coachRole->id, Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'siswa')
        ->value('id')]);
    Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $account->id,
    ]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $account->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(EditEmployee::class, ['record' => $employee->id])
        ->assertFormSet([
            'user_id' => $account->id,
            'user_email' => 'coach.student@example.com',
            'user_password' => null,
        ])
        ->assertSee('coach.student')
        ->fillForm([
            'full_name' => 'Pelatih Diperbarui',
            'user_email' => 'coach.student.updated@example.com',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->refresh()->full_name)->toBe('Pelatih Diperbarui')
        ->and($account->fresh()->email)->toBe('coach.student.updated@example.com')
        ->and(Hash::check('password', $account->fresh()->password))->toBeTrue();

    Livewire::actingAs($this->admin)
        ->test(EditEmployee::class, ['record' => $employee->id])
        ->fillForm(['user_password' => 'employee-only-password'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($account->fresh()->email)->toBe('coach.student.updated@example.com')
        ->and(Hash::check('employee-only-password', $account->fresh()->password))->toBeTrue();
});

test('employee import template and export are downloadable', function (): void {
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_place' => 'Jakarta',
        'gender' => 'perempuan',
    ]);

    $this->get(route('employees.import-template'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $this->get(route('employees.export'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $sheets = (new EmployeeImportTemplateExport)->sheets();
    $exportedEmployee = (new EmployeeExport($this->admin))->collection()->first(
        fn (array $row): bool => in_array('Jakarta', $row, true),
    );

    expect($sheets)->toHaveCount(3)
        ->and($sheets[0]->headings())->toContain('nama_lengkap *', 'kode_tim', 'peran *', 'tanggal_lahir', 'tempat_lahir', 'jenis_kelamin', 'email_akun *')
        ->and((new EmployeeExport($this->admin))->headings())->toContain('Kode tim diajar', 'Tempat lahir')
        ->and($exportedEmployee)->not->toBeNull()
        ->and($exportedEmployee)->toContain('Jakarta', 'Perempuan')
        ->and($sheets[1]->array())->toHaveCount(5);

    $import = new EmployeeImport($this->admin);

    expect($import->sheets())->toHaveCount(1)
        ->and($import->sheets()[0])->not->toBe($import);
});

test('employee profile stores Indonesian gender values', function (): void {
    $employeeUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $employeeUser->id,
    ]);
    $role = Role::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'operator_lapangan_gender',
        'is_system' => false,
    ]);
    $role->users()->attach($employeeUser->id);

    $token = $employeeUser->createToken('employee-profile-gender')->plainTextToken;

    $this->withToken($token)
        ->withHeader('X-Active-Actor', 'employee')
        ->patchJson('/api/v1/pwa/employee/me', [
            'email' => 'employee.baru@example.com',
            'birth_date' => '1988-07-15',
            'birth_place' => 'Surabaya',
            'gender' => 'Laki-laki',
        ])
        ->assertOk()
        ->assertJsonPath('data.email', 'employee.baru@example.com')
        ->assertJsonPath('data.birth_date', '1988-07-15')
        ->assertJsonPath('data.birth_place', 'Surabaya')
        ->assertJsonPath('data.gender', 'Laki-laki')
        ->assertJsonPath('data.employment_status', 'Aktif')
        ->assertJsonMissingPath('data.gender_code')
        ->assertJsonMissingPath('data.religion_code')
        ->assertJsonMissingPath('data.employment_status_code');

    $this->withToken($token)
        ->withHeader('X-Active-Actor', 'employee')
        ->getJson('/api/v1/pwa/employee/me')
        ->assertOk()
        ->assertJsonPath('data.birth_place', 'Surabaya')
        ->assertJsonPath('data.gender', 'Laki-laki')
        ->assertJsonMissingPath('data.gender_code')
        ->assertJsonMissingPath('data.religion_code')
        ->assertJsonMissingPath('data.employment_status_code');

    expect($employee->refresh()->birth_date->toDateString())->toBe('1988-07-15')
        ->and($employee->birth_place)->toBe('Surabaya')
        ->and($employee->gender)->toBe('laki-laki')
        ->and($employeeUser->fresh()->email)->toBe('employee.baru@example.com');
});

test('personnel exports bind formula-looking values as plain text', function (): void {
    $spreadsheet = new Spreadsheet;
    $cell = $spreadsheet->getActiveSheet()->getCell('A1');

    (new EmployeeExport($this->admin))->bindValue($cell, '=HYPERLINK("https://example.com")');

    expect($cell->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($cell->getValue())->toBe('=HYPERLINK("https://example.com")');
});

test('employee import creates a custom role, account, and employee', function (): void {
    $phone = '0812' . fake()->unique()->numerify('########');
    $export = new class($phone) implements FromArray, WithHeadings
    {
        public function __construct(private readonly string $phone) {}

        public function array(): array
        {
            return [[
                'Dewi Import',
                'EMP-200',
                null,
                null,
                null,
                'Lisensi Import',
                null,
                'Admin Operasional',
                $this->phone,
                'Jl. SSB',
                '1990-04-15',
                'Jakarta',
                'Perempuan',
                'Islam',
                '2026-09-01',
                'Aktif',
                'Dewi.Import@Example.COM',
                'password123',
            ]];
        }

        public function headings(): array
        {
            return (new EmployeeImportTemplateExport)->sheets()[0]->headings();
        }
    };

    $file = UploadedFile::fake()->createWithContent(
        'employees.xlsx',
        Excel::raw($export, ExcelFormat::XLSX),
    );
    $import = new EmployeeImport($this->admin);

    Excel::import($import, $file);

    $employee = Employee::query()->where('tenant_id', $this->tenant->id)->where('full_name', 'Dewi Import')->firstOrFail();
    $role = Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin_operasional')->firstOrFail();
    $defaultPermissionCodes = Permission::query()->whereIn('id', RoleResource::defaultPermissionIds())->pluck('code')->all();

    expect($import->importedRows())->toBe(1)
        ->and($employee->user->hasRole('admin_operasional'))->toBeTrue()
        ->and($employee->user->email)->toBe('dewi.import@example.com')
        ->and($employee->birth_place)->toBe('Jakarta')
        ->and($employee->gender)->toBe('perempuan')
        ->and($employee->religion)->toBe('islam')
        ->and($employee->employee_number)->toMatch('/^admin_operasional_\d{6}$/')
        ->and($role->permissions()->pluck('code')->all())->toEqualCanonicalizing($defaultPermissionCodes);
});

test('employee import reports duplicate and required fields with clear messages', function (): void {
    $existingUser = User::factory()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'duplicate.employee@example.com',
    ]);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $existingUser->id,
    ]);

    $export = new class implements FromArray, WithHeadings
    {
        public function array(): array
        {
            return [[
                null,
                'EMP-999',
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                null,
                'Aktif',
                'duplicate.employee@example.com',
                'password123',
            ]];
        }

        public function headings(): array
        {
            return (new EmployeeImportTemplateExport)->sheets()[0]->headings();
        }
    };

    $file = UploadedFile::fake()->createWithContent(
        'invalid-employees.xlsx',
        Excel::raw($export, ExcelFormat::XLSX),
    );

    $exception = null;

    try {
        Excel::import(new EmployeeImport($this->admin), $file);
    } catch (ExcelValidationException $validationException) {
        $exception = $validationException;
    }

    $messages = collect($exception?->failures() ?? [])
        ->flatMap(fn ($failure): array => $failure->errors())
        ->all();

    expect($exception)->toBeInstanceOf(ExcelValidationException::class)
        ->and($messages)->toContain(
            'Nama lengkap employee wajib diisi.',
            'Peran employee wajib diisi.',
            'Email akun employee sudah digunakan.',
        );
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
