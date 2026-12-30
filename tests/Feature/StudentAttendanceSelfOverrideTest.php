<?php

use App\Models\AttendanceSetting;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

/** @return array{User, User, TrainingSession, string, string} */
function coachSessionWithStudent(Tenant $tenant): array
{
    $coach = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    CoachSquadAssignment::factory()->create(['tenant_id' => $tenant->id, 'coach_profile_id' => $coach->coachProfile->id, 'squad_id' => $squad->id]);
    $squad->memberships()->create(['tenant_id' => $tenant->id, 'student_id' => $student->student->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $session = TrainingSession::factory()->create(['tenant_id' => $tenant->id, 'squad_id' => $squad->id, 'training_period_id' => null, 'coach_profile_id' => $coach->coachProfile->id]);

    return [$coach, $student, $session, $coach->createToken('override')->plainTextToken, $student->createToken('override')->plainTextToken];
}

function openSessionAsCoach($test, TrainingSession $session, string $coachToken): void
{
    auth()->forgetGuards();
    $test->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])->assertOk();
    auth()->forgetGuards();
    $test->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/open')->assertOk();
}

function markAsCoach($test, TrainingSession $session, User $student, string $coachToken, string $status): void
{
    auth()->forgetGuards();
    $test->withToken($coachToken)
        ->patchJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/' . $student->student->id, ['status' => $status])
        ->assertOk();
}

function entryStatus(TrainingSession $session, User $student): ?string
{
    return StudentAttendanceEntry::query()
        ->where('training_session_id', $session->id)
        ->where('student_id', $student->student->id)
        ->value('status');
}

test('student qr scan replaces a manual alpa with terlambat while the session is open', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    openSessionAsCoach($this, $session, $coachToken);
    markAsCoach($this, $session, $student, $coachToken, 'alpa');

    $this->app['auth']->forgetGuards();
    $qr = $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->json('data.qr_code');

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertOk()
        ->assertJsonPath('message', 'Absensi tercatat Terlambat. Status sebelumnya (Alpa) sudah diganti.')
        ->assertJsonPath('data.status_code', 'terlambat')
        ->assertJsonPath('data.overridden_status', 'alpa')
        ->assertJsonPath('data.source_code', StudentAttendanceEntry::SOURCE_QR);

    expect(entryStatus($session, $student))->toBe('terlambat')
        ->and(StudentAttendanceEntry::query()->where('training_session_id', $session->id)->count())->toBe(1);

    // Sudah hadir (terlambat): scan ulang tetap ditolak.
    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_EXISTS');

    // Pelatih melihat siswa terlambat di roster sesi.
    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance')
        ->assertOk()
        ->assertJsonPath('data.0.attendance.status', 'terlambat');
});

test('student qr scan does not replace a manual hadir', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    openSessionAsCoach($this, $session, $coachToken);
    markAsCoach($this, $session, $student, $coachToken, 'hadir');

    $this->app['auth']->forgetGuards();
    $qr = $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->json('data.qr_code');

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_EXISTS');

    expect(entryStatus($session, $student))->toBe('hadir');
});

test('student selfie check in replaces a manual izin with terlambat', function (): void {
    Storage::fake('s3');
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => true,
        'late_tolerance_minutes' => 1440,
    ]);
    [$coach, $student, $session, , $studentToken] = coachSessionWithStudent($this->tenant);
    // Setting ini juga mewajibkan selfie untuk check-in pelatih; buka sesi dan
    // isi status manual pelatih langsung.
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

    $this->app['auth']->forgetGuards();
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

test('student cannot undo a coach correction of their own qr scan', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    openSessionAsCoach($this, $session, $coachToken);

    $this->app['auth']->forgetGuards();
    $qr = $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->json('data.qr_code');

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])->assertCreated();

    // Pelatih memverifikasi siswa tidak ada di lapangan (mis. QR dibagikan teman).
    markAsCoach($this, $session, $student, $coachToken, 'alpa');

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ATTENDANCE_SET_BY_COACH')
        ->assertJsonPath('message', 'Status absensi Anda sudah ditetapkan pelatih (Alpa). Hubungi pelatih jika ini keliru.');

    expect(entryStatus($session, $student))->toBe('alpa');
});

test('student cannot replace a manual status after attendance is closed', function (): void {
    AttendanceSetting::factory()->create(['tenant_id' => $this->tenant->id, 'require_selfie' => false]);
    [, $student, $session, $coachToken, $studentToken] = coachSessionWithStudent($this->tenant);
    openSessionAsCoach($this, $session, $coachToken);

    $this->app['auth']->forgetGuards();
    $qr = $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->json('data.qr_code');
    markAsCoach($this, $session, $student, $coachToken, 'alpa');

    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/close')->assertOk();

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertStatus(422);

    expect(entryStatus($session, $student))->toBe('alpa');
});
