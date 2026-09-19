<?php

namespace App\Repositories\Eloquent;

use App\Models\Squad;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Repositories\Contracts\SquadRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

class EloquentSquadRepository implements SquadRepositoryInterface
{
    /** @return LengthAwarePaginator<int, Squad> */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $query = Squad::query()
            ->where('squads.tenant_id', $user->tenant_id)
            ->with('ageClass')
            ->withCount(['memberships as active_members_count' => $this->activeMembership(...)]);

        if (isset($filters['age_class_id'])) {
            $query->where('age_class_id', $filters['age_class_id']);
        }

        if (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }

        if (isset($filters['coach_profile_id'])) {
            $coachProfileId = $filters['coach_profile_id'];
            $query->whereHas('coachAssignments', fn (Builder $builder): Builder => $builder
                ->where('is_active', true)
                ->whereNull('ends_at')
                ->where('coach_profile_id', $coachProfileId));
        }

        [$column, $direction] = $this->parseSort($sort);

        return $query->orderBy($column, $direction)->paginate($perPage)->withQueryString();
    }

    public function findByTenant(User $user, string $id): ?Squad
    {
        return Squad::query()
            ->where('squads.tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->with([
                'ageClass',
                'coachAssignments' => fn (Relation $relation): mixed => $relation
                    ->whereNull('ends_at')
                    ->with('coachProfile.employee'),
            ])
            ->withCount(['memberships as active_members_count' => $this->activeMembership(...)])
            ->first();
    }

    /** @return LengthAwarePaginator<int, StudentSquadMembership> */
    public function playersForSquad(Squad $squad, int $perPage): LengthAwarePaginator
    {
        return StudentSquadMembership::query()
            ->where('student_squad_memberships.tenant_id', $squad->tenant_id)
            ->where('squad_id', $squad->getKey())
            ->active()
            ->with('student')
            ->orderBy('starts_at')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function activeMemberCount(Squad $squad): int
    {
        return StudentSquadMembership::query()
            ->withoutGlobalScopes()
            ->where('student_squad_memberships.tenant_id', $squad->tenant_id)
            ->where('squad_id', $squad->getKey())
            ->active()
            ->count();
    }

    /**
     * @param  Builder<StudentSquadMembership>  $query
     */
    private function activeMembership(Builder $query): void
    {
        $query->withoutGlobalScopes()
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->whereNull('ends_at');
    }

    /** @return array{0: string, 1: 'asc'|'desc'} */
    private function parseSort(string $sort): array
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, ['name', 'is_active', 'created_at'], true)) {
            $column = 'name';
            $direction = 'asc';
        }

        return [$column, $direction];
    }
}
