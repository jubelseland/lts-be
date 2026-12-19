<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CalendarEvent;
use App\Models\User;
use App\Repositories\Contracts\CalendarEventRepositoryInterface;
use App\Repositories\Contracts\TrainingSessionRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CalendarEventService
{
    public function __construct(
        private CalendarEventRepositoryInterface $events,
        private TrainingSessionRepositoryInterface $sessions,
        private TrainingSessionGenerator $generator,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, CalendarEvent>
     */
    public function list(User $user, array $filters): Collection
    {
        $this->ensureTenant($user);
        $this->ensureCanView($user);

        $from = $filters['from'] ?? $this->generator->tenantToday((string) $user->tenant_id);
        $to = $filters['to'] ?? $from;

        return $this->events->inRange((string) $user->tenant_id, $from, $to);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $user, array $attributes): CalendarEvent
    {
        $this->ensureTenant($user);
        $this->ensureCanManage($user, 'calendar.create');

        if (($attributes['start_date'] ?? '') > ($attributes['end_date'] ?? '')) {
            throw new ApiException('SCHEDULE_INVALID_RANGE', 'Tanggal selesai tidak boleh sebelum tanggal mulai', 422);
        }

        $attributes['tenant_id'] = $user->tenant_id;
        $attributes['affects_training'] = (bool) ($attributes['affects_training'] ?? ($attributes['type'] ?? null) === CalendarEvent::TYPE_HOLIDAY);

        return DB::transaction(function () use ($attributes): CalendarEvent {
            $event = $this->events->create($attributes);

            $this->cancelAffectedSessions($event);

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, string $id, array $attributes): CalendarEvent
    {
        $this->ensureTenant($user);
        $this->ensureCanManage($user, 'calendar.update');

        $event = $this->events->findByTenant($user, $id);

        if ($event === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Event kalender tidak ditemukan', 404);
        }

        $updated = $this->events->update($event, $attributes);

        $this->cancelAffectedSessions($updated);

        return $updated;
    }

    private function cancelAffectedSessions(CalendarEvent $event): void
    {
        if ($event->type !== CalendarEvent::TYPE_HOLIDAY && ! $event->affects_training) {
            return;
        }

        $reason = 'Dilewati karena ' . $event->title;

        $this->generator->notifyBatchChange(
            $this->sessions->cancelScheduledInRange(
                (string) $event->tenant_id,
                $event->start_date->toDateString(),
                $event->end_date->toDateString(),
                null,
                $reason,
            ),
            'cancelled',
            $reason,
        );
    }

    private function ensureTenant(User $user): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }
    }

    private function ensureCanView(User $user): void
    {
        if (! (
            $user->hasPermission('calendar.view')
            || $user->hasRole('admin')
        )) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin melihat kalender', 403);
        }
    }

    private function ensureCanManage(User $user, string $permission): void
    {
        if (! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola kalender', 403);
        }
    }
}
