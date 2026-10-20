<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeLeaveExport;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
use App\Models\EmployeeLeaveRequest;
use App\Models\Role;
use App\Models\TrainingPeriod;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmployeeLeaveExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && EmployeeLeaveResource::canViewAny(), 403);

        $periodIds = TrainingPeriod::query()
            ->where('tenant_id', $user->tenant_id)
            ->pluck('id')
            ->all();
        $roleIds = Role::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereNotIn('code', ['admin', 'siswa'])
            ->pluck('id')
            ->all();
        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:submitted,approved,rejected'],
            'filters.leave_type.value' => ['nullable', 'in:' . implode(',', array_keys(EmployeeLeaveRequest::typeOptions()))],
            'filters.training_period_id.value' => ['nullable', 'in:' . implode(',', $periodIds)],
            'filters.employee_role.value' => ['nullable', 'in:' . implode(',', $roleIds)],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date'],
            'filters.date_range.date_until' => ['nullable', 'date', 'after_or_equal:filters.date_range.date_from'],
        ]);
        $query = EmployeeLeaveResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [];

        if (is_array($dateRange)) {
            EmployeeLeaveResource::applyDateRangeFilter($query, $dateRange);
        }

        $periodId = data_get($filters, 'filters.training_period_id.value');
        if (is_string($periodId)) {
            EmployeeLeaveResource::applyPeriodFilter($query, $periodId);
        }

        $leaveType = data_get($filters, 'filters.leave_type.value');
        if (is_string($leaveType)) {
            $query->where('leave_type', $leaveType);
        }

        $roleId = data_get($filters, 'filters.employee_role.value');
        if (is_string($roleId)) {
            EmployeeLeaveResource::applyEmployeeRoleFilter($query, $roleId);
        }

        $status = data_get($filters, 'filters.status.value');
        if (is_string($status) && in_array($status, ['submitted', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        return Excel::download(
            new EmployeeLeaveExport($query),
            'data-izin-official.xlsx',
        );
    }
}
