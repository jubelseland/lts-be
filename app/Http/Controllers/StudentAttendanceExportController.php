<?php

namespace App\Http\Controllers;

use App\Exports\StudentAttendanceExport;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class StudentAttendanceExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User && StudentAttendanceResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:hadir,terlambat,izin,sakit,alpa'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date'],
            'filters.date_range.date_until' => ['nullable', 'date', 'after_or_equal:filters.date_range.date_from'],
            'date_from' => ['nullable', 'date'],
            'date_until' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:hadir,terlambat,izin,sakit,alpa'],
        ]);

        $query = StudentAttendanceResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [
            'date_from' => $filters['date_from'] ?? null,
            'date_until' => $filters['date_until'] ?? null,
        ];
        StudentAttendanceResource::applyDateRangeFilter($query, $dateRange);
        StudentAttendanceResource::applyStatusFilter($query, data_get($filters, 'filters.status.value', $filters['status'] ?? null));

        return Excel::download(new StudentAttendanceExport($query, $user), 'absensi-siswa.xlsx');
    }
}
