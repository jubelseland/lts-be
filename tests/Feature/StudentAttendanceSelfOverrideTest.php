<?php

use App\Models\AttendanceSetting;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->travelTo(sessionClock('15:30'));
});

function sessionClock(string $time): CarbonImmutable
{
    return CarbonImmutable::parse('2027-01-04 ' . $time, 'Asia/Jakarta');
}

/** @return array{User, User, TrainingSession, string, string} */
function coachSessionWithStudent(Tenant $tenant): array
{
    $coach = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    CoachSquadAssignment::factory()->create(['tenant_id' => $tenant->id, 'coach_profile_id' => $coach->coachProfile->id, 'squad_id' => $squad->id]);
    $squad->memberships()->create(['tenant_id' => $tenant->id, 'student_id' => $student->student->id, 'starts_at' => '2027-01-01', 'status' => 'active', 'source' => 'manual']);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'coach_profile_id' => $coach->coachProfile->id,
        'session_date' => '2027-01-04',
        'start_time' => '16:00',
        'end_time' => '18:00',
    ]);

    return [$coach, $student, $session, $coach->createToken('override')->plainTextToken, $student->createToken('override')->plainTextToken];
}

function openSessionAsCoach($test, TrainingSession $session, string $coachToken): string
{
    auth()->forgetGuards();
    $test->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])->assertOk();
    auth()->forgetGuards();
    $test->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/open')->assertOk();
    auth()->forgetGuards();

    return $test->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->json('data.qr_code');
}

function markAsCoach($test, TrainingSession $session, User $student, string $coachToken, string $status): void
{
    auth()->forgetGuards();
    $test->withToken($coachToken)
        ->patchJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/' . $student->student->id, ['status' => $status])
        ->assertOk();
}

function scanAsStudent($test, string $studentToken, string $qr): TestResponse
{
    auth()->forgetGuards();

    return $test->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr]);
}

function entryStatus(TrainingSession $session, User $student): ?string
{
    return StudentAttendanceEntry::query()
        ->where('training_session_id', $session->id)
        ->where('student_id', $student->student->id)
        ->value('status');
}

test('a student qr scan is hadir up to the session start minute and terlambat after it', function (string $scanTime, string $expected): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    $qr = openSessionAsCoach($this, $session, $coachToken);

    $this->travelTo(sessionClock($scanTime));

    scanAsStudent($this, $studentToken, $qr)
        ->assertCreated()
        ->assertJsonPath('data.status_code', $expected);

    expect(entryStatus($session, $student))->toBe($expected);
})->with([
    'before the start' => ['15:45:00', 'hadir'],
    'within the start minute' => ['16:00:59', 'hadir'],
    'one minute after the start' => ['16:01:00', 'terlambat'],
]);

test('a student qr scan stays hadir within the student late tolerance and is terlambat after it', function (string $scanTime, string $expected): void {
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'require_selfie' => false,
        'late_tolerance_minutes' => 60,
        'student_late_tolerance_minutes' => 15,
    ]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    $qr = openSessionAsCoach($this, $session, $coachToken);

    $this->travelTo(sessionClock($scanTime));

    scanAsStudent($this, $studentToken, $qr)
        ->assertCreated()
        ->assertJsonPath('data.status_code', $expected);

    expect(entryStatus($session, $student))->toBe($expected);
})->with([
    'within the tolerance' => ['16:10:00', 'hadir'],
    'within the last tolerance minute' => ['16:15:59', 'hadir'],
    'one minute after the tolerance' => ['16:16:00', 'terlambat'],
]);

test('student qr scan before the start replaces a coach alpa with hadir', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    $qr = openSessionAsCoach($this, $session, $coachToken);
    markAsCoach($this, $session, $student, $coachToken, 'alpa');

    scanAsStudent($this, $studentToken, $qr)
        ->assertOk()
        ->assertJsonPath('message', 'Absensi tercatat Hadir. Status sebelumnya (Alpa) sudah diganti.')
        ->assertJsonPath('data.status_code', 'hadir')
        ->assertJsonPath('data.overridden_status', 'alpa')
        ->assertJsonPath('data.source_code', StudentAttendanceEntry::SOURCE_QR);

    expect(entryStatus($session, $student))->toBe('hadir')
        ->and(StudentAttendanceEntry::query()->where('training_session_id', $session->id)->count())->toBe(1);

    scanAsStudent($this, $studentToken, $qr)
        ->assertConflict()
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_EXISTS');

    auth()->forgetGuards();
    $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance')
        ->assertOk()
        ->assertJsonPath('data.0.attendance.status', 'hadir');
});

test('student qr scan does not replace a manual hadir', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    $qr = openSessionAsCoach($this, $session, $coachToken);
    markAsCoach($this, $session, $student, $coachToken, 'hadir');

    scanAsStudent($this, $studentToken, $qr)
        ->assertConflict()
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_EXISTS');

    expect(entryStatus($session, $student))->toBe('hadir');
});

test('student selfie check in after the start replaces a manual izin with terlambat', function (): void {
    Storage::fake('s3');
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => true,
    ]);
    [$coach, $student, $session, , $studentToken] = coachSessionWithStudent($this->tenant);
    $session->update(['attendance_opened_at' => now()]);
    StudentAttendanceEntry::query()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'student_id' => $student->student->id,
        'status' => 'izin',
        'source' => StudentAttendanceEntry::SOURCE_MANUAL,
        'checked_at' => now(),
        'recorded_by' => $coach->id,
    ]);

    $this->travelTo(sessionClock('16:20'));

    auth()->forgetGuards();
    $this->withToken($studentToken)
        ->post('/api/v1/pwa/student/sessions/' . $session->id . '/attendance/check-in', [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('late-selfie.jpg'),
        ])
        ->assertOk()
        ->assertJsonPath('message', 'Absensi tercatat Terlambat. Status sebelumnya (Izin) sudah diganti.')
        ->assertJsonPath('data.status_code', 'terlambat')
        ->assertJsonPath('data.overridden_status', 'izin')
        ->assertJsonPath('data.source_code', StudentAttendanceEntry::SOURCE_SELFIE)
        ->assertJsonPath('data.check_in_radius_snapshot', 100);

    expect(entryStatus($session, $student))->toBe('terlambat');
});

test('student and coach can overwrite each other while attendance is open', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    $qr = openSessionAsCoach($this, $session, $coachToken);

    $this->travelTo(sessionClock('16:10'));
    scanAsStudent($this, $studentToken, $qr)->assertCreated()->assertJsonPath('data.status_code', 'terlambat');

    markAsCoach($this, $session, $student, $coachToken, 'alpa');
    expect(entryStatus($session, $student))->toBe('alpa');

    scanAsStudent($this, $studentToken, $qr)
        ->assertOk()
        ->assertJsonPath('data.status_code', 'terlambat')
        ->assertJsonPath('data.overridden_status', 'alpa');

    markAsCoach($this, $session, $student, $coachToken, 'sakit');
    expect(entryStatus($session, $student))->toBe('sakit');

    scanAsStudent($this, $studentToken, $qr)
        ->assertOk()
        ->assertJsonPath('message', 'Absensi tercatat Terlambat. Status sebelumnya (Sakit) sudah diganti.');

    markAsCoach($this, $session, $student, $coachToken, 'alpa');

    auth()->forgetGuards();
    $this->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/close')->assertOk();

    scanAsStudent($this, $studentToken, $qr)->assertUnprocessable();

    expect(entryStatus($session, $student))->toBe('alpa')
        ->and(StudentAttendanceEntry::query()->where('training_session_id', $session->id)->count())->toBe(1);
});

test('student cannot replace a manual status after attendance is closed', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    $qr = openSessionAsCoach($this, $session, $coachToken);
    markAsCoach($this, $session, $student, $coachToken, 'alpa');

    auth()->forgetGuards();
    $this->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/close')->assertOk();

    scanAsStudent($this, $studentToken, $qr)->assertUnprocessable();

    expect(entryStatus($session, $student))->toBe('alpa');
});
