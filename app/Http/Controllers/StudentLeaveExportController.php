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
            'filters.status.value' => ['nullable', 'in:submitted,coach_approved,approved,rejected'],
            'filters.age_group.value' => ['nullable', 'regex:/^(unknown|[0-9]+)$/'],
            'filters.squad_id.value' => ['nullable', 'uuid', 'exists:squads,id'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date'],
            'filters.date_range.date_until' => ['nullable', 'date', 'after_or_equal:filters.date_range.date_from'],
            'date_from' => ['nullable', 'date'],
            'date_until' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:submitted,coach_approved,approved,rejected'],
            'age_group' => ['nullable', 'regex:/^(unknown|[0-9]+)$/'],
            'squad_id' => ['nullable', 'uuid', 'exists:squads,id'],
        ]);

        $query = StudentLeaveResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [
            'date_from' => $filters['date_from'] ?? null,
            'date_until' => $filters['date_until'] ?? null,
        ];
        StudentLeaveResource::applyDateRangeFilter($query, $dateRange);
        StudentLeaveResource::applyStatusFilter($query, data_get($filters, 'filters.status.value', $filters['status'] ?? null));
        StudentLeaveResource::applyAgeGroupFilter($query, data_get($filters, 'filters.age_group.value', $filters['age_group'] ?? null));
        StudentLeaveResource::applySquadFilter($query, data_get($filters, 'filters.squad_id.value', $filters['squad_id'] ?? null));

        return Excel::download(new StudentLeaveExport($query, $user), 'izin-siswa.xlsx');
    }
}
