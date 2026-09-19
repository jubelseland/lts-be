<?php

namespace App\Services;

use App\Models\AttendanceSetting;
use Carbon\CarbonImmutable;

final class AttendanceStatusService
{
    public function resolve(AttendanceSetting $setting, CarbonImmutable $localCheckInAt): string
    {
        $workStart = CarbonImmutable::parse(
            $localCheckInAt->toDateString() . ' ' . ($setting->work_start_time ?: '07:00:00'),
            $localCheckInAt->getTimezone(),
        );

        return $localCheckInAt->lessThanOrEqualTo(
            $workStart->addMinutes((int) $setting->late_tolerance_minutes),
        ) ? 'present' : 'late';
    }
}
