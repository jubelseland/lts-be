<?php

use App\Exports\InjuryExport;
use App\Exports\StudentAttendanceExport;
use App\Exports\StudentLeaveExport;
use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Filament\App\Resources\Injuries\Pages\ManageInjuries;
use App\Filament\App\Resources\Squads\StudentAttendances\Pages\ManageStudentAttendances;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Filament\App\Resources\StudentLeaves\Pages\ManageStudentLeaves;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Models\Injury;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('student operation resources apply date ranges to their table queries', function (): void {
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $insideSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-09-10',
    ]);
    $outsideSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-10-10',
    ]);
    $insideAttendance = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $insideSession->id,
        'student_id' => $student->id,
    ]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $outsideSession->id,
        'student_id' => $student->id,
    ]);
    $insideLeave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'start_date' => '2026-09-09',
        'end_date' => '2026-09-12',
    ]);
    $outsideLeave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'start_date' => '2026-10-09',
        'end_date' => '2026-10-12',
    ]);
    $insideInjury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'created_at' => '2026-09-11 10:00:00',
        'updated_at' => '2026-09-11 10:00:00',
    ]);
    $outsideInjury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'created_at' => '2026-10-11 10:00:00',
        'updated_at' => '2026-10-11 10:00:00',
    ]);

    $attendanceQuery = StudentAttendanceResource::getEloquentQuery();
    $leaveQuery = StudentLeaveResource::getEloquentQuery();
    $injuryQuery = InjuryResource::getEloquentQuery();

    StudentAttendanceResource::applyDateRangeFilter($attendanceQuery, '2026-09-01', '2026-09-30');
    StudentLeaveResource::applyDateRangeFilter($leaveQuery, '2026-09-01', '2026-09-30');
    InjuryResource::applyDateRangeFilter($injuryQuery, '2026-09-01', '2026-09-30');

    expect($attendanceQuery->pluck('id')->all())->toBe([$insideAttendance->id])
        ->and($leaveQuery->pluck('id')->all())->toBe([$insideLeave->id])
        ->and($injuryQuery->pluck('id')->all())->toBe([$insideInjury->id])
        ->and($outsideLeave->exists)->toBeTrue()
        ->and($outsideInjury->exists)->toBeTrue();
});

test('student operation date filters fit the sidebar layout', function (): void {
    foreach ([ManageStudentAttendances::class, ManageStudentLeaves::class, ManageInjuries::class] as $page) {
        $component = Livewire::actingAs($this->admin)
            ->test($page)
            ->assertTableFilterExists('date_range');

        $expectedWidth = $page === ManageStudentAttendances::class ? Width::Medium : Width::Small;
        $expectedColumns = $page === ManageStudentAttendances::class ? 2 : 1;

        expect($component->instance()->getTable()->getFiltersFormWidth())
            ->toBe($expectedWidth)
            ->and($component->instance()->getTable()->getFilters()['date_range']->getColumns())
            ->toBe($expectedColumns);
    }
});

test('student operation exports use the selected date range', function (): void {
    Excel::fake();

    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2026-09-10',
    ]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'student_id' => $student->id,
    ]);
    StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-12',
    ]);
    Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'created_at' => '2026-09-11 10:00:00',
        'updated_at' => '2026-09-11 10:00:00',
    ]);

    $parameters = ['date_from' => '2026-09-01', 'date_until' => '2026-09-30'];

    $this->get(route('student-attendances.export', $parameters))->assertOk();
    $this->get(route('student-leaves.export', $parameters))->assertOk();
    $this->get(route('injuries.export', $parameters))->assertOk();

    Excel::assertDownloaded('absensi-siswa.xlsx', function (StudentAttendanceExport $export): bool {
        return $export->collection()->count() === 1;
    });
    Excel::assertDownloaded('izin-siswa.xlsx', function (StudentLeaveExport $export): bool {
        return $export->collection()->count() === 1;
    });
    Excel::assertDownloaded('cedera-siswa.xlsx', function (InjuryExport $export): bool {
        return $export->collection()->count() === 1;
    });
});

test('summary widgets follow the selected table date range', function (): void {
    $query = http_build_query([
        'filters' => [
            'date_range' => [
                'date_from' => '2026-09-01',
                'date_until' => '2026-09-30',
            ],
        ],
    ]);

    $this->get('/app/student-attendances?' . $query)
        ->assertOk()
        ->assertSee('Catatan periode');
    $this->get('/app/student-leaves?' . $query)
        ->assertOk()
        ->assertSee('Izin dalam periode');
    $this->get('/app/injuries?' . $query)
        ->assertOk()
        ->assertSee('Siswa cedera aktif');
});
