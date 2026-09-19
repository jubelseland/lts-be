<?php

namespace App\Filament\App\Resources\EmployeeAttendances\Pages;

use App\Filament\App\Resources\EmployeeAttendances\EmployeeAttendanceResource;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Widgets\EmployeeAttendanceSummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManageEmployeeAttendances extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = EmployeeAttendanceResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [EmployeeAttendanceSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportAttendance')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('employee-attendances.export', array_filter([
                    'date_from' => data_get($this->tableFilters, 'date_range.date_from'),
                    'date_until' => data_get($this->tableFilters, 'date_range.date_until'),
                ], static fn (mixed $value): bool => filled($value))), shouldOpenInNewTab: true)
                ->visible(fn (): bool => EmployeeAttendanceResource::canViewAny()),
        ];
    }
}
