<?php

namespace App\Filament\Lts\Resources\Competitions\Pages;

use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Filament\Lts\Resources\Competitions\Widgets\CompetitionSummaryStats;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCompetitions extends ListRecords
{
    protected static string $resource = CompetitionResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            CompetitionSummaryStats::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
