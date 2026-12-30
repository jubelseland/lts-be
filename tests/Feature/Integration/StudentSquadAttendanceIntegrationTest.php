<?php

use App\Models\AgeClass;
use App\Models\AttendanceSetting;
use App\Models\CoachSquadAssignment;
use App\Models\Role;
use App\Models\Squad;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    AttendanceSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => false,
    ]);
});

test('student squad session attendance is completed through coach QR lifecycle', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $manualStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $outsider = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $otherSquad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);

    CoachSquadAssignment::factory()->head()->create([
        'tenant_id' => $this->tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $manualStudent->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $otherSquad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $outsider->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_period_id' => null,
        'squad_id' => $squad->id,
        'coach_profile_id' => $coach->coachProfile->id,
    ]);
    $coachToken = $coach->createToken('phase-12-attendance')->plainTextToken;
    $studentToken = $student->createToken('phase-12-attendance')->plainTextToken;
    $manualStudentId = $manualStudent->student->id;
    $outsiderToken = $outsider->createToken('phase-12-attendance')->plainTextToken;

    $this->withToken($coachToken)
        ->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])
        ->assertOk();
    $this->withToken($coachToken)
        ->patchJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/' . $manualStudentId, [
            'status' => 'hadir',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'SESSION_NOT_OPEN');
    $this->withToken($coachToken)
        ->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/open')
        ->assertOk();
    $this->withToken($coachToken)
        ->patchJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/' . $manualStudentId, [
            'status' => 'hadir',
        ])
        ->assertOk();
    $qr = $this->withToken($coachToken)
        ->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')
        ->assertOk()
        ->json('data.qr_code');

    $this->app['auth']->forgetGuards();
    $this->withToken($outsiderToken)
        ->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_NOT_ON_ROSTER');
    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)
        ->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertCreated();

    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)
        ->patchJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/' . $student->student->id, [
            'status' => 'alpa',
            'notes' => 'Koreksi lokasi setelah verifikasi coach',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'alpa')
        ->assertJsonPath('data.source', 'manual');

    expect(StudentAttendanceEntry::query()
        ->where('training_session_id', $session->id)
        ->where('student_id', $student->student->id)
        ->firstOrFail()
        ->only(['status', 'source', 'notes']))
        ->toBe([
            'status' => 'alpa',
            'source' => 'manual',
            'notes' => 'Koreksi lokasi setelah verifikasi coach',
        ]);

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)
        ->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertOk()
        ->assertJsonPath('data.overridden_status', 'alpa')
        ->assertJsonPath('data.source_code', StudentAttendanceEntry::SOURCE_QR);

    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)
        ->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertConflict()
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_EXISTS');

    expect(StudentAttendanceEntry::query()->where('training_session_id', $session->id)->count())->toBe(2);

    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)
        ->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/close')
        ->assertOk();
    $this->withToken($coachToken)
        ->patchJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/' . $manualStudentId, [
            'status' => 'izin',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_CLOSED');

    $anotherStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $anotherStudent->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $this->app['auth']->forgetGuards();
    $this->withToken($anotherStudent->createToken('phase-12-attendance')->plainTextToken)
        ->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'SESSION_NOT_OPEN');
});

test('QR issued by one tenant cannot be used by another tenant student', function (): void {
    $coach = User::factory()->asCoach()->create(['tenant_id' => $this->tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    CoachSquadAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'coach_profile_id' => $coach->coachProfile->id, 'squad_id' => $squad->id]);
    $squad->memberships()->create(['tenant_id' => $this->tenant->id, 'student_id' => $student->student->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $session = TrainingSession::factory()->create(['tenant_id' => $this->tenant->id, 'training_period_id' => null, 'squad_id' => $squad->id, 'coach_profile_id' => $coach->coachProfile->id]);
    $coachToken = $coach->createToken('phase-12-attendance')->plainTextToken;

    $this->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/open')->assertOk();
    $this->app['auth']->forgetGuards();
    $qr = $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->assertOk()->json('data.qr_code');

    $otherTenant = Tenant::factory()->create();
    $otherStudent = User::factory()->asStudent()->create(['tenant_id' => $otherTenant->id]);
    $otherSiswa = Role::factory()->create(['tenant_id' => $otherTenant->id, 'code' => 'siswa', 'is_system' => true]);
    $otherSiswa->users()->attach($otherStudent->id);

    $this->app['auth']->forgetGuards();
    $this->withToken($otherStudent->createToken('phase-12-attendance')->plainTextToken)
        ->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'QR_TOKEN_INVALID');
});
