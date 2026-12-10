<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeAttendanceExport;
use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Models\Role;
use App\Models\TrainingPeriod;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmployeeAttendanceExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && EmployeeAttendanceResource::canViewAny(), 403);

        $periodIds = TrainingPeriod::query()
            ->where('tenant_id', $user->tenant_id)
            ->pluck('id')
            ->all();
        $roleIds = Role::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereNotIn('code', ['admin', 'siswa'])
            ->pluck('id')
            ->all();
        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'filters' => ['nullable', 'array'],
            'filters.training_period_id.value' => ['nullable', 'in:' . implode(',', $periodIds)],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.date_range.date_from'],
            'filters.attendance_source.value' => ['nullable', 'in:' . implode(',', array_keys(EmployeeAttendanceResource::attendanceTypeOptions()))],
            'filters.status.value' => ['nullable', 'in:' . implode(',', array_keys(EmployeeAttendanceResource::statusOptions()))],
            'filters.employee_role.value' => ['nullable', 'in:' . implode(',', $roleIds)],
        ]);

        $filters = $validated['filters'] ?? [];
        $dateFrom = data_get($filters, 'date_range.date_from') ?? $validated['date_from'] ?? null;
        $dateUntil = data_get($filters, 'date_range.date_until') ?? $validated['date_until'] ?? null;

        return Excel::download(
            new EmployeeAttendanceExport($user, $dateFrom, $dateUntil, $filters),
            'absensi-official-pelatih.xlsx',
        );
    }
}
