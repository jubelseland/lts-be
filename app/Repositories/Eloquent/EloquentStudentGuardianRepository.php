<?php

namespace App\Repositories\Eloquent;

use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Repositories\Contracts\StudentGuardianRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EloquentStudentGuardianRepository implements StudentGuardianRepositoryInterface
{
    /** @return Collection<int, StudentGuardian> */
    public function listForStudent(User $user, Student $student): Collection
    {
        return StudentGuardian::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('student_id', $student->getKey())
            ->orderByDesc('is_primary_contact')
            ->orderBy('name')
            ->get();
    }

    public function findForStudent(User $user, Student $student, string $id): ?StudentGuardian
    {
        return StudentGuardian::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('student_id', $student->getKey())
            ->whereKey($id)
            ->first();
    }

    public function findByTenant(User $user, string $id): ?StudentGuardian
    {
        return StudentGuardian::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($id)
            ->first();
    }

    public function listForTenant(User $user, ?string $studentId = null): Collection
    {
        return StudentGuardian::query()
            ->where('tenant_id', $user->tenant_id)
            ->when($studentId !== null, fn (Builder $query): Builder => $query->where('student_id', $studentId))
            ->orderBy('student_id')
            ->orderByDesc('is_primary_contact')
            ->orderBy('name')
            ->get();
    }

    public function create(array $attributes): StudentGuardian
    {
        return StudentGuardian::query()->create($attributes);
    }

    public function update(StudentGuardian $guardian, array $attributes): StudentGuardian
    {
        $guardian->update($attributes);

        return $guardian->refresh();
    }

    public function delete(StudentGuardian $guardian): void
    {
        $guardian->delete();
    }
}
