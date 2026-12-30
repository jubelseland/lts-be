<?php

use App\Services\SubscriptionCalculator;
use Carbon\CarbonImmutable;

it('ends a period the day before the same date next month without overflowing', function (string $start, int $months, string $end): void {
    expect((new SubscriptionCalculator)->periodEnd(CarbonImmutable::parse($start), $months)->toDateString())->toBe($end);
})->with([
    'one month' => ['2026-12-11', 1, '2027-01-10'],
    'three months' => ['2026-12-11', 3, '2027-03-10'],
    'end of january' => ['2027-01-31', 1, '2027-02-27'],
    'one year' => ['2026-12-11', 12, '2027-12-10'],
]);

it('values the unused days of a period, rounded down', function (): void {
    $calculator = new SubscriptionCalculator;

    expect($calculator->unusedValue(100_000, 30, 15))->toBe(50_000)
        ->and($calculator->unusedValue(100_000, 30, 1))->toBe(3_333)
        ->and($calculator->unusedValue(100_000, 30, 0))->toBe(0)
        ->and($calculator->unusedValue(100_000, 0, 5))->toBe(0);
});
