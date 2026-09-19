<?php

namespace App\Repositories\Eloquent;

use App\Models\CoachProfile;
use App\Models\User;
use App\Repositories\Contracts\CoachProfileRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentCoachProfileRepository implements CoachProfileRepositoryInterface
{
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $query = CoachProfile::query()
            ->where('coach_profiles.tenant_id', $user->tenant_id)
            ->with(['employee.user', 'squads.ageClass']);

        if (isset($filters['is_active'])) {
            $query->where('is_active', $filters['is_active']);
        }

        [$column, $direction] = $this->parseSort($sort);

        return $query->orderBy($column, $direction)->paginate($perPage)->withQueryString();
    }

    public function findByTenant(User $user, string $id): ?CoachProfile
    {
        return CoachProfile::query()
            ->where('coach_profiles.tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->with(['employee.user', 'squads.ageClass'])
            ->first();
    }

    public function findForUser(User $user): ?CoachProfile
    {
        return CoachProfile::query()
            ->where('coach_profiles.tenant_id', $user->tenant_id)
            ->whereHas('employee', fn (Builder $query): Builder => $query->where('user_id', $user->getKey()))
            ->with(['employee.user', 'squads.ageClass'])
            ->first();
    }

    public function create(array $attributes): CoachProfile
    {
        return CoachProfile::query()->create($attributes)->load('employee.user');
    }

    public function update(CoachProfile $profile, array $attributes): CoachProfile
    {
        $profile->update($attributes);

        return $profile->refresh()->load('employee.user');
    }

    public function delete(CoachProfile $profile): void
    {
        $profile->delete();
    }

    /** @return array{0: string, 1: 'asc'|'desc'} */
    private function parseSort(string $sort): array
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, ['created_at'], true)) {
            $column = 'created_at';
            $direction = 'desc';
        }

        return [$column, $direction];
    }
}
