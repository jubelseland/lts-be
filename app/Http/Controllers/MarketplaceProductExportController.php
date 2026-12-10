<?php

namespace App\Http\Controllers;

use App\Exports\MarketplaceProductExport;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Models\User;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class MarketplaceProductExportController extends Controller
{
    public function __invoke(Request $request): BinaryFileResponse
    {
        $user = auth()->user();

        abort_unless($user instanceof User && MarketplaceProductResource::canViewAny(), 403);

        $filters = $request->validate([
            'filters' => ['nullable', 'array'],
            'filters.category.value' => ['nullable', 'string'],
            'filters.status.value' => ['nullable', 'in:active,inactive'],
            'filters.stock_availability.value' => ['nullable', 'in:in_stock,out_of_stock'],
            'filters.date_range' => ['nullable', 'array'],
            'filters.date_range.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_range.date_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:filters.date_range.date_from'],
        ]);

        $query = MarketplaceProductResource::getEloquentQuery();
        $filterData = $filters['filters'] ?? [];

        MarketplaceProductResource::applyDateRangeFilter($query, $filterData['date_range'] ?? []);
        MarketplaceProductResource::applyCategoryFilter($query, data_get($filterData, 'category.value'));
        MarketplaceProductResource::applyStatusFilter($query, data_get($filterData, 'status.value'));
        MarketplaceProductResource::applyStockAvailabilityFilter($query, data_get($filterData, 'stock_availability.value'));

        return Excel::download(new MarketplaceProductExport($query), 'data-produk.xlsx');
    }
}
