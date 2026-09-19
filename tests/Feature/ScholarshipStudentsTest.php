<?php

use App\Exports\ScholarshipStudentExport;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\Tenant;
use App\Models\User;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($this->admin);
});

test('scholarship students sidebar page lists students and exposes scholarship category filter', function (): void {
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beasiswa Prestasi']);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student->student->update(['name' => 'Siswa Beasiswa']);
    StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'scholarship_id' => $scholarship->id,
    ]);

    $this->get('/app/scholarship-students')
        ->assertOk()
        ->assertSee('Siswa Beasiswa')
        ->assertSee('Beasiswa Prestasi')
        ->assertSee('Kategori beasiswa')
        ->assertSee('Export Excel');
});

test('scholarship students page displays unique student and total fixed scholarship summaries', function (): void {
    $scholarships = collect([
        Scholarship::factory()->create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Beasiswa Prestasi',
            'discount_value' => 100000,
        ]),
        Scholarship::factory()->create([
            'tenant_id' => $this->tenant->id,
            'name' => 'Beasiswa Keluarga',
            'discount_value' => 250000,
        ]),
    ]);
    $students = collect([
        User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]),
        User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]),
    ]);

    StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $students[0]->student->id,
        'scholarship_id' => $scholarships[0]->id,
    ]);
    StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $students[0]->student->id,
        'scholarship_id' => $scholarships[1]->id,
    ]);
    StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $students[1]->student->id,
        'scholarship_id' => $scholarships[1]->id,
    ]);

    $this->get('/app/scholarship-students')
        ->assertOk()
        ->assertSee('Jumlah siswa')
        ->assertSee('>2</p>', false)
        ->assertSee('Total nominal beasiswa')
        ->assertSee('Penerima aktif')
        ->assertSee('Kategori beasiswa')
        ->assertSee('Rp600.000');
});

test('scholarship student export applies the selected scholarship period range', function (): void {
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);
    $includedStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Dalam Range']);
    $excludedStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Di Luar Range']);

    StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $includedStudent->id,
        'scholarship_id' => $scholarship->id,
        'starts_on' => '2030-09-01',
        'ends_on' => '2030-09-12',
    ]);
    StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $excludedStudent->id,
        'scholarship_id' => $scholarship->id,
        'starts_on' => '2030-09-21',
        'ends_on' => '2030-09-22',
    ]);

    Excel::fake();

    $this->get(route('scholarship-students.export', [
        'filters' => [
            'date_range' => [
                'date_from' => '2030-09-10',
                'date_until' => '2030-09-20',
            ],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('penerima-beasiswa.xlsx', function (ScholarshipStudentExport $export): bool {
        $rows = $export->collection();

        return $rows->count() === 1
            && $rows->first()[0] === 'Siswa Dalam Range';
    });
});
