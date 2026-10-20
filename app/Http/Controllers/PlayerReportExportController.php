<?php

namespace App\Http\Controllers;

use App\Exports\PlayerReportExport;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class PlayerReportExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && PlayerReportResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.training_period_id.value' => ['nullable', 'string'],
            'filters.age_class_id.value' => ['nullable', 'string'],
            'filters.squad_id.value' => ['nullable', 'string'],
            'filters.report_status.value' => ['nullable', 'in:uploaded,missing'],
            'filters.attendance_band.value' => ['nullable', 'in:green,yellow,red'],
        ]);

        $query = PlayerReportResource::getEloquentQuery();
        PlayerReportResource::applyPeriodFilter($query, data_get($filters, 'filters.training_period_id.value'));
        PlayerReportResource::applyRosterFiltersToReportQuery($query, $filters['filters'] ?? []);

        return Excel::download(new PlayerReportExport($query), 'data-rapor.xlsx');
    }
}
