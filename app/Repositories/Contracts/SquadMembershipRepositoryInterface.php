<?php

namespace App\Repositories\Contracts;

use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface SquadMembershipRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, StudentSquadMembership>
     */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator;

    public function findByTenant(User $user, string $id): ?StudentSquadMembership;

    public function activeForStudent(Student $student): ?StudentSquadMembership;

    /** @return Collection<int, StudentSquadMembership> */
    public function activeForStudentIds(string $tenantId): Collection;

    /** @return Collection<int, StudentSquadMembership> */
    public function activeForSquad(string $squadId): Collection;

    public function studentIsActiveOnSquad(string $studentId, string $squadId): bool;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): StudentSquadMembership;

    /** @param array<string, mixed> $attributes */
    public function update(StudentSquadMembership $membership, array $attributes): StudentSquadMembership;
}
