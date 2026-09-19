<?php

use App\Models\StudentAttendanceEntry;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\TrainingSession;
use App\Models\User;
use App\Queries\TenantDashboardQuery;
use App\Support\TenantTimezone;
use Illuminate\Support\Carbon;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('attendance api converts utc timestamps to the tenant timezone', function (): void {
    TenantSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'timezone' => 'Asia/Jakarta',
    ]);
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $session = TrainingSession::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentAttendanceEntry::factory()->create([
        'tenant_id' => $this->tenant->id,
        'training_session_id' => $session->id,
        'student_id' => $studentUser->student->id,
        'recorded_by' => $studentUser->id,
        'checked_at' => Carbon::parse('2026-09-10 15:02:42', 'UTC'),
    ]);

    $response = $this->withToken($studentUser->createToken('timezone-test')->plainTextToken)
        ->getJson('/api/v1/pwa/student/attendance?per_page=15');

    $response->assertOk();
    expect($response->json('data.data.0.checked_at'))->toBe('2026-09-10T22:02:42+07:00');
});

test('tenant timezone falls back to jakarta when it is missing', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);

    expect(TenantTimezone::forUser($user))->toBe('Asia/Jakarta');
});

test('dashboard calculates today using the tenant timezone', function (): void {
    TenantSetting::factory()->create([
        'tenant_id' => $this->tenant->id,
        'timezone' => 'Asia/Jakarta',
    ]);
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);

    Carbon::setTestNow(Carbon::parse('2026-09-10 17:30:00', 'UTC'));

    try {
        $dashboard = app(TenantDashboardQuery::class)->for($user);

        expect($dashboard['scheduleDate'])->toBe('11 Sep 2026');
    } finally {
        Carbon::setTestNow();
    }
});
