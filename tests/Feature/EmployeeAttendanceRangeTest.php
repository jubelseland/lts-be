<?php

use App\Exports\EmployeeAttendanceExport;
use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Filament\App\Resources\EmployeeAttendances\Pages\ManageEmployeeAttendances;
use App\Filament\App\Widgets\EmployeeAttendanceSummaryStats;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\ImageStorage;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

test('employee attendance table filters by an inclusive date range', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $included = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-10',
    ]);
    $excluded = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-11',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->set('tableFilters', [
            'date_range' => [
                'date_from' => '2026-09-10',
                'date_until' => '2026-09-10',
            ],
        ])
        ->assertTableFilterExists('date_range')
        ->assertSee('ssb-attendance-info-action', false)
        ->assertDontSee('fi-ta-header-description', false)
        ->assertCanSeeTableRecords([$included])
        ->assertCanNotSeeTableRecords([$excluded]);

    expect($component->instance()->getTable()->getToolbarActions()[0]->getTooltip())
        ->toContain('filter tanggal 10/09/2026 s/d 10/09/2026');

    expect($component->instance()->getTable()->getFiltersFormWidth())
        ->toBe(Width::Medium)
        ->and($component->instance()->getTable()->getFilters()['date_range']->getColumns())
        ->toBe(2);
});

test('employee attendance table filters by type and status', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $officialEntry = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-10',
        'status' => 'present',
    ]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $period = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-15',
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $period->id,
        'coach_profile_id' => $coach->id,
        'session_date' => '2026-09-10',
    ]);
    $coachEntry = CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
        'status' => 'late',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->assertTableFilterExists('attendance_source')
        ->assertTableFilterExists('status')
        ->filterTable('attendance_source', 'coach')
        ->filterTable('status', 'late')
        ->assertCanSeeTableRecords([$coachEntry])
        ->assertCanNotSeeTableRecords([$officialEntry]);
});

test('employee attendance table translates statuses and shows the latest attendance first', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $older = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-10',
        'created_at' => '2026-09-10 08:00:00',
        'status' => 'present',
    ]);
    $newer = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-11',
        'created_at' => '2026-09-11 08:00:00',
        'status' => 'late',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->assertCanSeeTableRecords([$newer, $older])
        ->assertSee('Hadir')
        ->assertSee('Terlambat');

    $statusColumn = $component->instance()->getTable()->getColumn('status');

    expect($component->instance()->getTableRecords()->pluck('id')->all())
        ->toBe([$newer->id, $older->id])
        ->and($component->instance()->getTable()->getDefaultGroup()?->getId())->toBe('employee.full_name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeTrue()
        ->and($statusColumn->getColor('present'))->toBe('success')
        ->and($statusColumn->getColor('late'))->toBe('warning')
        ->and(EmployeeAttendanceResource::statusOptions())->toMatchArray([
            'present' => 'Hadir',
            'late' => 'Terlambat',
            'absent' => 'Tidak hadir',
            'excused' => 'Izin',
        ]);
});

test('employee attendance table eager loads employee names', function (): void {
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Official Tanpa N Plus Satu',
    ]);
    $entry = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);

    Model::preventLazyLoading();

    try {
        $record = EmployeeAttendanceResource::getEloquentQuery()
            ->whereKey($entry->id)
            ->firstOrFail();
        $employeeName = $record->employee->full_name;
    } finally {
        Model::preventLazyLoading(false);
    }

    expect($employeeName)->toBe('Official Tanpa N Plus Satu');
});

test('employee attendance table uses the active period and shows period attendance percentages in groups', function (): void {
    TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->update(['is_active' => false]);
    $activePeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-14',
        'end_date' => '2026-09-15',
    ]);

    $official = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Official Periode Aktif',
    ]);
    $officialEntry = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $official->id,
        'attendance_date' => '2026-09-14',
        'created_at' => '2026-09-14 08:00:00',
        'status' => 'present',
    ]);
    $officialSecondEntry = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $official->id,
        'attendance_date' => '2026-09-15',
        'created_at' => '2026-09-14 09:00:00',
        'status' => 'absent',
    ]);
    $latestOfficial = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Official Terbaru',
    ]);
    $latestOfficialEntry = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $latestOfficial->id,
        'attendance_date' => '2026-09-15',
        'created_at' => '2026-09-15 12:00:00',
        'status' => 'present',
    ]);
    $outsidePeriod = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $official->id,
        'attendance_date' => '2026-09-16',
    ]);

    $coachEmployee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Pelatih Periode Aktif',
    ]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coachEmployee->id,
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'coach_profile_id' => $coach->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-14',
    ]);
    $secondSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'coach_profile_id' => $coach->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-15',
    ]);
    $coachEntry = CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
        'created_at' => '2026-09-14 08:00:00',
        'status' => 'present',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class);

    $component
        ->assertTableFilterExists('training_period_id')
        ->assertSee('ssb-attendance-info-action', false)
        ->assertDontSee('fi-ta-header-description', false)
        ->assertCanSeeTableRecords([$officialEntry, $officialSecondEntry, $latestOfficialEntry, $coachEntry])
        ->assertCanNotSeeTableRecords([$outsidePeriod]);

    expect($component->instance()->getTable()->getToolbarActions()[0]->getTooltip())
        ->toContain('Official: (Hadir + Terlambat) / (Hari kerja - Izin resmi) x 100%')
        ->toContain('Periode: Periode Akademik');

    $group = $component->instance()->getTable()->getDefaultGroup();
    $records = $component->instance()->getTableRecords();
    $officialTitle = $group?->getTitle($records->firstWhere('id', $officialEntry->id));
    $coachTitle = $group?->getTitle($records->firstWhere('id', $coachEntry->id));

    expect($records->pluck('id')->first())
        ->toBe($latestOfficialEntry->id)
        ->and($records->pluck('id')->all())
        ->toBe([$latestOfficialEntry->id, $officialSecondEntry->id, $officialEntry->id, $coachEntry->id])
        ->and($officialTitle?->toHtml())
        ->toContain('Official Periode Aktif')
        ->not->toContain('<button')
        ->and($coachTitle?->toHtml())
        ->toContain('Pelatih Periode Aktif')
        ->not->toContain('<button')
        ->and($group?->getDescription($records->firstWhere('id', $officialEntry->id), $officialTitle)?->toHtml())
        ->toContain('Persentase: 50.0%')
        ->toContain('<button')
        ->and($secondSession->exists)->toBeTrue();

    $component
        ->mountAction('attendanceSummary', [
            'employee_id' => $official->id,
            'attendance_source' => 'employee',
            'person_name' => $official->full_name,
        ])
        ->assertActionMounted('attendanceSummary')
        ->assertMountedActionModalSee([
            'Detail absensi - Official Periode Aktif',
            'Persentase kehadiran',
            'Periode: 14/09/2026 s/d 15/09/2026',
        ]);

    $descriptionComponent = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->assertSee('ssb-attendance-info-action', false)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $activePeriod->id],
            'date_range' => ['date_from' => '2026-09-14', 'date_until' => '2026-09-14'],
        ]);

    expect($descriptionComponent->instance()->getTable()->getToolbarActions()[0]->getTooltip())
        ->toContain("Periode: {$activePeriod->name} (14/09/2026 s/d 15/09/2026); filter tanggal 14/09/2026 s/d 14/09/2026");
});

test('employee attendance table includes official and coach api entries', function (): void {
    $official = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Official API',
    ]);
    $officialEntry = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $official->id,
        'attendance_date' => '2026-09-10',
    ]);
    $coachEmployee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'full_name' => 'Pelatih API',
    ]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coachEmployee->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'session_date' => '2026-09-10',
    ]);
    $coachEntry = CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->assertCanSeeTableRecords([$officialEntry, $coachEntry])
        ->assertSee('Official API')
        ->assertSee('Pelatih API');

    expect($component->instance()->getTableRecords()->pluck('record_type')->all())
        ->toContain('Official', 'Pelatih');
});

test('admin correction updates the source record for a coach entry', function (): void {
    $coachEmployee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coachEmployee->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'session_date' => '2026-09-10',
    ]);
    $coachEntry = CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
        'status' => 'present',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->assertTableActionVisible('override', $coachEntry)
        ->callAction(TestAction::make('override')->table($coachEntry), [
            'status' => 'late',
            'notes' => 'Koreksi admin',
        ])
        ->assertNotified();

    expect($coachEntry->refresh()->only(['status', 'notes']))
        ->toBe(['status' => 'late', 'notes' => 'Koreksi admin']);
});

test('attendance correction and selfie actions use icons and open the s3 image in a new tab', function (): void {
    Storage::fake('s3');
    $selfiePath = 'attendance/selfies/check-in.webp';
    Storage::disk('s3')->put($selfiePath, 'fake selfie');
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $entry = EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'check_in_selfie_path' => $selfiePath,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->assertTableActionHasIcon('override', Heroicon::OutlinedPencilSquare, $entry)
        ->assertTableActionHasIcon('viewSelfie', Heroicon::OutlinedEye, $entry)
        ->assertTableActionShouldOpenUrlInNewTab('viewSelfie', $entry)
        ->assertTableActionHasUrl('viewSelfie', ImageStorage::temporaryUrl($selfiePath), $entry);
});

test('employee attendance summary follows the selected date range for official and coach entries', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-10',
        'status' => 'present',
    ]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-11',
        'status' => 'late',
    ]);
    $coachEmployee = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coachEmployee->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'session_date' => '2026-09-10',
    ]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
        'status' => 'late',
    ]);

    $widget = new EmployeeAttendanceSummaryStats;
    $widget->tableFilters = [
        'date_range' => [
            'date_from' => '2026-09-10',
            'date_until' => '2026-09-10',
        ],
    ];
    $summaryQueryCount = 0;
    $summarySql = null;
    DB::listen(function (QueryExecuted $query) use (&$summaryQueryCount, &$summarySql): void {
        if (str_contains(strtolower($query->sql), 'as total') && str_contains($query->sql, 'employee_attendance_entries')) {
            $summaryQueryCount++;
            $summarySql = strtolower($query->sql);
        }
    });
    $summary = (new ReflectionMethod(EmployeeAttendanceSummaryStats::class, 'getViewData'))->invoke($widget);

    expect($summary['cards'][0]['value'])->toBe('2')
        ->and($summary['cards'][1]['value'])->toBe('1')
        ->and($summary['cards'][2]['value'])->toBe('1')
        ->and($summary['cards'][3]['value'])->toBe('2')
        ->and($summary['cards'][0]['description'])->toContain('10/09/2026')
        ->and($summaryQueryCount)->toBe(1)
        ->and($summarySql)->not->toContain('order by');
});

test('employee attendance export receives and applies the selected date range', function (): void {
    $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'full_name' => 'Official Dalam Range']);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-10',
    ]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-11',
    ]);
    $coachEmployee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'full_name' => 'Pelatih Dalam Range']);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coachEmployee->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'session_date' => '2026-09-10',
    ]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'coach_profile_id' => $coach->id,
    ]);

    Excel::fake();

    $this->get(route('employee-attendances.export', [
        'date_from' => '2026-09-10',
        'date_until' => '2026-09-10',
    ]))->assertOk();

    Excel::assertDownloaded('absensi-official-pelatih.xlsx', function (EmployeeAttendanceExport $export): bool {
        $rows = $export->collection();
        $names = $rows->pluck(1);

        return $rows->count() === 2
            && $names->contains('Official Dalam Range')
            && $names->contains('Pelatih Dalam Range');
    });
});

test('employee attendance export applies the active table filters', function (): void {
    TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->update(['is_active' => false]);
    $selectedPeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-15',
    ]);
    $otherPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-15',
    ]);
    $coachRole = Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'pelatih')
        ->firstOrFail();
    $coachUser = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachUser->roles()->attach($coachRole->id);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $coachUser->id,
        'full_name' => 'Pelatih Filter Aktif',
    ]);
    $coach = CoachProfile::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
    ]);
    $selectedSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'coach_profile_id' => $coach->id,
        'session_date' => '2026-09-12',
    ]);
    $otherSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $otherPeriod->id,
        'coach_profile_id' => $coach->id,
        'session_date' => '2026-09-12',
    ]);
    $presentSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'coach_profile_id' => $coach->id,
        'session_date' => '2026-09-12',
    ]);
    $selectedEntry = CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $selectedSession->id,
        'coach_profile_id' => $coach->id,
        'status' => 'late',
    ]);
    $otherPeriodEntry = CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $otherSession->id,
        'coach_profile_id' => $coach->id,
        'status' => 'late',
    ]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $presentSession->id,
        'coach_profile_id' => $coach->id,
        'status' => 'present',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageEmployeeAttendances::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $selectedPeriod->id],
            'date_range' => ['date_from' => '2026-09-12', 'date_until' => '2026-09-12'],
            'attendance_source' => ['value' => 'coach'],
            'status' => ['value' => 'late'],
            'employee_role' => ['value' => $coachRole->id],
        ])
        ->assertCanSeeTableRecords([$selectedEntry])
        ->assertCanNotSeeTableRecords([$otherPeriodEntry]);

    $getExportFilters = new ReflectionMethod(ManageEmployeeAttendances::class, 'getExportFilters');
    $getExportFilters->setAccessible(true);
    $filters = $getExportFilters->invoke($component->instance());

    expect($filters)->toBe([
        'training_period_id' => ['value' => $selectedPeriod->id],
        'date_range' => ['date_from' => '2026-09-12', 'date_until' => '2026-09-12'],
        'attendance_source' => ['value' => 'coach'],
        'status' => ['value' => 'late'],
        'employee_role' => ['value' => $coachRole->id],
    ]);

    Excel::fake();

    $this->get(route('employee-attendances.export', ['filters' => $filters]))->assertOk();

    Excel::assertDownloaded('absensi-official-pelatih.xlsx', function (EmployeeAttendanceExport $export): bool {
        $rows = $export->collection();

        expect($rows)->toHaveCount(1)
            ->and($rows->first()[0])->toBe('Pelatih')
            ->and($rows->first()[3])->toBe('Terlambat');

        return true;
    });
});

test('employee attendance export validates the date range', function (): void {
    $this->get(route('employee-attendances.export', [
        'date_from' => '2026-09-11',
        'date_until' => '2026-09-10',
    ]))->assertRedirect()
        ->assertSessionHasErrors('date_until');
});

test('employee attendance export requires attendance permission', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->actingAs($user)
        ->get(route('employee-attendances.export'))
        ->assertForbidden();
});
