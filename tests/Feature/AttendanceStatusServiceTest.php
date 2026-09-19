<?php

use App\Models\AttendanceSetting;
use App\Services\AttendanceStatusService;
use Carbon\CarbonImmutable;

test('attendance grace period keeps check-in present until its deadline', function (): void {
    $setting = new AttendanceSetting([
        'work_start_time' => '07:00:00',
        'late_tolerance_minutes' => 30,
    ]);
    $service = app(AttendanceStatusService::class);

    expect($service->resolve(
        $setting,
        CarbonImmutable::parse('2026-09-01 07:30:00', 'Asia/Makassar'),
    ))->toBe('present')
        ->and($service->resolve(
            $setting,
            CarbonImmutable::parse('2026-09-01 07:31:00', 'Asia/Makassar'),
        ))->toBe('late');
});
