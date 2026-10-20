<?php

namespace App\Http\Controllers;

use App\Exports\MarketplaceOrderExport;
use App\Filament\App\Resources\MarketplaceOrders\MarketplaceOrderResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MarketplaceOrderExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && MarketplaceOrderResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.status.value' => ['nullable', 'in:pending,completed,cancelled'],
            'filters.payment_method.value' => ['nullable', 'in:cash,transfer,qris'],
            'filters.product.value' => ['nullable', 'uuid'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.date_range.date_from'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $query = MarketplaceOrderResource::getEloquentQuery();
        $dateRange = $filters['filters']['date_range'] ?? [
            'date_from' => $filters['date_from'] ?? null,
            'date_until' => $filters['date_until'] ?? null,
        ];
        MarketplaceOrderResource::applyDateRangeFilter($query, $dateRange);
        MarketplaceOrderResource::applyStatusFilter($query, data_get($filters, 'filters.status.value'));
        MarketplaceOrderResource::applyPaymentMethodFilter($query, data_get($filters, 'filters.payment_method.value'));
        MarketplaceOrderResource::applyProductFilter($query, data_get($filters, 'filters.product.value'));

        return Excel::download(new MarketplaceOrderExport($query, $user), 'riwayat-pesanan.xlsx');
    }
}
