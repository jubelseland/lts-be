<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class StudentAge
{
    public static function fromBirthDate(?CarbonInterface $birthDate, ?CarbonInterface $referenceDate = null): ?int
    {
        if ($birthDate === null) {
            return null;
        }

        return ($referenceDate ?? Carbon::now())->year - $birthDate->year;
    }

    /** @return array{from: string, to: string} */
    public static function birthDateRangeForAge(int $age, ?CarbonInterface $referenceDate = null): array
    {
        $birthYear = ($referenceDate ?? Carbon::now())->year - $age;

        return [
            'from' => Carbon::create($birthYear, 1, 1)->toDateString(),
            'to' => Carbon::create($birthYear, 12, 31)->toDateString(),
        ];
    }
}
