<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class EmployeeLeaveService
{
    public function __construct(
        private readonly LeaveSubmissionService $submissions,
    ) {}

    /** @param array<string, mixed> $data */
    public function createForWeb(User $user, array $data): EmployeeLeaveRequest
    {
        $this->ensureAccess($user, 'employee_leave.create');
        $employee = $this->employeeForRequest($user, $data['employee_id'] ?? null);
        $data['attachment'] = $data['attachment'] ?? $data['attachment_path'] ?? null;

        return $this->submissions->submitEmployee($user, $employee, $data);
    }

    /** @param array<string, mixed> $data */
    public function createForPwa(User $user, array $data): EmployeeLeaveRequest
    {
        if ($user->tenant_id === null || $user->employee === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun ini bukan Employee', 403);
        }

        return $this->submissions->submitEmployee($user, $user->employee, $data);
    }

    /** @return Builder<EmployeeLeaveRequest> */
    public function queryForWeb(User $user): Builder
    {
        if ($user->tenant_id === null) {
            return EmployeeLeaveRequest::query()->whereKey('__no_tenant__');
        }

        $query = EmployeeLeaveRequest::query()->where('tenant_id', $user->tenant_id);

        if (! $user->hasRole('admin')) {
            $employeeId = $user->employee?->getKey();

            if ($employeeId === null) {
                return $query->whereKey('__no_employee__');
            }

            $query->where('employee_id', $employeeId);
        }

        return $query;
    }

    private function employeeForRequest(User $user, mixed $requestedEmployeeId): Employee
    {
        $employeeQuery = Employee::query()->where('tenant_id', $user->tenant_id);

        if (! $user->hasRole('admin')) {
            $employeeQuery->where('user_id', $user->id);
        } elseif ($requestedEmployeeId !== null) {
            $employeeQuery->whereKey($requestedEmployeeId);
        } else {
            $employeeQuery->where('user_id', $user->id);
        }

        $employee = $employeeQuery->first();

        if ($employee === null) {
            throw new ApiException('EMPLOYEE_NOT_FOUND', 'Employee tidak ditemukan', 404);
        }

        return $employee;
    }

    private function ensureAccess(User $user, string $permission): void
    {
        if ($user->tenant_id === null || (! $user->hasRole('admin') && ! $user->hasPermission($permission))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengajukan izin Employee', 403);
        }
    }
}
