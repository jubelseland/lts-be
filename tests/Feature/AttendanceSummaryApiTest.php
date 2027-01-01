<?php

use App\Models\CalendarEvent;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\EmployeeLeaveRequest;
use App\Models\Role;
use App\Models\Squad;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TournamentRoster;
use App\Models\TournamentTeam;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('student attendance summary counts expected sessions and missing attendance', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2026-09-01',
    ]);
    $sessions = TrainingSession::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-10',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $sessions->first()->id,
        'student_id' => $student->id,
        'recorded_by' => $studentUser->id,
        'status' => 'hadir',
    ]);

    $this->withToken($studentUser->createToken('attendance-summary')->plainTextToken)
        ->getJson('/api/v1/pwa/student/attendance/summary?from=2026-09-01&until=2026-09-11')
        ->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.attended', 1)
        ->assertJsonPath('data.absent', 1)
        ->assertJsonMissingPath('data.late')
        ->assertJsonMissingPath('data.late_sessions')
        ->assertJsonMissingPath('data.percentage_formatted')
        ->assertJsonMissingPath('data.attendance_percentage_formatted')
        ->assertJsonMissingPath('data.effective_percentage_formatted')
        ->assertJsonPath('data.percentage', 50);
});

test('student attendance summary follows the month and year the calendar asks for', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-01-01 20:00:00', 'Asia/Jakarta'));
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2026-12-01',
    ]);

    foreach (['2026-12-01' => 'hadir', '2026-12-03' => 'sakit', '2026-12-05' => 'izin', '2027-01-01' => 'hadir'] as $date => $status) {
        $session = TrainingSession::factory()->create([
            'tenant_id' => $this->tenant->id,
            'squad_id' => $squad->id,
            'session_date' => $date,
            'status' => TrainingSession::STATUS_COMPLETED,
        ]);
        StudentAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_session_id' => $session->id,
            'student_id' => $student->id,
            'recorded_by' => $studentUser->id,
            'status' => $status,
        ]);
    }

    $token = $studentUser->createToken('attendance-month')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/attendance/summary?month=12&year=2026')
        ->assertOk()
        ->assertJsonPath('data.period.from', '2026-12-01')
        ->assertJsonPath('data.period.until', '2026-12-31')
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.present_sessions', 1)
        ->assertJsonPath('data.permission_sessions', 1)
        ->assertJsonPath('data.sick_sessions', 1);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/attendance/summary?month=1&year=2027')
        ->assertOk()
        ->assertJsonPath('data.period.from', '2027-01-01')
        ->assertJsonPath('data.period.until', '2027-01-01')
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.present_sessions', 1);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/attendance/summary?month=13&year=2026')
        ->assertUnprocessable();
});

test('student attendance summary counts tournament sessions', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $team = TournamentTeam::factory()->create(['tenant_id' => $this->tenant->id]);
    TournamentRoster::factory()->create([
        'tenant_id' => $this->tenant->id,
        'tournament_team_id' => $team->id,
        'student_id' => $student->id,
        'assigned_by' => $studentUser->id,
    ]);
    TrainingSession::factory()->forTournamentTeam()->create([
        'tenant_id' => $this->tenant->id,
        'tournament_team_id' => $team->id,
        'session_date' => '2026-09-10',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);

    $this->withToken($studentUser->createToken('attendance-summary')->plainTextToken)
        ->getJson('/api/v1/pwa/student/attendance/summary?from=2026-09-01&until=2026-09-11')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.absent', 1);
});

test('student attendance summary keeps attendance history after changing squads', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $trainingPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-30',
    ]);
    $oldSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    $newSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $oldSquad->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-15',
        'status' => StudentSquadMembership::STATUS_ENDED,
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $newSquad->id,
        'starts_at' => '2026-09-15',
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    $oldSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $trainingPeriod->id,
        'squad_id' => $oldSquad->id,
        'session_date' => '2026-09-10',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    $newSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $trainingPeriod->id,
        'squad_id' => $newSquad->id,
        'session_date' => '2026-09-16',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    foreach ([$oldSession, $newSession] as $session) {
        StudentAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_session_id' => $session->id,
            'student_id' => $student->id,
            'recorded_by' => $studentUser->id,
            'status' => 'hadir',
        ]);
    }

    $this->withToken($studentUser->createToken('attendance-history')->plainTextToken)
        ->getJson('/api/v1/pwa/student/attendance/summary?training_period_id=' . $trainingPeriod->id)
        ->assertOk()
        ->assertJsonPath('data.total_sessions', 2)
        ->assertJsonPath('data.present_sessions', 2);
});

test('student attendance summary applies cumulative month filters inside the selected training period', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $trainingPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-01',
        'end_date' => '2026-12-31',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => $trainingPeriod->start_date,
    ]);
    $oldSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $trainingPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-05',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    $recentSession = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $trainingPeriod->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-10-05',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    foreach ([$oldSession, $recentSession] as $session) {
        StudentAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_session_id' => $session->id,
            'student_id' => $student->id,
            'recorded_by' => $studentUser->id,
            'status' => 'hadir',
        ]);
    }

    $this->withToken($studentUser->createToken('attendance-month-filter')->plainTextToken)
        ->getJson('/api/v1/pwa/student/attendance/summary?period=last_2_months&training_period_id=' . $trainingPeriod->id)
        ->assertOk()
        ->assertJsonPath('data.period.type', 'last_2_months')
        ->assertJsonPath('data.period.training_period_id', $trainingPeriod->id)
        ->assertJsonPath('data.period.from', '2026-09-01')
        ->assertJsonPath('data.period.until', '2026-10-31')
        ->assertJsonPath('data.total_sessions', 2)
        ->assertJsonPath('data.present_sessions', 2);
});

test('student attendance summary uses each calendar month boundary from the period start', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $trainingPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => '2026-09-01',
        'end_date' => '2026-12-31',
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2026-09-01',
    ]);

    foreach (['2026-09-30', '2026-10-31', '2026-11-30', '2026-12-31'] as $sessionDate) {
        $session = TrainingSession::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_period_id' => $trainingPeriod->id,
            'squad_id' => $squad->id,
            'session_date' => $sessionDate,
            'status' => TrainingSession::STATUS_COMPLETED,
        ]);
        StudentAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_session_id' => $session->id,
            'student_id' => $student->id,
            'recorded_by' => $studentUser->id,
            'status' => 'hadir',
        ]);
    }

    $token = $studentUser->createToken('attendance-calendar-months')->plainTextToken;
    $expectedRanges = [
        'this_month' => ['2026-09-01', '2026-09-30', 1],
        'last_2_months' => ['2026-09-01', '2026-10-31', 2],
        'last_3_months' => ['2026-09-01', '2026-11-30', 3],
        'last_4_months' => ['2026-09-01', '2026-12-31', 4],
    ];

    foreach ($expectedRanges as $period => [$from, $until, $total]) {
        $this->withToken($token)
            ->getJson('/api/v1/pwa/student/attendance/summary?period=' . $period . '&training_period_id=' . $trainingPeriod->id)
            ->assertOk()
            ->assertJsonPath('data.period.from', $from)
            ->assertJsonPath('data.period.until', $until)
            ->assertJsonPath('data.total_sessions', $total)
            ->assertJsonPath('data.present_sessions', $total);
    }
});

test('student attendance summary supports training period raport fields', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $today = TenantTimezone::todayForUser($studentUser);
    $trainingPeriod = TrainingPeriod::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Raport 2026',
        'start_date' => $today->copy()->subMonth()->startOfMonth()->toDateString(),
        'end_date' => $today->copy()->addMonth()->endOfMonth()->toDateString(),
    ]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => $trainingPeriod->start_date,
    ]);
    foreach (['hadir', 'terlambat', 'izin', 'sakit', 'alpa'] as $status) {
        $session = TrainingSession::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_period_id' => $trainingPeriod->id,
            'squad_id' => $squad->id,
            'session_date' => $today->toDateString(),
            'status' => TrainingSession::STATUS_COMPLETED,
        ]);
        StudentAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_session_id' => $session->id,
            'student_id' => $student->id,
            'recorded_by' => $studentUser->id,
            'status' => $status,
        ]);
    }
    TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
        'session_date' => $today->toDateString(),
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);

    $this->withToken($studentUser->createToken('attendance-raport')->plainTextToken)
        ->getJson('/api/v1/pwa/student/attendance/summary?period=training_period&training_period_id=' . $trainingPeriod->id)
        ->assertOk()
        ->assertJsonPath('data.period.type', 'training_period')
        ->assertJsonPath('data.period.name', 'Periode Raport 2026')
        ->assertJsonPath('data.period.training_period_id', $trainingPeriod->id)
        ->assertJsonPath('data.total_sessions', 5)
        ->assertJsonPath('data.attended_sessions', 2)
        ->assertJsonPath('data.alpha_sessions', 1)
        ->assertJsonPath('data.permission_sessions', 1)
        ->assertJsonPath('data.permission_percentage', 20)
        ->assertJsonPath('data.sick_sessions', 1)
        ->assertJsonPath('data.sick_percentage', 20)
        ->assertJsonPath('data.alpha_sessions', 1)
        ->assertJsonPath('data.alpha_percentage', 20)
        ->assertJsonPath('data.unrecorded_sessions', 0)
        ->assertJsonPath('data.unrecorded_percentage', 0)
        ->assertJsonMissingPath('data.late')
        ->assertJsonMissingPath('data.late_sessions')
        ->assertJsonMissingPath('data.percentage_formatted')
        ->assertJsonMissingPath('data.attendance_percentage_formatted')
        ->assertJsonMissingPath('data.effective_percentage_formatted')
        ->assertJsonMissingPath('data.permission_percentage_formatted')
        ->assertJsonMissingPath('data.sick_percentage_formatted')
        ->assertJsonMissingPath('data.alpha_percentage_formatted')
        ->assertJsonMissingPath('data.unrecorded_percentage_formatted')
        ->assertJsonPath('data.attendance_percentage', 40)
        ->assertJsonPath('data.effective_percentage', 66.7)
        ->assertJsonPath('data.percentage', 66.7);
});

test('coach attendance summary counts assigned sessions and missing check-in as absent', function (): void {
    $coachUser = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $coach = $coachUser->coachProfile;
    $sessions = TrainingSession::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coach->id,
        'session_date' => '2026-09-10',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $sessions->first()->id,
        'coach_profile_id' => $coach->id,
        'status' => 'late',
    ]);

    $this->withToken($coachUser->createToken('attendance-summary')->plainTextToken)
        ->getJson('/api/v1/pwa/coach/attendance/summary?from=2026-09-01&until=2026-09-11')
        ->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.late', 1)
        ->assertJsonPath('data.absent', 1)
        ->assertJsonPath('data.percentage', 50);
});

test('coach attendance summary supports the active training period', function (): void {
    $coachUser = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $coach = $coachUser->coachProfile;
    $today = TenantTimezone::todayForUser($coachUser);
    $trainingPeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Periode Aktif Coach',
        'start_date' => $today->copy()->subMonths(3)->startOfMonth()->toDateString(),
        'end_date' => $today->copy()->endOfMonth()->toDateString(),
    ]);
    $sessions = TrainingSession::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => $trainingPeriod->id,
        'coach_profile_id' => $coach->id,
        'session_date' => $today->toDateString(),
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'coach_profile_id' => $coach->id,
        'session_date' => $trainingPeriod->start_date->copy()->subDay()->toDateString(),
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    CoachAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $sessions->first()->id,
        'coach_profile_id' => $coach->id,
        'status' => 'present',
    ]);

    $this->withToken($coachUser->createToken('active-period-summary')->plainTextToken)
        ->getJson('/api/v1/pwa/coach/attendance/summary?period=training_period')
        ->assertOk()
        ->assertJsonPath('data.period.type', 'training_period')
        ->assertJsonPath('data.period.name', 'Periode Aktif Coach')
        ->assertJsonPath('data.period.training_period_id', $trainingPeriod->id)
        ->assertJsonPath('data.period.from', $trainingPeriod->start_date->toDateString())
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.present', 1)
        ->assertJsonPath('data.absent', 1);
});

test('coach squad attendance summary counts present students for the selected date', function (): void {
    $coachUser = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coachUser->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $students = User::factory()->asStudent()->count(4)->create(['tenant_id' => $this->tenant->id]);
    $tenantId = $this->tenant->id;
    $students->each(function (User $studentUser) use ($squad, $tenantId): void {
        StudentSquadMembership::factory()->create([
            'tenant_id' => $tenantId,
            'student_id' => $studentUser->student->id,
            'squad_id' => $squad->id,
            'starts_at' => '2026-09-15',
        ]);
    });
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'squad_id' => $squad->id,
        'session_date' => '2026-09-15',
        'status' => TrainingSession::STATUS_COMPLETED,
    ]);
    foreach ([['student' => 0, 'status' => 'hadir'], ['student' => 1, 'status' => 'hadir'], ['student' => 2, 'status' => 'terlambat']] as $attendance) {
        StudentAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'training_session_id' => $session->id,
            'student_id' => $students[$attendance['student']]->student->id,
            'recorded_by' => $coachUser->id,
            'status' => $attendance['status'],
        ]);
    }

    $this->withToken($coachUser->createToken('squad-attendance-summary')->plainTextToken)
        ->getJson('/api/v1/pwa/coach/squads/' . $squad->id . '/attendance/summary?date=2026-09-15')
        ->assertOk()
        ->assertJsonPath('data.squad_id', $squad->id)
        ->assertJsonPath('data.session_id', $session->id)
        ->assertJsonPath('data.attendance_available', true)
        ->assertJsonPath('data.total_students', 4)
        ->assertJsonPath('data.present', 3)
        ->assertJsonPath('data.absent', 1)
        ->assertJsonPath('data.percentage', 75)
        ->assertJsonPath('data.breakdown.hadir', 2)
        ->assertJsonPath('data.breakdown.terlambat', 1)
        ->assertJsonPath('data.breakdown.unrecorded', 1);
});

test('employee and custom role attendance summary uses weekdays and approved leave', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'join_date' => '2026-09-01',
    ]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false]);
    $user->roles()->attach($role->id);

    foreach ([
        ['date' => '2026-09-07', 'status' => 'present'],
        ['date' => '2026-09-08', 'status' => 'late'],
        ['date' => '2026-09-09', 'status' => 'present'],
    ] as $attendance) {
        EmployeeAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'employee_id' => $employee->id,
            'attendance_date' => $attendance['date'],
            'status' => $attendance['status'],
        ]);
    }

    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2026-09-10',
        'end_date' => '2026-09-10',
        'status' => 'approved',
    ]);

    $this->withToken($user->createToken('attendance-summary')->plainTextToken)
        ->withHeader('X-Active-Actor', 'employee')
        ->getJson('/api/v1/pwa/employee/attendance/summary?from=2026-09-07&until=2026-09-11')
        ->assertOk()
        ->assertJsonPath('data.total', 5)
        ->assertJsonPath('data.eligible', 4)
        ->assertJsonPath('data.excused', 1)
        ->assertJsonPath('data.absent', 1)
        ->assertJsonPath('data.attended', 3)
        ->assertJsonPath('data.percentage', 75);
});

test('employee attendance summary excludes Sundays', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'join_date' => '2026-09-05',
    ]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false]);
    $user->roles()->attach($role->id);

    foreach (['2026-09-05', '2026-09-06', '2026-09-07'] as $date) {
        EmployeeAttendanceEntry::factory()->create([
            'tenant_id' => $this->tenant->id,
            'employee_id' => $employee->id,
            'attendance_date' => $date,
            'status' => 'present',
        ]);
    }

    $this->withToken($user->createToken('attendance-summary')->plainTextToken)
        ->withHeader('X-Active-Actor', 'employee')
        ->getJson('/api/v1/pwa/employee/attendance/summary?from=2026-09-05&until=2026-09-07')
        ->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.attended', 2)
        ->assertJsonPath('data.absent', 0)
        ->assertJsonPath('data.percentage', 100);
});

test('employee attendance summary excludes holiday calendar dates from workdays and leave', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'join_date' => '2026-09-05',
    ]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false]);
    $user->roles()->attach($role->id);

    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2026-09-07',
        'end_date' => '2026-09-07',
        'affects_training' => false,
    ]);
    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2026-09-05',
        'end_date' => '2026-09-08',
        'status' => 'approved',
    ]);

    $this->withToken($user->createToken('holiday-attendance-summary')->plainTextToken)
        ->withHeader('X-Active-Actor', 'employee')
        ->getJson('/api/v1/pwa/employee/attendance/summary?from=2026-09-05&until=2026-09-08')
        ->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.excused', 2)
        ->assertJsonPath('data.absent', 0)
        ->assertJsonPath('data.permission_workdays', 2);
});

test('employee attendance summary excludes training-affecting activities but keeps non-blocking activities', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'join_date' => '2026-09-05',
    ]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false]);
    $user->roles()->attach($role->id);

    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => CalendarEvent::TYPE_EVENT,
        'start_date' => '2026-09-08',
        'end_date' => '2026-09-08',
        'affects_training' => true,
    ]);
    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => CalendarEvent::TYPE_EVENT,
        'start_date' => '2026-09-09',
        'end_date' => '2026-09-09',
        'affects_training' => false,
    ]);
    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'start_date' => '2026-09-05',
        'end_date' => '2026-09-09',
        'status' => 'approved',
    ]);

    $this->withToken($user->createToken('activity-attendance-summary')->plainTextToken)
        ->withHeader('X-Active-Actor', 'employee')
        ->getJson('/api/v1/pwa/employee/attendance/summary?from=2026-09-05&until=2026-09-09')
        ->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.excused', 3)
        ->assertJsonPath('data.absent', 0)
        ->assertJsonPath('data.permission_workdays', 3);
});

test('student attendance summary excludes Sundays, holidays, and training-blocking activities', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student = $studentUser->student;
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
        'starts_at' => '2026-09-01',
    ]);

    foreach (['2026-09-05', '2026-09-06', '2026-09-07', '2026-09-08'] as $date) {
        TrainingSession::factory()->create([
            'tenant_id' => $this->tenant->id,
            'squad_id' => $squad->id,
            'session_date' => $date,
            'status' => TrainingSession::STATUS_COMPLETED,
        ]);
    }

    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2026-09-07',
        'end_date' => '2026-09-07',
        'affects_training' => false,
    ]);
    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => CalendarEvent::TYPE_EVENT,
        'start_date' => '2026-09-08',
        'end_date' => '2026-09-08',
        'affects_training' => true,
    ]);
    StudentLeaveRequest::factory()->approved()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'start_date' => '2026-09-05',
        'end_date' => '2026-09-08',
    ]);

    $this->withToken($studentUser->createToken('student-holiday-summary')->plainTextToken)
        ->getJson('/api/v1/pwa/student/attendance/summary?from=2026-09-05&until=2026-09-08')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.excused', 1)
        ->assertJsonPath('data.permission_sessions', 1)
        ->assertJsonPath('data.absent', 0);
});

test('coach attendance summary excludes Sundays, holidays, and training-blocking activities', function (): void {
    $coachUser = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $coach = $coachUser->coachProfile;

    foreach (['2026-09-05', '2026-09-06', '2026-09-07', '2026-09-08'] as $date) {
        TrainingSession::factory()->create([
            'tenant_id' => $this->tenant->id,
            'coach_profile_id' => $coach->id,
            'session_date' => $date,
            'status' => TrainingSession::STATUS_COMPLETED,
        ]);
    }

    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => CalendarEvent::TYPE_HOLIDAY,
        'start_date' => '2026-09-07',
        'end_date' => '2026-09-07',
        'affects_training' => false,
    ]);
    CalendarEvent::factory()->create([
        'tenant_id' => $this->tenant->id,
        'type' => CalendarEvent::TYPE_EVENT,
        'start_date' => '2026-09-08',
        'end_date' => '2026-09-08',
        'affects_training' => true,
    ]);
    EmployeeLeaveRequest::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $coach->employee_id,
        'start_date' => '2026-09-05',
        'end_date' => '2026-09-08',
        'status' => 'approved',
    ]);

    $this->withToken($coachUser->createToken('coach-holiday-summary')->plainTextToken)
        ->getJson('/api/v1/pwa/coach/attendance/summary?from=2026-09-05&until=2026-09-08')
        ->assertOk()
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.excused', 1)
        ->assertJsonPath('data.absent', 0);
});

test('employee attendance summary uses employee leave categories instead of student alpha status', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $employee = Employee::factory()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $user->id,
        'join_date' => '2026-09-01',
    ]);
    $role = Role::factory()->create(['tenant_id' => $this->tenant->id, 'is_system' => false]);
    $user->roles()->attach($role->id);

    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-01',
        'status' => 'present',
    ]);
    EmployeeAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'employee_id' => $employee->id,
        'attendance_date' => '2026-09-02',
        'status' => 'late',
    ]);

    foreach ([
        ['date' => '2026-09-03', 'type' => EmployeeLeaveRequest::TYPE_SICK],
        ['date' => '2026-09-04', 'type' => EmployeeLeaveRequest::TYPE_ANNUAL_LEAVE],
        ['date' => '2026-09-08', 'type' => EmployeeLeaveRequest::TYPE_PERMISSION],
    ] as $leaveData) {
        EmployeeLeaveRequest::factory()->create([
            'tenant_id' => $this->tenant->id,
            'employee_id' => $employee->id,
            'start_date' => $leaveData['date'],
            'end_date' => $leaveData['date'],
            'leave_type' => $leaveData['type'],
            'status' => 'approved',
        ]);
    }

    $this->withToken($user->createToken('employee-category-summary')->plainTextToken)
        ->withHeader('X-Active-Actor', 'employee')
        ->getJson('/api/v1/pwa/employee/attendance/summary?from=2026-09-01&until=2026-09-08')
        ->assertOk()
        ->assertJsonPath('data.total', 7)
        ->assertJsonPath('data.present', 1)
        ->assertJsonPath('data.late', 1)
        ->assertJsonPath('data.permission_sessions', 1)
        ->assertJsonPath('data.sick_sessions', 1)
        ->assertJsonPath('data.annual_leave_sessions', 1)
        ->assertJsonPath('data.excused', 3)
        ->assertJsonPath('data.absent', 2)
        ->assertJsonPath('data.leave_breakdown.sick.label', 'Sakit')
        ->assertJsonPath('data.leave_breakdown.annual_leave.sessions', 1)
        ->assertJsonMissingPath('data.alpha_sessions')
        ->assertJsonMissingPath('data.alpha_percentage');
});
