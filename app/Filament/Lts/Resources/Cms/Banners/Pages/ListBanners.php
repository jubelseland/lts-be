<?php

namespace App\Filament\Lts\Resources\Cms\Banners\Pages;

use App\Filament\Lts\Resources\Cms\Banners\BannerResource;
use App\Filament\Lts\Resources\Cms\Banners\Widgets\BannerSummaryStats;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBanners extends ListRecords
{
    protected static string $resource = BannerResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            BannerSummaryStats::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->visible(fn (): bool => BannerResource::canCreate()),
        ];
    }
}
