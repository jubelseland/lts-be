<?php

namespace App\Services;

use App\Models\CalendarEvent;
use App\Repositories\Contracts\CalendarEventRepositoryInterface;
use Carbon\CarbonImmutable;

final class CalendarAvailabilityService
{
    public function __construct(
        private readonly CalendarEventRepositoryInterface $calendar,
    ) {}

    /** @return array<string, true> */
    public function nonWorkingDates(string $tenantId, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $dates = $this->sundaysBetween($from, $until);

        foreach ($this->calendar->inRange($tenantId, $from->toDateString(), $until->toDateString()) as $event) {
            if ($event->type !== CalendarEvent::TYPE_HOLIDAY && ! $event->affects_training) {
                continue;
            }

            $this->addDateRange($dates, $event->start_date->toDateString(), $event->end_date->toDateString(), $from, $until);
        }

        return $dates;
    }

    /** @return array<string, true> */
    public function trainingBlockedDates(string $tenantId, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $dates = $this->sundaysBetween($from, $until);

        foreach ($this->calendar->inRange($tenantId, $from->toDateString(), $until->toDateString()) as $event) {
            if ($event->type !== CalendarEvent::TYPE_HOLIDAY && ! $event->affects_training) {
                continue;
            }

            $this->addDateRange($dates, $event->start_date->toDateString(), $event->end_date->toDateString(), $from, $until);
        }

        return $dates;
    }

    public function blocksTraining(string $tenantId, string $date): bool
    {
        $day = CarbonImmutable::parse($date);

        if ($day->isSunday()) {
            return true;
        }

        return $this->calendar->blocksTraining($tenantId, $date);
    }

    /** @return array<string, true> */
    private function sundaysBetween(CarbonImmutable $from, CarbonImmutable $until): array
    {
        $dates = [];
        $cursor = $from;

        while ($cursor->lessThanOrEqualTo($until)) {
            if ($cursor->isSunday()) {
                $dates[$cursor->toDateString()] = true;
            }

            $cursor = $cursor->addDay();
        }

        return $dates;
    }

    /** @param array<string, true> $dates */
    private function addDateRange(
        array &$dates,
        string $eventFrom,
        string $eventUntil,
        CarbonImmutable $rangeFrom,
        CarbonImmutable $rangeUntil,
    ): void {
        $timezone = $rangeFrom->getTimezone();
        $cursor = CarbonImmutable::parse($eventFrom, $timezone);
        $end = CarbonImmutable::parse($eventUntil, $timezone);
        $cursor = $cursor->greaterThan($rangeFrom) ? $cursor : $rangeFrom;
        $end = $end->lessThan($rangeUntil) ? $end : $rangeUntil;

        while ($cursor->lessThanOrEqualTo($end)) {
            $dates[$cursor->toDateString()] = true;
            $cursor = $cursor->addDay();
        }
    }
}
