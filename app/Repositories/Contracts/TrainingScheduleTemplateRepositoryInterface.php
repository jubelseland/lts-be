<?php

namespace App\Repositories\Contracts;

use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface TrainingScheduleTemplateRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, TrainingScheduleTemplate>
     */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator;

    public function findByTenant(User $user, string $id): ?TrainingScheduleTemplate;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): TrainingScheduleTemplate;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(TrainingScheduleTemplate $template, array $attributes): TrainingScheduleTemplate;

    /** @return Collection<int, TrainingScheduleTemplate> */
    public function activeForTenant(string $tenantId): Collection;
}
