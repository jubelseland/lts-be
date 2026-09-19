<?php

use App\Actions\Employee\CreateEmployeeWithAccount;
use App\Exports\EmployeeExport;
use App\Exports\EmployeeImportTemplateExport;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Filament\App\Resources\Employees\Pages\EditEmployee;
use App\Filament\App\Resources\Roles\RoleResource;
use App\Imports\EmployeeImport;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EmployeeNumberService;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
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
        ->and($employee->employee_number)->toMatch('/^operator_keuangan_\d{6}$/')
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
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_number' => 'ADMINISTRASI-007',
    ]);
    Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_number' => 'ADMINISTRASI-100',
    ]);

    $generatedNumber = app(EmployeeNumberService::class)->nextNumber((string) $this->tenant->id, 'official');

    expect($generatedNumber)->toMatch('/^official_\d{6}$/');

    $employee = app(CreateEmployeeWithAccount::class)($this->admin, [
        'full_name' => 'Nomor Otomatis',
        'role_name' => 'Administrasi',
        'employment_status' => 'active',
        'account_mode' => 'create',
        'account_email' => 'nomor.otomatis@example.com',
        'account_password' => 'password123',
    ]);

    expect($employee->employee_number)->toMatch('/^administrasi_\d{6}$/');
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

test('editing an admin employee hides the role field and preserves the admin role', function (): void {
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(EditEmployee::class, ['record' => $employee->id])
        ->assertFormSet(['user_id' => $this->admin->id])
        ->assertFormFieldHidden('role_id')
        ->fillForm(['full_name' => 'Admin Diperbarui'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($employee->refresh()->full_name)->toBe('Admin Diperbarui')
        ->and($this->admin->refresh()->roleNames())->toBe(['admin']);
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
            'birth_place' => 'Surabaya',
            'gender' => 'Laki-laki',
        ])
        ->assertOk()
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

    expect($employee->refresh()->birth_place)->toBe('Surabaya')
        ->and($employee->gender)->toBe('laki-laki');
});

test('personnel exports bind formula-looking values as plain text', function (): void {
    $spreadsheet = new Spreadsheet;
    $cell = $spreadsheet->getActiveSheet()->getCell('A1');

    (new EmployeeExport($this->admin))->bindValue($cell, '=HYPERLINK("https://example.com")');

    expect($cell->getDataType())->toBe(DataType::TYPE_STRING)
        ->and($cell->getValue())->toBe('=HYPERLINK("https://example.com")');
});

test('employee import creates a custom role, account, and employee', function (): void {
    $export = new class implements FromArray, WithHeadings
    {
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
                '081234567890',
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
