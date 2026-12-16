<?php

namespace App\Filament\Lts\Resources\Cms\EcosystemPartners\Pages;

use App\Filament\Lts\Resources\Cms\EcosystemPartners\EcosystemPartnerResource;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\Widgets\EcosystemPartnerSummaryStats;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEcosystemPartners extends ListRecords
{
    protected static string $resource = EcosystemPartnerResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            EcosystemPartnerSummaryStats::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => EcosystemPartnerResource::canCreate()),
        ];
    }
}
