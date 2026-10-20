<?php

namespace App\Filament\App\Resources\FinancePaymentAttempts\Pages;

use App\Filament\App\Resources\FinancePaymentAttempts\FinancePaymentAttemptResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Widgets\FinancePaymentAttemptSummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageFinancePaymentAttempts extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = FinancePaymentAttemptResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [FinancePaymentAttemptSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportFinancePaymentAttempts')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('finance-payment-attempts.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => FinancePaymentAttemptResource::canViewAny()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        foreach (['status', 'payment_method_id'] as $filter) {
            $value = data_get($this->tableFilters, "{$filter}.value");

            if (filled($value)) {
                $filters[$filter] = ['value' => $value];
            }
        }

        $dateRange = data_get($this->tableFilters, 'date_range');

        if (is_array($dateRange) && (filled($dateRange['date_from'] ?? null) || filled($dateRange['date_until'] ?? null))) {
            $filters['date_range'] = [
                'date_from' => $dateRange['date_from'] ?? null,
                'date_until' => $dateRange['date_until'] ?? null,
            ];
        }

        return $filters;
    }
}
