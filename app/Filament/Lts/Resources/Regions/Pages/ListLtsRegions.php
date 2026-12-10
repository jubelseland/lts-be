<?php

namespace App\Filament\Lts\Resources\Regions\Pages;

use App\Filament\Lts\Resources\Regions\LtsRegionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListLtsRegions extends ListRecords
{
    protected static string $resource = LtsRegionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->visible(fn (): bool => LtsRegionResource::canCreate())];
    }
}
