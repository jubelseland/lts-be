<?php

namespace App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Pages;

use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\CompetitionExpenseResource;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\Widgets\CompetitionExpenseSummaryStats;
use Filament\Actions\CreateAction;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionExpenses extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = CompetitionExpenseResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [CompetitionExpenseSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
