<?php

namespace App\Http\Controllers;

use App\Exports\StudentLeaveExport;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StudentLeaveExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User && StudentLeaveResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:submitted,coach_approved,approved,rejected,auto_approved'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date'],
            'filters.date_range.date_until' => ['nullable', 'date', 'after_or_equal:filters.date_range.date_from'],
            'date_from' => ['nullable', 'date'],
            'date_until' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:submitted,coach_approved,approved,rejected,auto_approved'],
        ]);

        $query = StudentLeaveResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [
            'date_from' => $filters['date_from'] ?? null,
            'date_until' => $filters['date_until'] ?? null,
        ];
        StudentLeaveResource::applyDateRangeFilter($query, $dateRange);
        StudentLeaveResource::applyStatusFilter($query, data_get($filters, 'filters.status.value', $filters['status'] ?? null));

        return Excel::download(new StudentLeaveExport($query), 'izin-siswa.xlsx');
    }
}
