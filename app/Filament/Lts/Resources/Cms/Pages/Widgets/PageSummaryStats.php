<?php

namespace App\Filament\Lts\Resources\Cms\Pages\Widgets;

use App\Enums\CmsPublicationStatus;
use App\Filament\Lts\Resources\Cms\Widgets\CmsSummaryStats;
use App\Models\Page;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

class PageSummaryStats extends CmsSummaryStats
{
    protected ?string $heading = 'Ringkasan halaman';

    protected ?string $description = 'Jumlah halaman menurut status tayang saat ini.';

    /** @return array<Stat> */
    protected function getStats(): array
    {
        $lastUpdated = Page::query()->max('updated_at');

        return [
            Stat::make('Total halaman', $this->formatCount(Page::query()->count()))
                ->description('Seluruh halaman')
                ->icon('heroicon-o-document-text')
                ->color('primary'),
            Stat::make('Terbit', $this->formatCount(Page::query()->published()->count()))
                ->description('Tampil untuk publik')
                ->icon('heroicon-o-check-circle')
                ->color('success'),
            Stat::make('Terjadwal', $this->formatCount(Page::query()->scheduled()->count()))
                ->description('Terbit pada jadwalnya')
                ->icon('heroicon-o-clock')
                ->color('warning'),
            Stat::make('Draft', $this->formatCount(Page::query()->where('status', CmsPublicationStatus::Draft->value)->count()))
                ->description('Belum diterbitkan')
                ->icon('heroicon-o-pencil-square')
                ->color('gray'),
            Stat::make('Arsip', $this->formatCount(Page::query()->where('status', CmsPublicationStatus::Archived->value)->count()))
                ->description('Tidak lagi ditampilkan')
                ->icon('heroicon-o-archive-box')
                ->color('gray'),
            Stat::make('Terakhir diubah', $lastUpdated === null ? '—' : Carbon::parse($lastUpdated)->diffForHumans())
                ->description('Perubahan halaman terbaru')
                ->icon('heroicon-o-arrow-path')
                ->color('info'),
        ];
    }
}
