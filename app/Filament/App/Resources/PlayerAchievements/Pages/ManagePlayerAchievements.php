<?php

namespace App\Filament\App\Resources\PlayerAchievements\Pages;

use App\Filament\App\Resources\Pages\ManageTenantRecords;
use App\Filament\App\Resources\PlayerAchievements\PlayerAchievementResource;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

class ManagePlayerAchievements extends ManageTenantRecords
{
    protected static string $resource = PlayerAchievementResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportAchievements')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('player-achievements.export', ['filters' => $this->getExportFilters()]), shouldOpenInNewTab: true)
                ->visible(fn (): bool => PlayerAchievementResource::canViewAny()),
            ...parent::getHeaderActions(),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    protected function getExportFilters(): array
    {
        $filters = [];

        foreach (['type', 'squad_id', 'achievement_type_id'] as $filter) {
            if (filled(data_get($this->tableFilters, "{$filter}.value"))) {
                $filters[$filter] = ['value' => data_get($this->tableFilters, "{$filter}.value")];
            }
        }

        if (filled(data_get($this->tableFilters, 'date_range.date_from')) || filled(data_get($this->tableFilters, 'date_range.date_until'))) {
            $filters['date_range'] = [
                'date_from' => data_get($this->tableFilters, 'date_range.date_from'),
                'date_until' => data_get($this->tableFilters, 'date_range.date_until'),
            ];
        }

        return $filters;
    }
}
