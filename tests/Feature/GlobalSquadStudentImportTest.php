<?php

use App\Exports\GlobalSquadStudentImportTemplateExport;
use App\Imports\GlobalSquadStudentImport;
use App\Models\AgeClass;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('global team import resolves students by student code and assigns multiple teams', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_global', 'name' => 'Under 12']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_global', 'name' => 'Under 13']);
    $team12 = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id, 'code' => 'tim_u12_global']);
    $team13 = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age13->id, 'code' => 'tim_u13_global']);
    $studentByCode = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);
    $studentOnSecondTeam = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(13)->subDay()->toDateString(),
    ]);
    $export = new class($studentByCode, $studentOnSecondTeam) implements FromArray, WithHeadings
    {
        public function __construct(private readonly Student $studentByCode, private readonly Student $studentOnSecondTeam) {}

        public function array(): array
        {
            return [
                ['tim_u12_global', $this->studentByCode->student_code, '2026-09-03', 'Identifikasi kode siswa'],
                ['tim_u13_global', $this->studentOnSecondTeam->student_code, '2026-09-03', 'Identifikasi kode siswa'],
            ];
        }

        public function headings(): array
        {
            return ['kode_tim *', 'kode_siswa *', 'tanggal_mulai', 'catatan'];
        }
    };
    $file = UploadedFile::fake()->createWithContent('siswa-tim-global.xlsx', Excel::raw($export, ExcelFormat::XLSX));
    $import = new GlobalSquadStudentImport($this->admin);

    Excel::import($import, $file);

    expect($import->importedRows())->toBe(2)
        ->and($team12->memberships()->where('status', 'active')->where('student_id', $studentByCode->id)->exists())->toBeTrue()
        ->and($team13->memberships()->where('status', 'active')->where('student_id', $studentOnSecondTeam->id)->exists())->toBeTrue();
});

test('student code is generated for student accounts and remains stable when a profile changes', function (): void {
    $studentAccount = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentAccount->student()->firstOrFail();
    $studentCode = $student->student_code;
    $normalizedName = Str::upper(Str::ascii($this->tenant->name));
    preg_match('/[A-Z0-9]/', $normalizedName, $matches);
    $expectedPrefix = str_pad((string) ord($matches[0] ?? 'A'), 2, '0', STR_PAD_LEFT);

    $student->update(['name' => 'Nama Siswa Diperbarui']);

    expect($studentCode)
        ->toMatch('/^\d{6}$/')
        ->and(substr($studentCode, 0, 2))->toBe($expectedPrefix)
        ->and($student->refresh()->student_code)->toBe($studentCode);
});

test('global team import rejects a student code from another academy without assigning any rows', function (): void {
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_foreign', 'name' => 'Under 12']);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id, 'code' => 'tim_u12_foreign']);
    $validStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);
    $otherTenant = Tenant::factory()->create();
    $foreignStudent = Student::factory()->create([
        'tenant_id' => $otherTenant->id,
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);
    $export = new class($validStudent, $foreignStudent) implements FromArray, WithHeadings
    {
        public function __construct(private readonly Student $validStudent, private readonly Student $foreignStudent) {}

        public function array(): array
        {
            return [
                ['tim_u12_foreign', $this->validStudent->student_code, null, 'Valid sebelumnya'],
                ['tim_u12_foreign', $this->foreignStudent->student_code, null, 'Kode lintas Akademi'],
            ];
        }

        public function headings(): array
        {
            return ['kode_tim *', 'kode_siswa *', 'tanggal_mulai', 'catatan'];
        }
    };
    $file = UploadedFile::fake()->createWithContent('siswa-tim-foreign.xlsx', Excel::raw($export, ExcelFormat::XLSX));

    try {
        Excel::import(new GlobalSquadStudentImport($this->admin), $file);
        $this->fail('Import seharusnya menolak kode siswa dari Akademi lain.');
    } catch (ValidationException $exception) {
        expect(collect($exception->errors())->flatten()->implode(' '))->toContain('tidak ditemukan pada Akademi ini');
    }

    expect($squad->memberships()->where('status', 'active')->exists())->toBeFalse();
});

test('global team import rejects invalid age or existing team membership atomically', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_atomic', 'name' => 'Under 12']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_atomic', 'name' => 'Under 13']);
    $targetSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id, 'code' => 'tim_u12_atomic']);
    $existingSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id]);
    $validStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);
    $wrongAgeStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(13)->subDay()->toDateString(),
    ]);
    $alreadyAssignedStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);
    $alreadyAssignedStudent->squadMemberships()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $existingSquad->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $export = new class($validStudent, $wrongAgeStudent, $alreadyAssignedStudent) implements FromArray, WithHeadings
    {
        public function __construct(
            private readonly Student $validStudent,
            private readonly Student $wrongAgeStudent,
            private readonly Student $alreadyAssignedStudent,
        ) {}

        public function array(): array
        {
            return [
                ['tim_u12_atomic', $this->validStudent->student_code, null, 'Seharusnya tidak ikut tersimpan'],
                ['tim_u12_atomic', $this->wrongAgeStudent->student_code, null, 'Usia berbeda'],
                ['tim_u12_atomic', $this->alreadyAssignedStudent->student_code, null, 'Sudah memiliki Tim'],
            ];
        }

        public function headings(): array
        {
            return ['kode_tim *', 'kode_siswa *', 'tanggal_mulai', 'catatan'];
        }
    };
    $file = UploadedFile::fake()->createWithContent('siswa-tim-invalid.xlsx', Excel::raw($export, ExcelFormat::XLSX));

    try {
        Excel::import(new GlobalSquadStudentImport($this->admin), $file);
        $this->fail('Import seharusnya menolak siswa yang tidak memenuhi aturan Tim.');
    } catch (ValidationException $exception) {
        $errors = collect($exception->errors())->flatten()->implode(' ');
        expect($errors)
            ->toContain('usia siswa tidak sesuai')
            ->toContain('sudah memiliki Tim aktif');
    }

    expect($targetSquad->memberships()->where('status', 'active')->exists())->toBeFalse();
});

test('global team import template is one reusable workbook with examples and instructions', function (): void {
    $sheets = (new GlobalSquadStudentImportTemplateExport)->sheets();

    expect($sheets)->toHaveCount(3)
        ->and($sheets[0]->headings())->toContain('kode_tim *', 'kode_siswa *')
        ->and($sheets[1]->array())->toHaveCount(3)
        ->and($sheets[2]->array())->toContain(['kode_siswa *', 'Wajib', 'Masukkan kode siswa 6 angka dari Data Siswa. Kode harus berasal dari Akademi yang sama.']);
});

test('global team import template can be downloaded by an authorized tenant user', function (): void {
    $this->actingAs($this->admin)
        ->get(route('teams.students.global-import-template'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});
