<?php

namespace App\Filament\Platform\Resources\SsbWallets\Pages;

use App\Filament\Platform\Concerns\HasFiltersAboveSummary;
use App\Filament\Platform\Resources\SsbWallets\SsbWalletResource;
use App\Filament\Platform\Resources\SsbWallets\Widgets\SsbWalletSummaryStats;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;

class ListSsbWallets extends ListRecords
{
    use ExposesTableToWidgets;
    use HasFiltersAboveSummary;

    protected static string $resource = SsbWalletResource::class;

    /** @return array<class-string> */
    protected function getSummaryWidgets(): array
    {
        return [SsbWalletSummaryStats::class];
    }
}
