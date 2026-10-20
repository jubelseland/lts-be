<?php

namespace App\Filament\App\Resources\Schedules\Pages;

use App\Filament\App\Pages\BulkSchedules;
use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\Schedules\ScheduleResource;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ManageSchedules extends ManageTenantRecords
{
    protected static string $resource = ScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportSchedules')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('schedules.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => ScheduleResource::canViewAny()),
            Action::make('bulkSchedule')
                ->label('Tambah Jadwal Massal')
                ->url(BulkSchedules::getUrl())
                ->visible(fn (): bool => ScheduleResource::canCreate()),
        ];
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Periode akademik aktif: ' . ScheduleResource::activePeriodLabel();
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        foreach (['squad_id', 'training_period_id', 'day_of_week', 'is_active'] as $filter) {
            if (filled(data_get($this->tableFilters, "{$filter}.value"))) {
                $filters[$filter] = ['value' => data_get($this->tableFilters, "{$filter}.value")];
            }
        }

        return $filters;
    }
}
