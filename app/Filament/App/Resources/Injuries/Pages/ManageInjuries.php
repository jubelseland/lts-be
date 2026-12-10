<?php

namespace App\Filament\App\Resources\Injuries\Pages;

use App\Filament\App\Resources\Injuries\InjuryResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Widgets\InjurySummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageInjuries extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = InjuryResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [InjurySummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportInjuries')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('injuries.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        if (filled(data_get($this->tableFilters, 'date_range.date_from')) || filled(data_get($this->tableFilters, 'date_range.date_until'))) {
            $filters['date_range'] = [
                'date_from' => data_get($this->tableFilters, 'date_range.date_from'),
                'date_until' => data_get($this->tableFilters, 'date_range.date_until'),
            ];
        }

        if (filled(data_get($this->tableFilters, 'status.value'))) {
            $filters['status'] = ['value' => data_get($this->tableFilters, 'status.value')];
        }

        foreach (['age_group', 'squad_id'] as $filter) {
            if (filled(data_get($this->tableFilters, "{$filter}.value"))) {
                $filters[$filter] = ['value' => data_get($this->tableFilters, "{$filter}.value")];
            }
        }

        return $filters;
    }
}
