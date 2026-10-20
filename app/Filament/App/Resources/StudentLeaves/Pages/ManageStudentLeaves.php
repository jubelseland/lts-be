<?php

namespace App\Filament\App\Resources\StudentLeaves\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\StudentLeaves\StudentLeaveResource;
use App\Filament\App\Widgets\StudentLeaveSummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageStudentLeaves extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = StudentLeaveResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [StudentLeaveSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportStudentLeaves')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('student-leaves.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true),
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
