<?php

namespace App\Http\Controllers;

use App\Exports\FinancePaymentAttemptExport;
use App\Filament\App\Resources\FinancePaymentAttempts\FinancePaymentAttemptResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class FinancePaymentAttemptExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && FinancePaymentAttemptResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:pending,paid,failed,expired,cancelled'],
            'filters.payment_method_id.value' => ['nullable', 'uuid'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.date_range.date_from'],
        ]);

        $query = FinancePaymentAttemptResource::getEloquentQuery();
        FinancePaymentAttemptResource::applyTableFiltersToQuery($query, $filters['filters'] ?? []);

        return Excel::download(new FinancePaymentAttemptExport($query, $user), 'riwayat-verifikasi-pembayaran.xlsx');
    }
}
