<?php

namespace App\Repositories\Contracts;

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use Illuminate\Support\Collection;

interface StudentGuardianRepositoryInterface
{
    /** @return Collection<int, StudentGuardian> */
    public function listForStudent(User $user, Student $student): Collection;

    public function findForStudent(User $user, Student $student, string $id): ?StudentGuardian;

    public function findByTenant(User $user, string $id): ?StudentGuardian;

    /** @return Collection<int, StudentGuardian> */
    public function listForTenant(User $user, ?string $studentId = null): Collection;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): StudentGuardian;

    /** @param array<string, mixed> $attributes */
    public function update(StudentGuardian $guardian, array $attributes): StudentGuardian;

    public function delete(StudentGuardian $guardian): void;
}
