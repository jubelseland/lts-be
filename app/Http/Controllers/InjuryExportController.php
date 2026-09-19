<?php

namespace App\Http\Controllers;

use App\Exports\InjuryExport;
use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class InjuryExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User && InjuryResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:pending,approved,rejected'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date'],
            'filters.date_range.date_until' => ['nullable', 'date', 'after_or_equal:filters.date_range.date_from'],
            'date_from' => ['nullable', 'date'],
            'date_until' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'in:pending,approved,rejected'],
        ]);

        $query = InjuryResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [
            'date_from' => $filters['date_from'] ?? null,
            'date_until' => $filters['date_until'] ?? null,
        ];
        InjuryResource::applyDateRangeFilter($query, $dateRange);
        InjuryResource::applyStatusFilter($query, data_get($filters, 'filters.status.value', $filters['status'] ?? null));

        return Excel::download(new InjuryExport($query), 'cedera-siswa.xlsx');
    }
}
