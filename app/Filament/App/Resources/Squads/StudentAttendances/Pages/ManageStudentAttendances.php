<?php

namespace App\Filament\App\Resources\Squads\StudentAttendances\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Squads\StudentAttendances\StudentAttendanceResource;
use App\Filament\App\Widgets\StudentAttendanceSummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageStudentAttendances extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = StudentAttendanceResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [StudentAttendanceSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportAttendance')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('student-attendances.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true),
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

        return $filters;
    }
}
