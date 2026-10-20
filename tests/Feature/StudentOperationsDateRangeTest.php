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
use App\Filament\App\Widgets\InjurySummaryStats;
use App\Filament\App\Widgets\StudentAttendanceSummaryStats;
use App\Filament\App\Widgets\StudentLeaveSummaryStats;
use App\Models\AgeClass;
use App\Models\Injury;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\Tournament;
use App\Models\TournamentTeam;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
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

test('student attendance table eager loads its display context and summarizes in one query', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok Usia Absensi',
        'age' => 12,
        'code' => 'u_12_absensi_eager',
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
    ]);
    $students = Student::factory()->count(4)->create(['tenant_id' => $this->tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $students->first()->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => TenantTimezone::todayForUser($this->admin)->toDateString(),
        'status' => TrainingSession::STATUS_SCHEDULED,
    ]);

    foreach (['hadir', 'terlambat', 'izin', 'alpa'] as $index => $status) {
        StudentAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_session_id' => $session->id,
            'student_id' => $students[$index]->id,
            'status' => $status,
        ]);
    }

    $cancelledSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => TenantTimezone::todayForUser($this->admin)->toDateString(),
        'status' => TrainingSession::STATUS_CANCELLED,
        'attendance_closed_at' => now(),
    ]);
    $cancelledEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $cancelledSession->id,
        'student_id' => $students->first()->id,
        'status' => 'hadir',
    ]);

    Model::preventLazyLoading();

    try {
        $records = StudentAttendanceResource::getEloquentQuery()->get();
        $displayRows = $records->map(fn (StudentAttendanceEntry $entry): array => [
            $entry->trainingSession?->status,
            $entry->student?->name,
            $entry->trainingSession?->squad?->ageClass?->name,
        ]);
    } finally {
        Model::preventLazyLoading(false);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    try {
        $stats = (new ReflectionMethod(StudentAttendanceSummaryStats::class, 'getStats'))
            ->invoke(new StudentAttendanceSummaryStats);
        $cards = collect($stats)->keyBy(fn (object $stat): string => $stat->getLabel());
        $summaryQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_contains(strtolower($query['query']), 'count(*) as total'));

        expect($cards->get('Catatan hari ini')->getValue())->toBe('4')
            ->and($cards->get('Hadir')->getValue())->toBe('1')
            ->and($cards->get('Terlambat')->getValue())->toBe('1')
            ->and($cards->get('Tidak hadir')->getValue())->toBe('2')
            ->and($displayRows->first(fn (array $row): bool => $row[0] === TrainingSession::STATUS_SCHEDULED))->toBe([
                TrainingSession::STATUS_SCHEDULED,
                $students->first()->name,
                $ageClass->name,
            ])
            ->and(collect($records)->firstWhere('id', $cancelledEntry->id)?->trainingSession?->status)
            ->toBe(TrainingSession::STATUS_CANCELLED)
            ->and(StudentAttendanceResource::sessionStatusLabel($cancelledSession->refresh()))
            ->toBe('Dibatalkan')
            ->and($summaryQueries)->toHaveCount(1);
    } finally {
        DB::disableQueryLog();
    }
});

test('student attendance filters team and age from each session squad including tournament teams', function (): void {
    $ageClass12 = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U12-FILTER-ATTENDANCE',
        'name' => 'Kelompok U12 Filter',
        'age' => 12,
    ]);
    $ageClass14 = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U14-FILTER-ATTENDANCE',
        'name' => 'Kelompok U14 Filter',
        'age' => 14,
    ]);
    $squad12 = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Sesi U12',
        'age_class_id' => $ageClass12->id,
    ]);
    $squad14 = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Turnamen U14',
        'age_class_id' => $ageClass14->id,
    ]);
    $tournament = Tournament::factory()->create(['tenant_id' => $this->tenant->id]);
    $tournamentTeam = TournamentTeam::factory()->create([
        'tenant_id' => $this->tenant->id,
        'tournament_id' => $tournament->id,
        'squad_id' => $squad14->id,
        'name' => 'Tim Turnamen U14',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad12Session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad12->id,
        'training_period_id' => null,
        'session_date' => '2026-09-10',
    ]);
    $tournamentSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => null,
        'tournament_team_id' => $tournamentTeam->id,
        'training_period_id' => null,
        'session_date' => '2026-09-11',
    ]);
    $squad12Entry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $squad12Session->id,
        'student_id' => $student->id,
    ]);
    $tournamentEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $tournamentSession->id,
        'student_id' => $student->id,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudentAttendances::class)
        ->assertTableFilterExists('squad_id')
        ->assertTableFilterExists('age_class_id')
        ->filterTable('squad_id', $squad12->id)
        ->assertCanSeeTableRecords([$squad12Entry])
        ->assertCanNotSeeTableRecords([$tournamentEntry])
        ->set('tableFilters', ['age_class_id' => ['value' => $ageClass14->id]])
        ->assertCanSeeTableRecords([$tournamentEntry])
        ->assertCanNotSeeTableRecords([$squad12Entry]);

    $records = StudentAttendanceResource::getEloquentQuery()->get()->keyBy('id');

    expect(StudentAttendanceResource::sessionSquadOptions())
        ->toHaveKey($squad12->id)
        ->toHaveKey($squad14->id)
        ->and(StudentAttendanceResource::sessionAgeClassOptions())
        ->toHaveKey($ageClass12->id)
        ->toHaveKey($ageClass14->id)
        ->and($records->get($tournamentEntry->id)?->trainingSession?->tournamentTeam?->squad?->ageClass?->name)
        ->toBe($ageClass14->name);
});

test('student attendance table uses the active period and shows session attendance percentages in groups', function (): void {
    TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->update(['is_active' => false]);
    $activePeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-14',
        'end_date' => '2026-09-15',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Periode Aktif',
    ]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'starts_at' => '2026-01-01',
        'status' => 'active',
        'source' => 'manual',
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-14',
    ]);
    $secondSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-15',
    ]);
    $attendance = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'student_id' => $student->id,
        'created_at' => '2026-09-14 08:00:00',
        'status' => 'hadir',
    ]);
    $secondAttendance = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $secondSession->id,
        'student_id' => $student->id,
        'created_at' => '2026-09-14 09:00:00',
        'status' => 'alpa',
    ]);
    $latestStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Terbaru',
    ]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $latestStudent->id,
        'starts_at' => '2026-01-01',
        'status' => 'active',
        'source' => 'manual',
    ]);
    $latestAttendance = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $secondSession->id,
        'student_id' => $latestStudent->id,
        'status' => 'hadir',
        'created_at' => '2026-09-15 12:00:00',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudentAttendances::class)
        ->assertTableFilterExists('training_period_id')
        ->assertSee('ssb-attendance-info-action', false)
        ->assertDontSee('fi-ta-header-description', false)
        ->assertCanSeeTableRecords([$attendance, $secondAttendance, $latestAttendance]);

    expect($component->instance()->getTable()->getToolbarActions()[0]->getTooltip())
        ->toContain('Siswa: (Hadir + Terlambat) / Total sesi latihan x 100%')
        ->toContain('Periode: Periode Akademik');

    $group = $component->instance()->getTable()->getDefaultGroup();
    $records = $component->instance()->getTableRecords();
    $studentTitle = $group?->getTitle($records->firstWhere('id', $attendance->id));

    expect($records->pluck('id')->first())
        ->toBe($latestAttendance->id)
        ->and($records->pluck('id')->all())
        ->toBe([$latestAttendance->id, $secondAttendance->id, $attendance->id])
        ->and($studentTitle?->toHtml())
        ->toContain('Siswa Periode Aktif')
        ->not->toContain('<button')
        ->and($group?->getDescription($records->firstWhere('id', $attendance->id), $studentTitle)?->toHtml())
        ->toContain('Persentase: 50.0%')
        ->toContain('<button');

    $component
        ->mountAction('attendanceSummary', [
            'student_id' => $student->id,
            'person_name' => $student->name,
        ])
        ->assertActionMounted('attendanceSummary')
        ->assertMountedActionModalSee([
            'Detail absensi - Siswa Periode Aktif',
            'Persentase kehadiran',
            '50.0%',
            'Periode: 14/09/2026 s/d 15/09/2026',
        ]);
});

test('student attendance group and detail use the selected training period', function (): void {
    TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->update(['is_active' => false]);
    $activePeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Aktif',
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-02',
    ]);
    $selectedPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Pilihan',
        'start_date' => '2026-10-05',
        'end_date' => '2026-10-06',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'starts_at' => '2026-01-01',
        'status' => 'active',
        'source' => 'manual',
    ]);
    $activeSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $activePeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-01',
    ]);
    $selectedPresentSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-10-05',
    ]);
    $selectedAbsentSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-10-06',
    ]);
    $activeAttendance = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $activeSession->id,
        'student_id' => $student->id,
        'status' => 'hadir',
    ]);
    $selectedAttendance = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $selectedPresentSession->id,
        'student_id' => $student->id,
        'status' => 'hadir',
    ]);
    $selectedAbsence = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $selectedAbsentSession->id,
        'student_id' => $student->id,
        'status' => 'alpa',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudentAttendances::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $selectedPeriod->id],
            'date_range' => ['date_from' => '2026-10-05', 'date_until' => '2026-10-05'],
        ])
        ->assertCanSeeTableRecords([$selectedAttendance])
        ->assertCanNotSeeTableRecords([$selectedAbsence, $activeAttendance]);

    $group = $component->instance()->getTable()->getDefaultGroup();
    $records = $component->instance()->getTableRecords();
    $title = $group?->getTitle($records->firstWhere('id', $selectedAttendance->id));

    expect($group?->getDescription($records->firstWhere('id', $selectedAttendance->id), $title)?->toHtml())
        ->toContain('Persentase: 100.0%');

    $component
        ->mountAction('attendanceSummary', [
            'student_id' => $student->id,
            'person_name' => $student->name,
        ])
        ->assertActionMounted('attendanceSummary')
        ->assertMountedActionModalSee([
            'Periode: 05/10/2026 s/d 05/10/2026',
            '100.0%',
        ]);
});

test('student leave table puts the newest student group first', function (): void {
    $olderStudent = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $newerStudent = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $older = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $olderStudent->id,
        'created_at' => '2026-09-10 08:00:00',
    ]);
    $olderSecond = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $olderStudent->id,
        'created_at' => '2026-09-10 09:00:00',
    ]);
    $newer = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $newerStudent->id,
        'created_at' => '2026-09-11 08:00:00',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudentLeaves::class)
        ->assertCanSeeTableRecords([$older, $olderSecond, $newer]);

    expect($component->instance()->getTableRecords()->pluck('id')->all())
        ->toBe([$newer->id, $olderSecond->id, $older->id])
        ->and($component->instance()->getTable()->getDefaultGroup()?->getId())
        ->toBe('student.name');
});

test('student leave table eager loads reviewers and summarizes statuses in one query', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $coachReviewer = User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'coach-reviewer@example.test']);
    $adminReviewer = User::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'admin-reviewer@example.test']);
    $today = TenantTimezone::todayForUser($this->admin)->toDateString();

    foreach ([
        ['status' => 'submitted'],
        ['status' => 'coach_approved', 'coach_reviewed_by' => $coachReviewer->id],
        ['status' => 'approved', 'admin_reviewed_by' => $adminReviewer->id, 'approval_source' => 'admin'],
        ['status' => 'approved', 'approval_source' => 'auto'],
    ] as $attributes) {
        StudentLeaveRequest::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'start_date' => $today,
            'end_date' => $today,
            ...$attributes,
        ]);
    }

    Model::preventLazyLoading();

    try {
        $records = StudentLeaveResource::getEloquentQuery()->get();
        $displayRows = $records->map(fn (StudentLeaveRequest $leave): array => [
            $leave->student?->name,
            $leave->coachReviewedBy?->email,
            $leave->adminReviewedBy?->email,
        ]);
    } finally {
        Model::preventLazyLoading(false);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    try {
        expect(StudentLeaveRequest::query()
            ->whereIn('status', ['approved', 'auto_approved'])
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->count())->toBe(2);
        $stats = (new ReflectionMethod(StudentLeaveSummaryStats::class, 'getStats'))
            ->invoke(new StudentLeaveSummaryStats);
        $cards = collect($stats)->keyBy(fn (object $stat): string => $stat->getLabel());
        $summaryQueries = collect(DB::getQueryLog())
            ->filter(fn (array $query): bool => str_contains(strtolower($query['query']), 'count(*) as total'));

        expect($cards->get('Total pengajuan')->getValue())->toBe('4')
            ->and($cards->get('Menunggu proses')->getValue())->toBe('2')
            ->and($cards->get('Disetujui')->getValue())->toBe('2')
            ->and($cards->get('Izin aktif hari ini')->getValue())->toBe('2')
            ->and($displayRows)->toHaveCount(4)
            ->and($summaryQueries)->toHaveCount(1);
    } finally {
        DB::disableQueryLog();
    }
});

test('injury table shows the newest reports first and colors statuses', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $older = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'created_at' => '2026-09-10 08:00:00',
        'status' => Injury::STATUS_PENDING,
    ]);
    $newer = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'created_at' => '2026-09-11 08:00:00',
        'status' => Injury::STATUS_APPROVED,
    ]);

    expect(InjuryResource::getEloquentQuery()->whereKey([$newer->id, $older->id])->pluck('id')->all())
        ->toBe([$newer->id, $older->id])
        ->and(InjuryResource::statusColor(Injury::STATUS_PENDING))->toBe('warning')
        ->and(InjuryResource::statusColor(Injury::STATUS_APPROVED))->toBe('success')
        ->and(InjuryResource::statusColor(Injury::STATUS_REJECTED))->toBe('danger');
});

test('injury table eager loads students and summary uses one aggregate query', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'status' => Injury::STATUS_PENDING,
    ]);
    Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'status' => Injury::STATUS_APPROVED,
    ]);
    Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'status' => Injury::STATUS_REJECTED,
    ]);

    Model::preventLazyLoading();

    try {
        $records = InjuryResource::getEloquentQuery()->get();
        $studentNames = $records->map(fn (Injury $injury): ?string => $injury->student?->name)->all();
    } finally {
        Model::preventLazyLoading(false);
    }

    $widget = new InjurySummaryStats;
    $summaryQueryCount = 0;
    $summarySql = null;
    DB::listen(function (QueryExecuted $query) use (&$summaryQueryCount, &$summarySql): void {
        if (str_contains(strtolower($query->sql), 'total_students') && str_contains($query->sql, 'injuries')) {
            $summaryQueryCount++;
            $summarySql = strtolower($query->sql);
        }
    });
    $stats = (new ReflectionMethod(InjurySummaryStats::class, 'getStats'))->invoke($widget);

    expect($studentNames)->toHaveCount(3)
        ->and(collect($stats)->firstWhere(fn (object $stat): bool => $stat->getLabel() === 'Total siswa tercatat')->getValue())
        ->toBe('1')
        ->and($summaryQueryCount)->toBe(1)
        ->and($summarySql)->not->toContain('order by');
});

test('student leave and injury tables show the active team and age group together', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok 12 Tahun',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim U12',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    $leave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $injury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $combinedTeamLabel = 'Tim U12 · Kelompok 12 Tahun (U-12)';

    Livewire::actingAs($this->admin)
        ->test(ManageStudentLeaves::class)
        ->assertCanSeeTableRecords([$leave])
        ->assertSee($combinedTeamLabel);

    Livewire::actingAs($this->admin)
        ->test(ManageInjuries::class)
        ->assertCanSeeTableRecords([$injury])
        ->assertSee($combinedTeamLabel);
});

test('student operation date filters fit the sidebar layout', function (): void {
    foreach ([ManageStudentAttendances::class, ManageStudentLeaves::class, ManageInjuries::class] as $page) {
        $component = Livewire::actingAs($this->admin)
            ->test($page)
            ->assertTableFilterExists('date_range');

        if (in_array($page, [ManageStudentLeaves::class, ManageInjuries::class], true)) {
            $component
                ->assertTableActionExists('teamFilterInfo')
                ->assertTableActionHasLabel('teamFilterInfo', 'Keterangan filter tim siswa');
        }

        $expectedWidth = Width::Medium;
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

test('student attendance export includes the session team and its age group', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok 12 Tahun',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim U12',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
    ]);
    $entry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'student_id' => $student->id,
    ]);
    $export = new StudentAttendanceExport(StudentAttendanceEntry::query()->whereKey($entry->id), $this->admin);
    $row = $export->collection()->first();

    expect($export->headings())
        ->toContain('Nama tim', 'Kelompok usia tim')
        ->and($row[3])->toBe('Tim U12')
        ->and($row[4])->toBe('Kelompok 12 Tahun (U-12)');
});

test('student leave export includes the active team and its age group', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok 12 Tahun',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim U12',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    $leave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $export = new StudentLeaveExport(StudentLeaveRequest::query()->whereKey($leave->id), $this->admin);
    $row = $export->collection()->first();

    expect($export->headings())
        ->toContain('Nama tim', 'Kelompok usia tim')
        ->and($row[2])->toBe('Tim U12')
        ->and($row[3])->toBe('Kelompok 12 Tahun (U-12)');
});

test('injury export includes the active team and its age group', function (): void {
    $ageClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Kelompok 12 Tahun',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageClass->id,
        'name' => 'Tim U12',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    $injury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $export = new InjuryExport(Injury::query()->whereKey($injury->id));
    $row = $export->collection()->first();

    expect($export->headings())
        ->toContain('Nama tim', 'Kelompok usia tim')
        ->and($row[2])->toBe('Tim U12')
        ->and($row[3])->toBe('Kelompok 12 Tahun (U-12)');
});

test('student leave and injury filters narrow table queries and Excel exports', function (): void {
    $selectedAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U12-LEAVE-INJURY-FILTER',
        'name' => 'Kelompok 12 Tahun',
        'age' => 12,
    ]);
    $selectedSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Tim Terpilih',
        'age_class_id' => $selectedAgeClass->id,
    ]);
    $otherSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Tim Lain']);
    $selectedStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Terpilih',
        'birth_date' => '2014-01-01',
    ]);
    $otherStudent = Student::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Siswa Lain',
        'birth_date' => '2012-01-01',
    ]);

    foreach ([[$selectedSquad, $selectedStudent], [$otherSquad, $otherStudent]] as [$squad, $student]) {
        $squad->memberships()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
            'starts_at' => '2026-01-01',
            'status' => 'active',
            'source' => 'manual',
        ]);
    }

    $selectedLeave = StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $selectedStudent->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-12',
    ]);
    StudentLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $otherStudent->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-12',
    ]);
    $selectedInjury = Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $selectedStudent->id,
        'created_at' => '2026-09-11 10:00:00',
        'updated_at' => '2026-09-11 10:00:00',
    ]);
    Injury::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $otherStudent->id,
        'created_at' => '2026-09-11 10:00:00',
        'updated_at' => '2026-09-11 10:00:00',
    ]);

    $leaveQuery = StudentLeaveResource::getEloquentQuery();
    StudentLeaveResource::applyAgeGroupFilter($leaveQuery, '12');
    StudentLeaveResource::applySquadFilter($leaveQuery, $selectedSquad->id);
    $injuryQuery = InjuryResource::getEloquentQuery();
    InjuryResource::applyAgeGroupFilter($injuryQuery, '12');
    InjuryResource::applySquadFilter($injuryQuery, $selectedSquad->id);

    expect($leaveQuery->pluck('id')->all())->toBe([$selectedLeave->id])
        ->and($injuryQuery->pluck('id')->all())->toBe([$selectedInjury->id])
        ->and(StudentLeaveResource::squadOptions())->toHaveKey($selectedSquad->id)
        ->and(InjuryResource::squadOptions())->toHaveKey($selectedSquad->id);

    Excel::fake();
    $filters = [
        'filters' => [
            'age_group' => ['value' => '12'],
            'squad_id' => ['value' => $selectedSquad->id],
        ],
    ];

    $this->get(route('student-leaves.export', $filters))->assertOk();
    $this->get(route('injuries.export', $filters))->assertOk();

    Excel::assertDownloaded('izin-siswa.xlsx', fn (StudentLeaveExport $export): bool => $export->collection()->count() === 1);
    Excel::assertDownloaded('cedera-siswa.xlsx', fn (InjuryExport $export): bool => $export->collection()->count() === 1);
});

test('student attendance export follows the selected period, date range, and status filters', function (): void {
    TrainingPeriod::query()
        ->where('tenant_id', $this->tenant->id)
        ->update(['is_active' => false]);
    $selectedPeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Export Pilihan',
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-15',
    ]);
    $otherPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-15',
    ]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $selectedAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U12-EXPORT-ATTENDANCE',
        'name' => 'Kelompok Export Terpilih',
        'age' => 12,
    ]);
    $squad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $selectedAgeClass->id,
    ]);
    $otherAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U13-EXPORT-ATTENDANCE',
        'name' => 'Kelompok Export Lain',
        'age' => 13,
    ]);
    $otherSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $otherAgeClass->id,
    ]);
    $selectedSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-12',
    ]);
    $selectedWrongStatusSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-12',
    ]);
    $otherPeriodSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $otherPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-12',
    ]);
    $otherSquadSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'squad_id' => $otherSquad->id,
        'session_date' => '2026-09-12',
    ]);
    $cancelledSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $selectedPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-12',
        'status' => TrainingSession::STATUS_CANCELLED,
        'attendance_closed_at' => now(),
    ]);
    $selectedEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $selectedSession->id,
        'student_id' => $student->id,
        'status' => 'hadir',
    ]);
    $wrongStatusEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $selectedWrongStatusSession->id,
        'student_id' => $student->id,
        'status' => 'alpa',
    ]);
    $otherPeriodEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $otherPeriodSession->id,
        'student_id' => $student->id,
        'status' => 'hadir',
    ]);
    $otherSquadEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $otherSquadSession->id,
        'student_id' => $student->id,
        'status' => 'hadir',
    ]);
    $cancelledEntry = StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $cancelledSession->id,
        'student_id' => $student->id,
        'status' => 'hadir',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageStudentAttendances::class)
        ->set('tableFilters', [
            'training_period_id' => ['value' => $selectedPeriod->id],
            'date_range' => ['date_from' => '2026-09-12', 'date_until' => '2026-09-12'],
            'status' => ['value' => 'hadir'],
            'squad_id' => ['value' => $squad->id],
            'age_class_id' => ['value' => $selectedAgeClass->id],
        ])
        ->assertSee('ssb-attendance-info-action', false)
        ->assertCanSeeTableRecords([$selectedEntry, $cancelledEntry])
        ->assertCanNotSeeTableRecords([$wrongStatusEntry, $otherPeriodEntry, $otherSquadEntry]);

    expect($component->instance()->getTable()->getToolbarActions()[0]->getTooltip())
        ->toContain('Periode: Periode Export Pilihan (10/09/2026 s/d 15/09/2026); filter tanggal 12/09/2026 s/d 12/09/2026');

    $getExportFilters = new ReflectionMethod(ManageStudentAttendances::class, 'getExportFilters');
    $getExportFilters->setAccessible(true);
    $filters = $getExportFilters->invoke($component->instance());

    expect($filters)->toBe([
        'training_period_id' => ['value' => $selectedPeriod->id],
        'date_range' => ['date_from' => '2026-09-12', 'date_until' => '2026-09-12'],
        'status' => ['value' => 'hadir'],
        'squad_id' => ['value' => $squad->id],
        'age_class_id' => ['value' => $selectedAgeClass->id],
    ]);

    Excel::fake();

    $this->get(route('student-attendances.export', ['filters' => $filters]))->assertOk();

    Excel::assertDownloaded('absensi-siswa.xlsx', function (StudentAttendanceExport $export): bool {
        $rows = $export->collection();

        expect($rows)->toHaveCount(2)
            ->and($rows->pluck(3)->every(fn (string $status): bool => $status === 'hadir'))->toBeTrue()
            ->and($rows->pluck(2))->toContain('Dibatalkan');

        return true;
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
