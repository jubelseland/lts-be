<?php

namespace App\Repositories\Eloquent;

use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use App\Repositories\Contracts\SquadMembershipRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class EloquentSquadMembershipRepository implements SquadMembershipRepositoryInterface
{
    /** @return LengthAwarePaginator<int, StudentSquadMembership> */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator
    {
        $query = StudentSquadMembership::query()
            ->where('student_squad_memberships.tenant_id', $user->tenant_id)
            ->with(['student', 'squad.ageClass']);

        if (isset($filters['squad_id'])) {
            $query->where('squad_id', $filters['squad_id']);
        }

        if (isset($filters['student_id'])) {
            $query->where('student_id', $filters['student_id']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        [$column, $direction] = $this->parseSort($sort);

        return $query->orderBy($column, $direction)->paginate($perPage)->withQueryString();
    }

    /** @return Collection<int, StudentSquadMembership> */
    public function activeForSquad(string $squadId): Collection
    {
        return StudentSquadMembership::query()
            ->withoutGlobalScopes()
            ->where('squad_id', $squadId)
            ->active()
            ->with('student')
            ->orderBy('starts_at')
            ->get();
    }

    public function studentIsActiveOnSquad(string $studentId, string $squadId): bool
    {
        return StudentSquadMembership::query()
            ->withoutGlobalScopes()
            ->where('student_id', $studentId)
            ->where('squad_id', $squadId)
            ->active()
            ->exists();
    }

    public function findByTenant(User $user, string $id): ?StudentSquadMembership
    {
        return StudentSquadMembership::query()
            ->where('student_squad_memberships.tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->with(['student', 'squad.ageClass'])
            ->first();
    }

    public function activeForStudent(Student $student): ?StudentSquadMembership
    {
        return StudentSquadMembership::query()
            ->withoutGlobalScopes()
            ->where('student_squad_memberships.tenant_id', $student->tenant_id)
            ->where('student_id', $student->getKey())
            ->active()
            ->with('squad.ageClass')
            ->first();
    }

    public function activeForStudentIds(string $tenantId): Collection
    {
        return StudentSquadMembership::query()
            ->withoutGlobalScopes()
            ->where('student_squad_memberships.tenant_id', $tenantId)
            ->active()
            ->with('squad.ageClass')
            ->get();
    }

    public function create(array $attributes): StudentSquadMembership
    {
        return StudentSquadMembership::query()->create($attributes);
    }

    public function update(StudentSquadMembership $membership, array $attributes): StudentSquadMembership
    {
        $membership->update($attributes);

        return $membership->refresh()->load(['student', 'squad.ageClass']);
    }

    /** @return array{0: string, 1: 'asc'|'desc'} */
    private function parseSort(string $sort): array
    {
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, ['starts_at', 'ends_at', 'created_at'], true)) {
            $column = 'starts_at';
            $direction = 'desc';
        }

        return [$column, $direction];
    }
}
