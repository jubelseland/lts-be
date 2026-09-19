<?php

namespace App\Http\Controllers;

use App\Exports\EmployeeLeaveExport;
use App\Filament\App\Resources\EmployeeLeaves\EmployeeLeaveResource;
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

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:submitted,approved,rejected'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date'],
            'filters.date_range.date_until' => ['nullable', 'date', 'after_or_equal:filters.date_range.date_from'],
        ]);
        $query = EmployeeLeaveResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [];

        if (is_array($dateRange)) {
            EmployeeLeaveResource::applyDateRangeFilter($query, $dateRange);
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
