<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\StudentGuardian;
use App\Models\User;
use App\Repositories\Contracts\StudentGuardianRepositoryInterface;
use Illuminate\Support\Collection;

class StudentGuardianService
{
    public function __construct(
        private StudentGuardianRepositoryInterface $guardians,
        private StudentService $students,
    ) {}

    /** @return Collection<int, StudentGuardian> */
    public function listForStudent(User $user): Collection
    {
        $student = $this->students->profile($user);

        if (! $user->hasRole('siswa') && ! $user->hasPermission('student.guardian.manage')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin melihat kontak wali', 403);
        }

        return $this->guardians->listForStudent($user, $student);
    }

    /** @param array<string, mixed> $attributes */
    public function updateForStudent(User $user, string $id, array $attributes): StudentGuardian
    {
        $student = $this->students->profile($user);

        if (! $user->hasRole('siswa') && ! $user->hasPermission('student.guardian.manage')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengubah kontak wali', 403);
        }

        $guardian = $this->guardians->findForStudent($user, $student, $id);

        if ($guardian === null) {
            throw $this->notFound();
        }

        return $this->save($guardian, $attributes, $user->tenant_id, $student);
    }

    /**
     * A student fills in a father, mother, or guardian their SSB has not recorded yet.
     * Father and mother are one each, so a second submit updates the existing record.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createForStudent(User $user, array $attributes): StudentGuardian
    {
        $student = $this->students->profile($user);

        if (! $user->hasRole('siswa') && ! $user->hasPermission('student.guardian.manage')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengubah kontak wali', 403);
        }

        $existing = $this->guardians->listForStudent($user, $student);

        if (in_array($attributes['relation'], StudentGuardian::SINGLE_RELATIONS, true)) {
            $sameRelation = $existing->firstWhere('relation', $attributes['relation']);

            if ($sameRelation !== null) {
                return $this->save($sameRelation, $attributes, $user->tenant_id, $student);
            }
        }

        $guardian = $this->guardians->create([
            ...$attributes,
            'tenant_id' => $user->tenant_id,
            'student_id' => $student->getKey(),
            'is_primary_contact' => $existing->isEmpty(),
        ]);

        return $this->save($guardian, [], $user->tenant_id, $student);
    }

    /** @param array<string, mixed> $attributes */
    public function createForAdmin(User $user, array $attributes): StudentGuardian
    {
        $this->ensureAdminAccess($user);
        $student = Student::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($attributes['student_id'])
            ->first();

        if ($student === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Data siswa tidak ditemukan', 404);
        }

        return $this->save(
            $this->guardians->create([...$attributes, 'tenant_id' => $user->tenant_id]),
            [],
            $user->tenant_id,
            $student,
        );
    }

    public function findForAdmin(User $user, string $id): StudentGuardian
    {
        $this->ensureAdminAccess($user, false);
        $guardian = $this->guardians->findByTenant($user, $id);

        if ($guardian === null) {
            throw $this->notFound();
        }

        return $guardian;
    }

    /** @return Collection<int, StudentGuardian> */
    public function listForAdmin(User $user, ?string $studentId = null): Collection
    {
        $this->ensureAdminAccess($user, false);

        return $this->guardians->listForTenant($user, $studentId);
    }

    /** @param array<string, mixed> $attributes */
    public function updateForAdmin(User $user, string $id, array $attributes): StudentGuardian
    {
        $this->ensureAdminAccess($user);
        $guardian = $this->findForAdmin($user, $id);
        $student = Student::query()->whereKey($guardian->student_id)->firstOrFail();

        return $this->save($guardian, $attributes, $user->tenant_id, $student);
    }

    public function deleteForAdmin(User $user, string $id): void
    {
        $this->ensureAdminAccess($user);
        $this->guardians->delete($this->findForAdmin($user, $id));
    }

    /** @param array<string, mixed> $attributes */
    private function save(StudentGuardian $guardian, array $attributes, string $tenantId, Student $student): StudentGuardian
    {
        if ($attributes !== []) {
            $guardian = $this->guardians->update($guardian, $attributes);
        }

        if ($guardian->is_primary_contact) {
            StudentGuardian::query()
                ->where('tenant_id', $tenantId)
                ->where('student_id', $student->getKey())
                ->where('id', '!=', $guardian->getKey())
                ->update(['is_primary_contact' => false]);
        }

        return $guardian->refresh();
    }

    private function ensureAdminAccess(User $user, bool $write = true): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }

        $permission = 'student.guardian.manage';

        if (! $user->hasRole('admin') && ! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola kontak wali', 403);
        }
    }

    private function notFound(): ApiException
    {
        return new ApiException('RESOURCE_NOT_FOUND', 'Kontak wali tidak ditemukan', 404);
    }
}
