<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages;

use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Widgets\CompetitionEntrySummaryStats;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionEntries extends ListRecords
{
    protected static string $resource = CompetitionEntryResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [CompetitionEntrySummaryStats::class];
    }

    /** @return array<never> */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
