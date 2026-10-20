<?php

namespace App\Repositories\Contracts;

use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface TrainingSessionRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, TrainingSession>
     */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator;

    public function findByTenant(User $user, string $id): ?TrainingSession;

    public function findByTemplateAndDate(string $templateId, string $date): ?TrainingSession;

    public function findCustomForOwnerAndDate(string $tenantId, ?string $squadId, ?string $tournamentTeamId, string $date): ?TrainingSession;

    /**
     * @param  list<string>  $squadIds
     * @return Collection<int, TrainingSession>
     */
    public function forSquadsInRange(string $tenantId, array $squadIds, string $from, string $to): Collection;

    /** @return Collection<int, TrainingSession> */
    public function forCoachInRange(string $tenantId, string $coachProfileId, string $from, string $to): Collection;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): TrainingSession;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(TrainingSession $session, array $attributes): TrainingSession;

    /** @return Collection<int, TrainingSession> */
    public function cancelScheduledInRange(string $tenantId, string $from, string $to, ?string $squadId, string $reason): Collection;
}
