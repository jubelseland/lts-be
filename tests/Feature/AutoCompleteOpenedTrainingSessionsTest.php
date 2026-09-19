<?php

use App\Jobs\AutoCompleteOpenedTrainingSessions;
use App\Models\Tenant;
use App\Models\TenantSetting;
use App\Models\TrainingSession;
use Illuminate\Support\Carbon;

afterEach(function (): void {
    Carbon::setTestNow();
});

test('it completes an opened session at six pm in the tenant timezone', function (): void {
    $tenant = Tenant::factory()->create();
    TenantSetting::factory()->create(['tenant_id' => $tenant->id, 'timezone' => 'Asia/Jakarta']);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'attendance_opened_at' => Carbon::parse('2026-09-09 17:59:00', 'Asia/Jakarta')->utc(),
    ]);

    Carbon::setTestNow(Carbon::parse('2026-09-09 18:00:00', 'Asia/Jakarta'));

    (new AutoCompleteOpenedTrainingSessions)->handle();

    expect($session->refresh()->status)->toBe(TrainingSession::STATUS_COMPLETED)
        ->and($session->attendance_closed_at)->toEqual(Carbon::parse('2026-09-09 18:00:00', 'Asia/Jakarta')->utc())
        ->and($session->attendanceStatus())->toBe('closed');
});

test('it does not complete an unopened session or one before six pm', function (): void {
    $tenant = Tenant::factory()->create();
    TenantSetting::factory()->create(['tenant_id' => $tenant->id, 'timezone' => 'Asia/Jakarta']);
    $sessionBeforeSix = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'attendance_opened_at' => Carbon::parse('2026-09-09 17:59:00', 'Asia/Jakarta')->utc(),
    ]);
    $unopenedSession = TrainingSession::factory()->create(['tenant_id' => $tenant->id]);

    Carbon::setTestNow(Carbon::parse('2026-09-09 17:59:59', 'Asia/Jakarta'));

    (new AutoCompleteOpenedTrainingSessions)->handle();

    expect($sessionBeforeSix->refresh()->status)->toBe(TrainingSession::STATUS_SCHEDULED)
        ->and($unopenedSession->refresh()->status)->toBe(TrainingSession::STATUS_SCHEDULED);
});

test('it does not complete an opened session on a different local date', function (): void {
    $tenant = Tenant::factory()->create();
    TenantSetting::factory()->create(['tenant_id' => $tenant->id, 'timezone' => 'Asia/Jakarta']);
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'attendance_opened_at' => Carbon::parse('2026-09-08 17:59:00', 'Asia/Jakarta')->utc(),
    ]);

    Carbon::setTestNow(Carbon::parse('2026-09-09 18:00:00', 'Asia/Jakarta'));

    (new AutoCompleteOpenedTrainingSessions)->handle();

    expect($session->refresh()->status)->toBe(TrainingSession::STATUS_SCHEDULED);
});

test('it preserves an attendance close time that was set manually', function (): void {
    $tenant = Tenant::factory()->create();
    TenantSetting::factory()->create(['tenant_id' => $tenant->id, 'timezone' => 'Asia/Jakarta']);
    $closedAt = Carbon::parse('2026-09-09 17:30:00', 'Asia/Jakarta')->utc();
    $session = TrainingSession::factory()->create([
        'tenant_id' => $tenant->id,
        'attendance_opened_at' => Carbon::parse('2026-09-09 17:00:00', 'Asia/Jakarta')->utc(),
        'attendance_closed_at' => $closedAt,
    ]);

    Carbon::setTestNow(Carbon::parse('2026-09-09 18:00:00', 'Asia/Jakarta'));

    (new AutoCompleteOpenedTrainingSessions)->handle();

    expect($session->refresh()->status)->toBe(TrainingSession::STATUS_COMPLETED)
        ->and($session->attendance_closed_at)->toEqual($closedAt);
});
