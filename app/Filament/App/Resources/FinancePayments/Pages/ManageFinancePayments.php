<?php

namespace App\Filament\App\Resources\FinancePayments\Pages;

use App\Filament\App\Resources\FinancePayments\FinancePaymentResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Widgets\FinancePaymentSummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageFinancePayments extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = FinancePaymentResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [FinancePaymentSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportFinancePayments')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('finance-payments.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => FinancePaymentResource::canViewAny()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        if (blank(data_get($this->tableFilters, 'date_range.date_from')) && blank(data_get($this->tableFilters, 'date_range.date_until'))) {
            return [];
        }

        return [
            'date_range' => [
                'date_from' => data_get($this->tableFilters, 'date_range.date_from'),
                'date_until' => data_get($this->tableFilters, 'date_range.date_until'),
            ],
        ];
    }
}
