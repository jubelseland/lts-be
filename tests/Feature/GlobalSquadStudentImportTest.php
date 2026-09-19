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

test('global team import accepts nisn or account email and assigns multiple teams', function (): void {
    $age12 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 12, 'code' => 'u_12_global', 'name' => 'Under 12']);
    $age13 = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'age' => 13, 'code' => 'u_13_global', 'name' => 'Under 13']);
    $team12 = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age12->id, 'code' => 'tim_u12_global']);
    $team13 = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $age13->id, 'code' => 'tim_u13_global']);
    $studentByNisn = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'nisn' => '9000000001',
        'birth_date' => now()->subYears(12)->subDay()->toDateString(),
    ]);
    $account = User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'student.global@example.com']);
    $studentByEmail = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $account->id,
        'birth_date' => now()->subYears(13)->subDay()->toDateString(),
    ]);
    $export = new class($studentByNisn, $studentByEmail) implements FromArray, WithHeadings
    {
        public function __construct(private readonly Student $studentByNisn, private readonly Student $studentByEmail) {}

        public function array(): array
        {
            return [
                ['tim_u12_global', $this->studentByNisn->nisn, null, '2026-09-03', 'Identifikasi NISN'],
                ['tim_u13_global', null, $this->studentByEmail->user->email, '2026-09-03', 'Identifikasi email'],
            ];
        }

        public function headings(): array
        {
            return ['kode_tim *', 'nisn_siswa', 'email_akun', 'tanggal_mulai', 'catatan'];
        }
    };
    $file = UploadedFile::fake()->createWithContent('siswa-tim-global.xlsx', Excel::raw($export, ExcelFormat::XLSX));
    $import = new GlobalSquadStudentImport($this->admin);

    Excel::import($import, $file);

    expect($import->importedRows())->toBe(2)
        ->and($team12->memberships()->where('status', 'active')->where('student_id', $studentByNisn->id)->exists())->toBeTrue()
        ->and($team13->memberships()->where('status', 'active')->where('student_id', $studentByEmail->id)->exists())->toBeTrue();
});

test('global team import template is one reusable workbook with examples and instructions', function (): void {
    $sheets = (new GlobalSquadStudentImportTemplateExport)->sheets();

    expect($sheets)->toHaveCount(3)
        ->and($sheets[0]->headings())->toContain('kode_tim *', 'nisn_siswa', 'email_akun')
        ->and($sheets[1]->array())->toHaveCount(3)
        ->and($sheets[2]->array())->toContain(['kode_tim *', 'Wajib', 'Harus sama dengan kode Tim yang sudah terdaftar. Satu file dapat berisi banyak Tim.']);
});

test('global team import template can be downloaded by an authorized tenant user', function (): void {
    $this->actingAs($this->admin)
        ->get(route('teams.students.global-import-template'))
        ->assertOk()
        ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
});
