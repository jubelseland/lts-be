<?php

namespace App\Repositories\Contracts;

use App\Models\CalendarEvent;
use App\Models\User;
use Illuminate\Support\Collection;

interface CalendarEventRepositoryInterface
{
    /** @return Collection<int, CalendarEvent> */
    public function inRange(string $tenantId, string $from, string $to, ?string $squadId = null): Collection;

    public function findByTenant(User $user, string $id): ?CalendarEvent;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): CalendarEvent;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(CalendarEvent $event, array $attributes): CalendarEvent;

    public function blocksTraining(string $tenantId, string $date, ?string $squadId = null): bool;
}
