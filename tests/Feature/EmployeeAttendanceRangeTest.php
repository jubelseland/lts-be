<?php

use App\Exports\EmployeeAttendanceExport;
use App\Filament\App\Resources\EmployeeAttendances\Pages\ManageEmployeeAttendances;
use App\Filament\App\Widgets\EmployeeAttendanceSummaryStats;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\ImageStorage;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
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
        ->assertSee('employee-attendances/export?date_from=2026-09-10&amp;date_until=2026-09-10', false)
        ->assertCanSeeTableRecords([$included])
        ->assertCanNotSeeTableRecords([$excluded]);

    expect($component->instance()->getTable()->getFiltersFormWidth())
        ->toBe(Width::Medium)
        ->and($component->instance()->getTable()->getFilters()['date_range']->getColumns())
        ->toBe(2);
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
    $summary = (new ReflectionMethod(EmployeeAttendanceSummaryStats::class, 'getViewData'))->invoke($widget);

    expect($summary['cards'][0]['value'])->toBe('2')
        ->and($summary['cards'][1]['value'])->toBe('1')
        ->and($summary['cards'][2]['value'])->toBe('1')
        ->and($summary['cards'][3]['value'])->toBe('2')
        ->and($summary['cards'][0]['description'])->toContain('10/09/2026');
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
