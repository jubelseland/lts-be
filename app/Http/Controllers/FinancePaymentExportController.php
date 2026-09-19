<?php

namespace App\Http\Controllers;

use App\Exports\FinancePaymentExport;
use App\Filament\App\Resources\FinancePayments\FinancePaymentResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class FinancePaymentExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        abort_unless($user instanceof User && FinancePaymentResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.date_range.date_from'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $query = FinancePaymentResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [
            'date_from' => $filters['date_from'] ?? null,
            'date_until' => $filters['date_until'] ?? null,
        ];
        FinancePaymentResource::applyDateRangeFilter($query, $dateRange);

        return Excel::download(new FinancePaymentExport($query, $user), 'riwayat-pembayaran.xlsx');
    }
}
