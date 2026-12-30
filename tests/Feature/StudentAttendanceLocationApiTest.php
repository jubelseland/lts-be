<?php

use App\Models\AttendanceSetting;
use App\Models\Squad;
use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TrainingSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
});

test('student can check in with selfie and location for an open session', function (): void {
    Storage::fake('s3');
    $this->travelTo(CarbonImmutable::parse('2027-01-04 15:30', 'Asia/Jakarta'));

    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    AttendanceSetting::factory()->create([
        'tenant_id' => $tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => true,
    ]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'session_date' => '2027-01-04',
        'start_time' => '16:00',
        'attendance_opened_at' => now(),
    ]);
    $token = $student->createToken('student-selfie-attendance')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/sessions/' . $session->id . '/attendance/check-in', [
            'latitude' => -6.2,
            'longitude' => 106.8,
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'SELFIE_REQUIRED');

    $response = $this->withToken($token)
        ->post('/api/v1/pwa/student/sessions/' . $session->id . '/attendance/check-in', [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('student-selfie.jpg'),
        ]);

    $response
        ->assertCreated()
        ->assertJsonPath('data.source', 'Selfie + Radius')
        ->assertJsonPath('data.source_code', StudentAttendanceEntry::SOURCE_SELFIE)
        ->assertJsonPath('data.check_in_radius_snapshot', 100)
        ->assertJsonPath('data.check_in_latitude', '-6.2000000')
        ->assertJsonPath('data.check_in_longitude', '106.8000000');

    expect($response->json('data.check_in_selfie_path'))->toStartWith('http')
        ->and(StudentAttendanceEntry::query()
            ->where('training_session_id', $session->id)
            ->where('student_id', $student->student->id)
            ->value('status'))->toBe('hadir');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/attendance')
        ->assertOk()
        ->assertJsonPath('data.0.source', 'Selfie + Radius')
        ->assertJsonPath('data.0.source_code', StudentAttendanceEntry::SOURCE_SELFIE)
        ->assertJsonPath('data.0.check_in_radius_snapshot', 100);

    $this->withToken($token)
        ->post('/api/v1/pwa/student/sessions/' . $session->id . '/attendance/check-in', [
            'latitude' => -6.2,
            'longitude' => 106.8,
            'selfie' => UploadedFile::fake()->image('student-selfie-again.jpg'),
        ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'ATTENDANCE_ALREADY_EXISTS');
});

test('student location check in rejects coordinates outside the configured radius', function (): void {
    Storage::fake('s3');

    $tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    AttendanceSetting::factory()->create([
        'tenant_id' => $tenant->id,
        'latitude' => -6.2,
        'longitude' => 106.8,
        'radius_meters' => 100,
        'require_selfie' => false,
    ]);
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $tenant->id]);
    $squad->memberships()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'starts_at' => now()->toDateString(),
        'status' => 'active',
        'source' => 'manual',
    ]);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'squad_id' => $squad->id,
        'training_period_id' => null,
        'attendance_opened_at' => now(),
    ]);

    $this->withToken($student->createToken('student-radius-attendance')->plainTextToken)
        ->postJson('/api/v1/pwa/student/sessions/' . $session->id . '/attendance/check-in', [
            'latitude' => -6.21,
            'longitude' => 106.81,
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'ATTENDANCE_OUTSIDE_RADIUS');
});
