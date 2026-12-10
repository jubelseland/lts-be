<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Repositories\Contracts\EmployeeRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EmployeeService
{
    public function __construct(private EmployeeRepositoryInterface $employees) {}

    /** @param array<string, mixed> $filters */
    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $this->ensureAccess($user, false);

        return $this->employees->paginateForTenant(
            $user,
            $filters,
            (int) ($filters['per_page'] ?? 15),
            (string) ($filters['sort'] ?? '-created_at'),
        );
    }

    public function find(User $user, string $id): Employee
    {
        $this->ensureAccess($user, false);
        $employee = $this->employees->findByTenant($user, $id);

        if ($employee === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Personel tidak ditemukan', 404);
        }

        return $employee;
    }

    /** @param array<string, mixed> $attributes */
    public function create(User $user, array $attributes, ?string $roleCode = null): Employee
    {
        $this->ensureAccess($user, true, 'employee.create');
        $this->ensureUserIsAvailable($user, $attributes['user_id'] ?? null);
        $attributes['tenant_id'] = $user->tenant_id;
        $attributes['employee_number'] = app(EmployeeNumberService::class)->nextNumber(
            (string) $user->tenant_id,
            $roleCode,
        );
        $attributes['employment_status'] ??= 'active';
        $attributes['is_active'] ??= $attributes['employment_status'] === 'active';

        return $this->employees->create($attributes);
    }

    /** @param array<string, mixed> $attributes */
    public function update(User $user, string $id, array $attributes): Employee
    {
        $this->ensureAccess($user, true, 'employee.update');
        $employee = $this->find($user, $id);

        if (array_key_exists('user_id', $attributes)) {
            $this->ensureUserIsAvailable($user, $attributes['user_id'], (string) $employee->getKey());
        }

        if (isset($attributes['employment_status'])) {
            $attributes['is_active'] = $attributes['employment_status'] === 'active';
        }

        return $this->employees->update($employee, $attributes);
    }

    public function delete(User $user, string $id): void
    {
        $this->ensureAccess($user, true, 'employee.update');
        $this->employees->delete($this->find($user, $id));
    }

    public function setActive(User $user, string $id, bool $active): Employee
    {
        $employee = $this->find($user, $id);
        $this->ensureAccess($user, true, $active ? 'employee.activate' : 'employee.deactivate');

        return $this->employees->update($employee, [
            'is_active' => $active,
            'employment_status' => $active ? 'active' : 'inactive',
        ]);
    }

    public function setRole(User $user, Employee $employee, string $roleId): Employee
    {
        $this->ensureAccess($user, true, 'employee.update');

        if ((string) $employee->tenant_id !== (string) $user->tenant_id || $employee->user === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Personel tidak ditemukan', 404);
        }

        $role = Role::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($roleId)
            ->whereNotIn('code', ['siswa'])
            ->first();

        if ($role === null) {
            throw new ApiException('INVALID_EMPLOYEE_ROLE', 'Role pegawai tidak valid', 422);
        }

        if ($employee->coachProfile !== null && $role->code !== 'pelatih') {
            throw new ApiException('INVALID_EMPLOYEE_ROLE', 'Employee dengan Profil Coach harus menggunakan role Pelatih', 422);
        }

        $employee->user->roles()->sync([$role->getKey()]);
        $employee->user->forgetPermissionCache();

        return $employee->refresh()->load(['user', 'coachProfile']);
    }

    private function ensureAccess(User $user, bool $write = true, ?string $writePermission = null): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }

        $allowed = $user->hasRole('admin')
            || $user->hasPermission($writePermission ?? ($write ? 'employee.update' : 'employee.view'));

        if (! $allowed) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengakses data personel', 403);
        }
    }

    private function ensureUserIsAvailable(User $tenantUser, mixed $selectedUserId, ?string $exceptEmployeeId = null): void
    {
        if (blank($selectedUserId)) {
            return;
        }

        $isAvailable = User::query()
            ->where('tenant_id', $tenantUser->tenant_id)
            ->whereKey($selectedUserId)
            ->where(function (Builder $query) use ($exceptEmployeeId): void {
                if ($exceptEmployeeId !== null) {
                    $query->whereHas('employee', fn (Builder $employeeQuery): Builder => $employeeQuery
                        ->whereKey($exceptEmployeeId));

                    $query->orWhere(function (Builder $availableQuery): void {
                        $availableQuery
                            ->whereDoesntHave('student')
                            ->whereDoesntHave('employee');
                    });
                } else {
                    $query
                        ->whereDoesntHave('student')
                        ->whereDoesntHave('employee');
                }
            })
            ->exists();

        if (! $isAvailable) {
            throw new ApiException(
                'USER_ALREADY_ASSIGNED',
                'Akun sudah digunakan oleh Employee lain atau Siswa',
                422,
            );
        }
    }
}
