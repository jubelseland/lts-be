<?php

namespace App\Repositories\Eloquent;

use App\Models\TrainingScheduleTemplate;
use App\Models\User;
use App\Repositories\Contracts\TrainingScheduleTemplateRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class EloquentTrainingScheduleTemplateRepository implements TrainingScheduleTemplateRepositoryInterface
{
    /** @return LengthAwarePaginator<int, TrainingScheduleTemplate> */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $query = TrainingScheduleTemplate::query()
            ->where('training_schedule_templates.tenant_id', $user->tenant_id)
            ->with(['squad', 'coachProfile.employee', 'trainingPeriod']);

        if (isset($filters['squad_id'])) {
            $query->where('squad_id', $filters['squad_id']);
        }

        if (isset($filters['training_period_id'])) {
            $query->where('training_period_id', $filters['training_period_id']);
        }

        if (isset($filters['is_active'])) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, ['day_of_week', 'starts_on', 'created_at'], true)) {
            $column = 'day_of_week';
            $direction = 'asc';
        }

        return $query->orderBy($column, $direction)->paginate($perPage)->withQueryString();
    }

    public function findByTenant(User $user, string $id): ?TrainingScheduleTemplate
    {
        return TrainingScheduleTemplate::query()
            ->where('training_schedule_templates.tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->with(['squad', 'coachProfile.employee', 'trainingPeriod'])
            ->first();
    }

    public function create(array $attributes): TrainingScheduleTemplate
    {
        return TrainingScheduleTemplate::query()->create($attributes)->load(['squad', 'coachProfile.employee', 'trainingPeriod']);
    }

    public function update(TrainingScheduleTemplate $template, array $attributes): TrainingScheduleTemplate
    {
        $template->update($attributes);

        return $template->refresh()->load(['squad', 'coachProfile.employee', 'trainingPeriod']);
    }

    /** @return Collection<int, TrainingScheduleTemplate> */
    public function activeForTenant(string $tenantId): Collection
    {
        return TrainingScheduleTemplate::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->get();
    }
}
