<?php

namespace App\Filament\Lts\Resources\Cms\NewsArticles\Pages;

use App\Filament\Lts\Resources\Cms\NewsArticles\NewsArticleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListNewsArticles extends ListRecords
{
    protected static string $resource = NewsArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => NewsArticleResource::canCreate()),
        ];
    }
}
