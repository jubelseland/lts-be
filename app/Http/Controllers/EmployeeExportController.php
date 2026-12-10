<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeExport;
use App\Filament\App\Resources\Employees\EmployeeResource;
use App\Models\Role;
use App\Models\User;
use App\Support\StudentValueLabel;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class EmployeeExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && EmployeeResource::canViewAny(), 403);

        $roleIds = Role::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('code', '!=', 'siswa')
            ->pluck('id')
            ->all();
        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:active,inactive'],
            'filters.employee_role.value' => ['nullable', 'in:' . implode(',', [...$roleIds, '__unassigned__'])],
            'filters.gender.value' => ['nullable', 'in:' . implode(',', array_keys(StudentValueLabel::genderOptions()))],
            'filters.religion.value' => ['nullable', 'in:' . implode(',', array_keys(EmployeeResource::religionOptions()))],
        ]);

        return Excel::download(new EmployeeExport($user, $filters['filters'] ?? []), 'data-employee.xlsx');
    }
}
