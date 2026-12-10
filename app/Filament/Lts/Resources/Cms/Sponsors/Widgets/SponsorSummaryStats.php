<?php

namespace App\Filament\Lts\Resources\Cms\Sponsors\Widgets;

use App\Enums\DisplayWindowStatus;
use App\Filament\Lts\Resources\Cms\Widgets\CmsSummaryStats;
use App\Models\Sponsor;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SponsorSummaryStats extends CmsSummaryStats
{
    protected ?string $heading = 'Ringkasan sponsor';

    protected ?string $description = 'Jumlah sponsor menurut periode tayang dan penempatannya saat ini.';

    /** @return array<Stat> */
    protected function getStats(): array
    {
        return [
            Stat::make('Total sponsor', $this->formatCount(Sponsor::query()->count()))
                ->description('Seluruh sponsor')
                ->icon('heroicon-o-building-storefront')
                ->color('primary'),
            Stat::make('Tayang sekarang', $this->formatCount(Sponsor::query()->withDisplayWindowStatus(DisplayWindowStatus::Live)->count()))
                ->description('Aktif dan dalam periode')
                ->icon('heroicon-o-play')
                ->color('success'),
            Stat::make('Mitra utama', $this->formatCount(Sponsor::query()->withDisplayWindowStatus(DisplayWindowStatus::Live)->where('show_in_ecosystem_strip', true)->count()))
                ->description('Tampil di strip mitra utama')
                ->icon('heroicon-o-star')
                ->color('warning'),
            Stat::make('Bagian sponsor', $this->formatCount(Sponsor::query()->withDisplayWindowStatus(DisplayWindowStatus::Live)->where('show_in_sponsors_section', true)->count()))
                ->description('Tampil di bagian sponsor')
                ->icon('heroicon-o-squares-2x2')
                ->color('info'),
            Stat::make('Kedaluwarsa', $this->formatCount(Sponsor::query()->withDisplayWindowStatus(DisplayWindowStatus::Expired)->count()))
                ->description('Periode tayang sudah lewat')
                ->icon('heroicon-o-archive-box')
                ->color('gray'),
            Stat::make('Nonaktif', $this->formatCount(Sponsor::query()->withDisplayWindowStatus(DisplayWindowStatus::Inactive)->count()))
                ->description('Dimatikan manual')
                ->icon('heroicon-o-eye-slash')
                ->color('gray'),
        ];
    }
}
