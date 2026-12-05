<?php

namespace App\Http\Controllers;

use App\Exports\FinanceBillExport;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class FinanceBillExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && FinanceBillResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.period.value' => ['nullable', 'in:today,week,month,four_months,year,custom'],
            'filters.status.value' => ['nullable', 'in:draft,issued,partially_paid,paid,overdue,cancelled'],
            'filters.bill_type_id.value' => ['nullable', 'string'],
            'filters.age_class_id.value' => ['nullable', 'string'],
            'filters.squad_id.value' => ['nullable', 'string'],
            'filters.due_date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.due_date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.due_date_range.date_from'],
            'filters.issued_date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.issued_date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.issued_date_range.date_from'],
        ]);

        $query = FinanceBillResource::getEloquentQuery();
        FinanceBillResource::applyTableFiltersToQuery($query, $filters['filters'] ?? []);

        return Excel::download(new FinanceBillExport($query), 'data-tagihan-siswa.xlsx');
    }
}
