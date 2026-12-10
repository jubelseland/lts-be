<?php

use App\Support\StudentAge;
use Illuminate\Support\Carbon;

test('student age follows the calendar year instead of the birthday', function (): void {
    $birthDate = Carbon::create(2003, 4, 28);

    expect(StudentAge::fromBirthDate($birthDate, Carbon::create(2026, 1, 1)))->toBe(23)
        ->and(StudentAge::fromBirthDate($birthDate, Carbon::create(2027, 1, 1)))->toBe(24);
});

test('student age range contains every birth date in the matching calendar year', function (): void {
    expect(StudentAge::birthDateRangeForAge(23, Carbon::create(2026, 1, 1)))->toBe([
        'from' => '2003-01-01',
        'to' => '2003-12-31',
    ]);
});
