<?php

namespace App\Repositories\Contracts;

use App\Models\CoachProfile;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface CoachProfileRepositoryInterface
{
    /** @param array<string, mixed> $filters */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator;

    public function findByTenant(User $user, string $id): ?CoachProfile;

    public function findForUser(User $user): ?CoachProfile;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): CoachProfile;

    /** @param array<string, mixed> $attributes */
    public function update(CoachProfile $profile, array $attributes): CoachProfile;

    public function delete(CoachProfile $profile): void;
}
