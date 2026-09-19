<?php

namespace App\Repositories\Contracts;

use App\Models\Student;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface StudentRepositoryInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Student>
     */
    public function paginateForTenant(User $user, array $filters, int $perPage, string $sort): LengthAwarePaginator;

    public function findAccessibleById(User $user, string $id): ?Student;

    public function findByTenant(User $user, string $id): ?Student;

    public function findForUser(User $user): ?Student;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Student;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Student $student, array $attributes): Student;

    public function delete(Student $student): void;
}
