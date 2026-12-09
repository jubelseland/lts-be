<?php

namespace App\Filament\Lts\Resources\Cms\NewsArticles\Widgets;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\Widgets\CmsSummaryStats;
use App\Models\NewsArticle;
use App\Models\NewsArticleView;
use Filament\Widgets\StatsOverviewWidget\Stat;

class NewsArticleSummaryStats extends CmsSummaryStats
{
    protected ?string $heading = 'Ringkasan berita';

    protected ?string $description = 'Jumlah berita menurut status tayang saat ini.';

    /** @return array<Stat> */
    protected function getStats(): array
    {
        return [
            Stat::make('Total berita', $this->formatCount(NewsArticle::query()->count()))
                ->description('Seluruh berita')
                ->icon('heroicon-o-newspaper')
                ->color('primary'),
            Stat::make('Terbit', $this->formatCount(NewsArticle::query()->published()->count()))
                ->description('Tampil untuk publik')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Terjadwal', $this->formatCount(NewsArticle::query()->scheduled()->count()))
                ->description('Terbit pada jadwalnya')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Draft', $this->formatCount(NewsArticle::query()->where('status', CmsPublicationStatus::Draft->value)->count()))
                ->description('Belum diterbitkan')
                ->icon('heroicon-o-pencil-square')
                ->color('gray'),
            Stat::make('Arsip', $this->formatCount(NewsArticle::query()->where('status', CmsPublicationStatus::Archived->value)->count()))
                ->description('Tidak lagi ditampilkan')
                ->icon('heroicon-o-archive-box')
                ->color('gray'),
            Stat::make('Total dibaca', $this->formatCount(NewsArticleView::query()->count()))
                ->description('Kunjungan ke semua berita')
                ->icon('heroicon-o-eye')
                ->color('info'),
        ];
    }
}
