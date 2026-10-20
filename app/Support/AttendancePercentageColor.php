<?php

namespace App\Support;

class AttendancePercentageColor
{
    public static function tone(?string $percentage): string
    {
        if ($percentage === null) {
            return 'gray';
        }

        $value = trim(str_replace('%', '', $percentage));

        if ($value === '' || ! is_numeric($value)) {
            return 'gray';
        }

        return match (true) {
            (float) $value >= 75 => 'success',
            (float) $value >= 50 => 'warning',
            default => 'danger',
        };
    }
}
