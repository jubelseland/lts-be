<?php

namespace App\Filament\App\Resources\PlayerReports\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\PlayerReports\PlayerReportResource;
use App\Filament\App\Widgets\PlayerReportSummaryStats;
use Filament\Actions\Action;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Support\Icons\Heroicon;

class ManagePlayerReports extends ManageTenantRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = PlayerReportResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [PlayerReportSummaryStats::class];
    }

    public function bootedInteractsWithTable(): void
    {
        parent::bootedInteractsWithTable();

        $this->normalizeTableFilterSelection();
        $this->flushCachedTableRecords();
    }

    protected function handleTableFilterUpdates(): void
    {
        $this->normalizeTableFilterSelection();
        $this->flushCachedTableRecords();

        parent::handleTableFilterUpdates();
    }

    private function normalizeTableFilterSelection(): void
    {
        $normalizedFilters = PlayerReportResource::normalizeRosterFilters(
            data_get($this->tableFilters, 'training_period_id.value'),
            data_get($this->tableFilters, 'age_class_id.value'),
            data_get($this->tableFilters, 'squad_id.value'),
        );

        data_set($this->tableFilters, 'training_period_id.value', $normalizedFilters['period_id']);
        data_set($this->tableFilters, 'age_class_id.value', $normalizedFilters['age_class_id']);
        data_set($this->tableFilters, 'squad_id.value', $normalizedFilters['squad_id']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportReports')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('player-reports.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => PlayerReportResource::canViewAny()),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        foreach (['training_period_id', 'age_class_id', 'squad_id', 'report_status', 'attendance_band'] as $filter) {
            if (filled(data_get($this->tableFilters, "{$filter}.value"))) {
                $filters[$filter] = ['value' => data_get($this->tableFilters, "{$filter}.value")];
            }
        }

        return $filters;
    }
}
