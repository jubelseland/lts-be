<?php

namespace App\Filament\Lts\Resources\Rosters\Pages;

use App\Filament\Lts\Resources\Rosters\CompetitionRosterResource;
use App\Filament\Lts\Resources\Rosters\CompetitionRosterResource\Widgets\CompetitionRosterSummaryStats;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionRosters extends ListRecords
{
    protected static string $resource = CompetitionRosterResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [CompetitionRosterSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
