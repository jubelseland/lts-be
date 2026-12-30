<?php

use App\Exports\ScholarshipStudentExport;
use App\Filament\App\Pages\ScholarshipStudents;
use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentScholarship;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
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

test('scholarship students page displays unique student and total bill discount summaries', function (): void {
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

    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);
    foreach ([[$students[0], 350000], [$students[1], 250000]] as [$student, $discount]) {
        FinanceBill::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->student->id,
            'bill_type_id' => $billType->id,
            'original_amount' => 500000,
            'discount_amount' => $discount,
            'amount_due' => 500000 - $discount,
            'status' => 'paid',
        ]);
    }
    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $students[1]->student->id,
        'bill_type_id' => $billType->id,
        'discount_amount' => 999000,
        'status' => 'cancelled',
    ]);

    $this->get('/app/scholarship-students')
        ->assertOk()
        ->assertSee('Jumlah siswa')
        ->assertSee('>2</p>', false)
        ->assertSee('Total potongan tagihan')
        ->assertSee('Penerima aktif')
        ->assertSee('Kategori beasiswa')
        ->assertSee('Rp600.000');
});

test('scholarship students eager load only relationships used by the table', function (): void {
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Eager Load',
    ]);
    $studentScholarship = StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'scholarship_id' => $scholarship->id,
    ]);

    $component = Livewire::actingAs($this->admin)->test(ScholarshipStudents::class);
    $record = $component
        ->instance()
        ->getTableRecords()
        ->firstWhere('id', $studentScholarship->id);

    $columns = array_keys($component->instance()->getTable()->getColumns());

    expect($record)->not->toBeNull()
        ->and($record->relationLoaded('student'))->toBeTrue()
        ->and($record->relationLoaded('scholarship'))->toBeTrue()
        ->and($record->student->getAttributes())->toHaveKeys(['id', 'student_code', 'name', 'nisn', 'nik'])
        ->and($record->scholarship->getAttributes())->toHaveKeys(['id', 'name', 'discount_type', 'discount_value'])
        ->and($component->instance()->getTable()->getColumn('student.student_code')->isToggledHiddenByDefault())->toBeTrue()
        ->and(array_search('student.student_code', $columns, true))->toBe(array_search('student.name', $columns, true) - 1)
        ->and($component->instance()->getTable()->getDefaultGroup()?->getId())->toBe('student.name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeTrue();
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
    $excluded = StudentScholarship::factory()->create([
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

    Excel::assertDownloaded('penerima-beasiswa.xlsx', function (ScholarshipStudentExport $export) use ($includedStudent): bool {
        $rows = $export->collection();

        return $rows->count() === 1
            && $rows->first()[0] === $includedStudent->student_code
            && $rows->first()[1] === 'Siswa Dalam Range';
    });
});

test('scholarship students filter by current age class and squad in the table and export', function (): void {
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'U-15']);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id, 'name' => 'Garuda']);
    $includedStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Penerima Garuda']);
    $excludedStudent = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Penerima Tim Lain']);
    $included = StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $includedStudent->id,
        'scholarship_id' => $scholarship->id,
    ]);
    $excluded = StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $excludedStudent->id,
        'scholarship_id' => $scholarship->id,
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $includedStudent->id,
        'squad_id' => $squad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ScholarshipStudents::class)
        ->assertTableFilterExists('scholarship_id')
        ->assertTableFilterExists('age_class_id')
        ->assertTableFilterExists('squad_id')
        ->filterTable('age_class_id', $ageClass->id)
        ->filterTable('squad_id', $squad->id)
        ->assertCanSeeTableRecords([$included])
        ->assertCanNotSeeTableRecords([$excluded]);

    Excel::fake();

    $this->get(route('scholarship-students.export', [
        'filters' => [
            'age_class_id' => ['value' => $ageClass->id],
            'squad_id' => ['value' => $squad->id],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('penerima-beasiswa.xlsx', function (ScholarshipStudentExport $export) use ($includedStudent): bool {
        $rows = $export->collection();

        return $rows->count() === 1
            && $rows->first()[0] === $includedStudent->student_code
            && $rows->first()[1] === 'Penerima Garuda';
    });
});
