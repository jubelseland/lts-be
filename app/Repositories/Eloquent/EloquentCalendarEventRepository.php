<?php

namespace App\Repositories\Eloquent;

use App\Models\CalendarEvent;
use App\Models\User;
use App\Repositories\Contracts\CalendarEventRepositoryInterface;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentCalendarEventRepository implements CalendarEventRepositoryInterface
{
    /** @return Collection<int, CalendarEvent> */
    public function inRange(string $tenantId, string $from, string $to, ?string $squadId = null): Collection
    {
        return CalendarEvent::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereDate('start_date', '<=', $to)
            ->whereDate('end_date', '>=', $from)
            ->orderBy('start_date')
            ->get();
    }

    public function findByTenant(User $user, string $id): ?CalendarEvent
    {
        return CalendarEvent::query()
            ->where('calendar_events.tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->first();
    }

    public function create(array $attributes): CalendarEvent
    {
        return CalendarEvent::query()->create($attributes);
    }

    public function update(CalendarEvent $event, array $attributes): CalendarEvent
    {
        $event->update($attributes);

        return $event->refresh();
    }

    public function blocksTraining(string $tenantId, string $date, ?string $squadId = null): bool
    {
        if (CarbonImmutable::parse($date)->isSunday()) {
            return true;
        }

        return CalendarEvent::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where(function (Builder $query): void {
                $query
                    ->where('affects_training', true)
                    ->orWhere('type', CalendarEvent::TYPE_HOLIDAY);
            })
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->exists();
    }
}
