<?php

namespace App\Services;

use App\Enums\BillingCycle;
use Carbon\CarbonImmutable;

/**
 * Integer-Rupiah date and money arithmetic for subscription periods.
 */
final class SubscriptionCalculator
{
    /** Last active day of a period that starts on $start. */
    public function periodEnd(CarbonImmutable $start, BillingCycle $cycle, int $monthCount): CarbonImmutable
    {
        return $start->addMonthsNoOverflow($cycle->months($monthCount))->subDay();
    }

    /** Number of calendar days from $first to $last, both included. */
    public function days(CarbonImmutable $first, CarbonImmutable $last): int
    {
        return (int) $first->diffInDays($last) + 1;
    }

    /** Value of the days of a period that have not been used yet, rounded down. */
    public function unusedValue(int $periodValue, int $periodDays, int $remainingDays): int
    {
        return $periodDays < 1 ? 0 : intdiv($periodValue * $remainingDays, $periodDays);
    }

    /** Days of a new plan that the unused value of the current period is worth, rounded up. */
    public function bonusDays(int $periodValue, int $periodDays, int $remainingDays, int $newPrice, int $newPeriodDays): int
    {
        if ($periodDays < 1 || $newPrice < 1) {
            return 0;
        }

        return intdiv(
            $periodValue * $remainingDays * $newPeriodDays + $periodDays * $newPrice - 1,
            $periodDays * $newPrice,
        );
    }
}
