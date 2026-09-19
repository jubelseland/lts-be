<?php

namespace App\Repositories\Contracts;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface EmployeeRepositoryInterface
{
    /** @param array<string, mixed> $filters */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator;

    public function findByTenant(User $user, string $id): ?Employee;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Employee;

    /** @param array<string, mixed> $attributes */
    public function update(Employee $employee, array $attributes): Employee;

    public function delete(Employee $employee): void;
}
