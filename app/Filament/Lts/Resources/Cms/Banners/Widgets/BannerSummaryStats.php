<?php

namespace App\Filament\Lts\Resources\Cms\Banners\Widgets;

use App\Enums\DisplayWindowStatus;
use App\Filament\Lts\Resources\Cms\Widgets\CmsSummaryStats;
use App\Models\Banner;
use Filament\Widgets\StatsOverviewWidget\Stat;

class BannerSummaryStats extends CmsSummaryStats
{
    protected ?string $heading = 'Ringkasan banner';

    protected ?string $description = 'Jumlah banner menurut periode tayangnya saat ini.';

    /** @return array<Stat> */
    protected function getStats(): array
    {
        return [
            Stat::make('Total banner', $this->formatCount(Banner::query()->count()))
                ->description('Seluruh banner')
                ->icon('heroicon-o-photo')
                ->color('primary'),
            Stat::make('Tayang sekarang', $this->formatCount(Banner::query()->withDisplayWindowStatus(DisplayWindowStatus::Live)->count()))
                ->description('Aktif dan dalam periode')
                ->icon('heroicon-o-play')
                ->color('success'),
            Stat::make('Segera berakhir', $this->formatCount(Banner::query()->endingWithinDays(7)->count()))
                ->description('Berakhir dalam 7 hari')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('warning'),
            Stat::make('Terjadwal', $this->formatCount(Banner::query()->withDisplayWindowStatus(DisplayWindowStatus::Upcoming)->count()))
                ->description('Belum mulai tayang')
                ->icon('heroicon-o-clock')
                ->color('info'),
            Stat::make('Kedaluwarsa', $this->formatCount(Banner::query()->withDisplayWindowStatus(DisplayWindowStatus::Expired)->count()))
                ->description('Periode tayang sudah lewat')
                ->icon('heroicon-o-archive-box')
                ->color('gray'),
            Stat::make('Nonaktif', $this->formatCount(Banner::query()->withDisplayWindowStatus(DisplayWindowStatus::Inactive)->count()))
                ->description('Dimatikan manual')
                ->icon('heroicon-o-eye-slash')
                ->color('gray'),
        ];
    }
}
