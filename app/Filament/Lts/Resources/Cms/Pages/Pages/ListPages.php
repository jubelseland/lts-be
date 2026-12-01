<?php

namespace App\Filament\Lts\Resources\Cms\Pages\Pages;

use App\Filament\Lts\Resources\Cms\Pages\PageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPages extends ListRecords
{
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => PageResource::canCreate()),
        ];
    }
}
