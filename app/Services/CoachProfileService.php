<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\User;
use App\Repositories\Contracts\CoachProfileRepositoryInterface;
use App\Support\CoachPhotoStorage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;

class CoachProfileService
{
    public function __construct(private CoachProfileRepositoryInterface $profiles) {}

    /** @param array<string, mixed> $filters */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $this->ensureAccess($user, false);

        return $this->profiles->paginateForTenant(
            $user,
            $filters,
            (int) ($filters['per_page'] ?? 15),
            (string) ($filters['sort'] ?? '-created_at'),
        );
    }

    public function profile(User $user): CoachProfile
    {
        $this->ensureCoach($user);
        $profile = $this->profiles->findForUser($user);

        if ($profile === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Profil pelatih tidak ditemukan', 404);
        }

        return $profile;
    }

    /** @param array<string, mixed> $attributes */
    public function updateForCoach(User $user, array $attributes): CoachProfile
    {
        $this->ensureCoach($user);

        $profile = $this->profile($user);
        $hasEmail = array_key_exists('email', $attributes);
        $email = Arr::pull($attributes, 'email');
        $employeeAttributes = Arr::only($attributes, ['full_name', 'phone', 'address', 'birth_date', 'birth_place', 'gender', 'religion']);
        $profileAttributes = Arr::except($attributes, array_keys($employeeAttributes));

        if ($employeeAttributes !== []) {
            $profile->employee?->update($employeeAttributes);
        }

        if ($hasEmail) {
            $user->update(['email' => $email]);
        }

        return $this->profiles->update($profile, $profileAttributes);
    }

    public function updatePhoto(User $user, ?UploadedFile $photo): CoachProfile
    {
        $profile = $this->profile($user);
        $previousPath = $profile->photo_path;
        $newPath = $photo === null ? null : CoachPhotoStorage::store($photo);

        $profile->update(['photo_path' => $newPath]);

        if ($previousPath !== $newPath) {
            CoachPhotoStorage::delete($previousPath);
        }

        return $profile->refresh()->load('employee.user');
    }

    public function find(User $user, string $id): CoachProfile
    {
        $this->ensureAccess($user, false);
        $profile = $this->profiles->findByTenant($user, $id);

        if ($profile === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Profil pelatih tidak ditemukan', 404);
        }

        return $profile;
    }

    /** @param array<string, mixed> $attributes */
    public function create(User $user, array $attributes): CoachProfile
    {
        $this->ensureAccess($user, true, 'coach.create');
        $employee = Employee::query()
            ->where('tenant_id', $user->tenant_id)
            ->find($attributes['employee_id']);

        if ($employee === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Personel tidak ditemukan', 404);
        }

        if (! $this->isCoachEmployee($employee)) {
            throw new ApiException('INVALID_EMPLOYEE_ROLE', 'Profil Coach hanya dapat dibuat untuk Employee dengan role Pelatih', 422);
        }

        if (CoachProfile::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('employee_id', $employee->getKey())
            ->exists()) {
            throw new ApiException('COACH_PROFILE_ALREADY_EXISTS', 'Employee tersebut sudah memiliki Profil Coach', 422);
        }

        return $this->profiles->create([...$attributes, 'tenant_id' => $user->tenant_id]);
    }

    /** @param array<string, mixed> $attributes */
    public function update(User $user, string $id, array $attributes): CoachProfile
    {
        $this->ensureAccess($user, true, 'coach.update');
        $profile = $this->find($user, $id);

        if (isset($attributes['employee_id'])) {
            $employee = Employee::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($attributes['employee_id'])
                ->first();

            if ($employee === null) {
                throw new ApiException('RESOURCE_NOT_FOUND', 'Personel tidak ditemukan', 404);
            }

            if (! $this->isCoachEmployee($employee)) {
                throw new ApiException('INVALID_EMPLOYEE_ROLE', 'Profil Coach hanya dapat dibuat untuk Employee dengan role Pelatih', 422);
            }

            if (CoachProfile::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('employee_id', $employee->getKey())
                ->where('id', '!=', $profile->getKey())
                ->exists()) {
                throw new ApiException('COACH_PROFILE_ALREADY_EXISTS', 'Employee tersebut sudah memiliki Profil Coach', 422);
            }
        }

        return $this->profiles->update($profile, $attributes);
    }

    public function delete(User $user, string $id): void
    {
        $this->ensureAccess($user);
        $this->profiles->delete($this->find($user, $id));
    }

    private function ensureCoach(User $user): void
    {
        if ($user->tenant_id === null || ! $user->hasRole('pelatih')) {
            throw new ApiException('FORBIDDEN_ROLE', 'Endpoint ini hanya untuk akun pelatih', 403);
        }
    }

    private function ensureAccess(User $user, bool $write = true, ?string $writePermission = null): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }

        $allowed = $user->hasRole('admin')
            || $user->hasPermission($writePermission ?? ($write ? 'coach.update' : 'coach.view'));

        if (! $allowed) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengakses profil pelatih', 403);
        }
    }

    private function isCoachEmployee(Employee $employee): bool
    {
        return $employee->user !== null
            && $employee->user->hasRole('pelatih');
    }
}
