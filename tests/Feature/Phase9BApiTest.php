<?php

use App\Models\AttendanceSetting;
use App\Models\CoachSquadAssignment;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed();
});

test('non-pwa api surfaces are not exposed', function (): void {
    $this->postJson('/api/v1/public/students/register')->assertNotFound();
    $this->postJson('/api/v1/platform/auth/login')->assertNotFound();
    $this->getJson('/api/v1/admin/employees')->assertNotFound();
    $this->getJson('/api/v1/pwa/admin/sessions')->assertNotFound();
});

test('active actor must belong to the authenticated user', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $role = Role::query()->where('tenant_id', $tenant->id)->where('code', 'siswa')->firstOrFail();
    expect($student->roles()->whereKey($role->id)->exists())->toBeTrue();

    $this->withToken($student->createToken('phase-9b')->plainTextToken)
        ->getJson('/api/v1/auth/me?active_actor=coach')
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'INVALID_ACTOR_CONTEXT');

    $this->withToken($student->createToken('phase-9b')->plainTextToken)
        ->getJson('/api/v1/auth/me?active_actor=student')
        ->assertOk()
        ->assertJsonPath('data.active_actor', 'student');
});

test('coach opens a session qr and student scans it once', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    AttendanceSetting::factory()->create(['tenant_id' => $tenant->id, 'require_selfie' => false]);
    $coach = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    CoachSquadAssignment::factory()->create(['tenant_id' => $tenant->id, 'coach_profile_id' => $coach->coachProfile->id, 'squad_id' => $squad->id]);
    $session = TrainingSession::factory()->create(['tenant_id' => $tenant->id, 'squad_id' => $squad->id, 'training_period_id' => null, 'coach_profile_id' => $coach->coachProfile->id]);
    $squad->memberships()->create(['tenant_id' => $tenant->id, 'student_id' => $student->student->id, 'starts_at' => now()->toDateString(), 'status' => 'active', 'source' => 'manual']);
    $coachToken = $coach->createToken('phase-9b')->plainTextToken;
    $studentToken = $student->createToken('phase-9b')->plainTextToken;

    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/check-in', ['latitude' => -6.2, 'longitude' => 106.8])->assertOk();
    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)->postJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/open')->assertOk();
    $this->app['auth']->forgetGuards();
    $qrResponse = $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->assertOk();
    $qr = $qrResponse->json('data.qr_code');
    expect($qr)->toMatch('/^\d{5}$/');
    expect($qrResponse->json('data.qr_image'))->toStartWith('data:image/svg+xml;base64,');
    $this->app['auth']->forgetGuards();
    $this->withToken($coachToken)
        ->get('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr/download')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Disposition', 'attachment; filename="qr-absensi-' . $session->id . '.svg"')
        ->assertSee('<svg', false);
    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])->assertCreated();
    $this->app['auth']->forgetGuards();
    $this->withToken($studentToken)->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])->assertStatus(409);
    $this->app['auth']->forgetGuards();
    $secondQrResponse = $this->withToken($coachToken)->getJson('/api/v1/pwa/coach/sessions/' . $session->id . '/attendance/qr')->assertOk();
    expect($secondQrResponse->json('data.qr_code'))->toBe($qr)
        ->and($secondQrResponse->json('data.qr_image'))->toBe($qrResponse->json('data.qr_image'))
        ->and($secondQrResponse->json('data'))->not->toHaveKey('expires_at');

    Carbon::setTestNow(now()->addDay());
    $this->app['auth']->forgetGuards();
    $anotherStudent = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $anotherStudent->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $this->withToken($anotherStudent->createToken('phase-9b')->plainTextToken)
        ->postJson('/api/v1/pwa/student/attendance/scan', ['qr_code' => $qr])
        ->assertCreated();
    Carbon::setTestNow();
});

test('student sessions include the coach and squad and omit an empty tournament team', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $coach = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    CoachSquadAssignment::factory()->create([
        'tenant_id' => $tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
        'squad_id' => $squad->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'coach_profile_id' => null,
        'tournament_team_id' => null,
    ]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    $response = $this->withToken($student->createToken('phase-9b-sessions')->plainTextToken)
        ->getJson('/api/v1/pwa/student/sessions');

    $response
        ->assertOk()
        ->assertJsonPath('data.0.id', $session->id)
        ->assertJsonPath('data.0.coach_profile_id', $coach->coachProfile->id)
        ->assertJsonPath('data.0.coach_profile.id', $coach->coachProfile->id)
        ->assertJsonPath('data.0.coach_name', $coach->employee->full_name)
        ->assertJsonPath('data.0.squad.id', $squad->id)
        ->assertJsonMissingPath('data.0.tournament_team_id')
        ->assertJsonMissingPath('data.0.tournament_team');
});

test('student sessions omit empty coach fields', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'coach_profile_id' => null,
        'tournament_team_id' => null,
    ]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);

    $token = $student->createToken('phase-9b-empty-session-fields')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/sessions')
        ->assertOk()
        ->assertJsonPath('data.0.id', $session->id)
        ->assertJsonMissingPath('data.0.coach_profile_id')
        ->assertJsonMissingPath('data.0.coach_profile')
        ->assertJsonMissingPath('data.0.tournament_team_id')
        ->assertJsonMissingPath('data.0.tournament_team');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/sessions/' . $session->id)
        ->assertOk()
        ->assertJsonPath('data.id', $session->id)
        ->assertJsonMissingPath('data.coach_profile_id')
        ->assertJsonMissingPath('data.coach_profile')
        ->assertJsonMissingPath('data.tournament_team_id')
        ->assertJsonMissingPath('data.tournament_team');
});

test('student sessions keep sessions from ended squad memberships', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'session_date' => now()->subDays(7)->toDateString(),
        'training_period_id' => null,
    ]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'starts_at' => now()->subDays(14)->toDateString(),
        'ends_at' => now()->subDays(3)->toDateString(),
        'status' => 'ended',
        'source' => 'transfer',
    ]);

    $token = $student->createToken('phase-9b-historical-sessions')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/sessions')
        ->assertOk()
        ->assertJsonPath('data.0.id', $session->id);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/sessions/' . $session->id)
        ->assertOk()
        ->assertJsonPath('data.id', $session->id);
});

test('coach sessions include the employee full name', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $coach = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'coach_profile_id' => $coach->coachProfile->id,
    ]);
    $token = $coach->createToken('phase-9b-coach-session-name')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/sessions')
        ->assertOk()
        ->assertJsonPath('data.0.id', $session->id)
        ->assertJsonPath('data.0.coach_name', $coach->employee->full_name);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/coach/sessions/' . $session->id)
        ->assertOk()
        ->assertJsonPath('data.id', $session->id)
        ->assertJsonPath('data.coach_name', $coach->employee->full_name);
});

test('coach can update the training session content from pwa', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $coach = User::factory()->asCoach()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'coach_profile_id' => $coach->coachProfile->id,
        'training_focus' => 'Materi lama',
        'training_focus_description' => 'Deskripsi lama',
        'notes' => 'Catatan lama',
    ]);

    $response = $this->withToken($coach->createToken('phase-9b-update')->plainTextToken)
        ->patchJson('/api/v1/pwa/coach/sessions/' . $session->id, [
            'training_focus' => 'Teknik passing',
            'training_focus_description' => 'Latihan passing pendek dan kontrol bola.',
            'notes' => 'Bawa bola latihan.',
        ]);

    $response
        ->assertOk()
        ->assertJsonPath('data.training_focus.id', 'Teknik passing')
        ->assertJsonPath('data.training_focus_description.id', 'Latihan passing pendek dan kontrol bola.')
        ->assertJsonPath('data.notes.id', 'Bawa bola latihan.');

    expect($session->refresh())
        ->training_focus_id->toBe('Teknik passing')
        ->training_focus_description_id->toBe('Latihan passing pendek dan kontrol bola.')
        ->notes_id->toBe('Bawa bola latihan.');
});

test('non-admin employee pwa can list, view, and update training sessions', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $employeeUser = User::factory()->create(['tenant_id' => $tenant->id]);
    Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $employeeUser->id]);
    $role = Role::factory()->create(['tenant_id' => $tenant->id, 'code' => 'session_operator', 'is_system' => false]);
    $role->permissions()->attach(Permission::query()->whereIn('code', ['session.view', 'session.update'])->pluck('id'));
    $role->users()->attach($employeeUser->id);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'training_focus' => 'Materi lama',
        'training_focus_description' => 'Deskripsi lama',
        'notes' => 'Catatan lama',
    ]);
    $squad->ageClass()->update(['tenant_id' => $tenant->id]);
    $squad->load('ageClass');
    $token = $employeeUser->createToken('phase-9b-employee-sessions')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/sessions')
        ->assertOk()
        ->assertJsonFragment(['id' => $session->id]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/sessions/' . $session->id)
        ->assertOk()
        ->assertJsonPath('data.training_focus.id', 'Materi lama');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/sessions/filters?age_class_id=' . $squad->age_class_id)
        ->assertOk()
        ->assertJsonPath('data.age_classes.0.id', $squad->age_class_id)
        ->assertJsonPath('data.squads.0.id', $squad->id);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/sessions?age_class_id=' . $squad->age_class_id . '&squad_id=' . $squad->id)
        ->assertOk()
        ->assertJsonFragment(['id' => $session->id]);

    $activeStudent = Student::factory()->active()->create(['tenant_id' => $tenant->id, 'name' => 'Budi Aktif']);
    $endedStudent = Student::factory()->active()->create(['tenant_id' => $tenant->id, 'name' => 'Citra Selesai']);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $activeStudent->id,
        'squad_id' => $squad->id,
        'status' => StudentSquadMembership::STATUS_ACTIVE,
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $endedStudent->id,
        'squad_id' => $squad->id,
        'status' => StudentSquadMembership::STATUS_ENDED,
    ]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/squads/' . $squad->id . '/students')
        ->assertOk()
        ->assertJsonStructure(['data' => [['name', 'photo_path']]])
        ->assertJsonPath('data.0.name', 'Budi Aktif')
        ->assertJsonMissing(['name' => 'Citra Selesai'])
        ->assertJsonMissingPath('data.0.id');

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/employee/sessions/' . $session->id, [
            'training_focus' => 'Teknik dribbling',
            'training_focus_description' => 'Latihan dribbling melewati cone.',
            'notes' => 'Gunakan cone latihan.',
        ])
        ->assertOk()
        ->assertJsonPath('data.training_focus.id', 'Teknik dribbling')
        ->assertJsonPath('data.training_focus_description.id', 'Latihan dribbling melewati cone.')
        ->assertJsonPath('data.notes.id', 'Gunakan cone latihan.');
});

test('employee pwa can manage session attendance', function (): void {
    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'));
    Employee::factory()->create(['tenant_id' => $tenant->id, 'user_id' => $admin->id]);
    $student = Student::factory()->active()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
    ]);
    $token = $admin->createToken('phase-9b-admin-attendance')->plainTextToken;

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/employee/sessions/' . $session->id . '/reschedule', [
            'session_date' => now()->addDay()->toDateString(),
            'start_time' => '16:00',
            'end_time' => '18:00',
        ])
        ->assertOk();

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/sessions/' . $session->id . '/attendance/open')
        ->assertOk()
        ->assertJsonPath('data.attendance_opened_by', $admin->id);

    $qrResponse = $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/sessions/' . $session->id . '/attendance/qr')
        ->assertOk();
    expect($qrResponse->json('data.qr_code'))->toMatch('/^\d{5}$/')
        ->and($qrResponse->json('data.qr_image'))->toStartWith('data:image/svg+xml;base64,');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/employee/sessions/' . $session->id . '/attendance')
        ->assertOk()
        ->assertJsonPath('data.0.student.id', $student->id);

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/employee/sessions/' . $session->id . '/attendance/' . $student->id, [
            'status' => 'hadir',
            'notes' => 'Dicatat admin.',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'hadir');

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/sessions/' . $session->id . '/attendance/close')
        ->assertOk();

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/employee/sessions/' . $session->id . '/attendance/' . $student->id, [
            'status' => 'izin',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_CLOSED');

    $this->withToken($token)
        ->patchJson('/api/v1/pwa/employee/sessions/' . $session->id . '/attendance/' . $student->id, [
            'status' => 'izin',
            'notes' => 'Koreksi berdasarkan konfirmasi wali.',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_CLOSED');

    $this->withToken($token)
        ->postJson('/api/v1/pwa/employee/sessions/' . $session->id . '/complete')
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');
});
