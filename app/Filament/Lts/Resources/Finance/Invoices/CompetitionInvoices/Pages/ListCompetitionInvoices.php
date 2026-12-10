<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Pages;

use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Widgets\CompetitionInvoiceSummaryStats;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCompetitionInvoices extends ListRecords
{
    protected static string $resource = CompetitionInvoiceResource::class;

    /** @return array<class-string> */
    protected function getHeaderWidgets(): array
    {
        return [CompetitionInvoiceSummaryStats::class];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
