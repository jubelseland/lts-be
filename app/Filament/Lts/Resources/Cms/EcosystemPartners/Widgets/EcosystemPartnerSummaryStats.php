<?php

namespace App\Filament\Lts\Resources\Cms\EcosystemPartners\Widgets;

use App\Enums\DisplayWindowStatus;
use App\Filament\Lts\Resources\Cms\Widgets\CmsSummaryStats;
use App\Models\EcosystemPartner;
use Filament\Widgets\StatsOverviewWidget\Stat;

class EcosystemPartnerSummaryStats extends CmsSummaryStats
{
    protected ?string $heading = 'Ringkasan mitra ekosistem';

    protected ?string $description = 'Jumlah mitra pada strip ekosistem menurut periode tayangnya saat ini.';

    /** @return array<Stat> */
    protected function getStats(): array
    {
        return [
            Stat::make('Total mitra', $this->formatCount(EcosystemPartner::query()->count()))
                ->description('Seluruh mitra ekosistem')
                ->icon('heroicon-o-building-storefront')
                ->color('primary'),
            Stat::make('Tayang sekarang', $this->formatCount(EcosystemPartner::query()->withDisplayWindowStatus(DisplayWindowStatus::Live)->count()))
                ->description('Aktif dan dalam periode')
                ->icon('heroicon-o-play')
                ->color('success'),
            Stat::make('Kedaluwarsa', $this->formatCount(EcosystemPartner::query()->withDisplayWindowStatus(DisplayWindowStatus::Expired)->count()))
                ->description('Periode tayang sudah lewat')
                ->icon('heroicon-o-archive-box')
                ->color('gray'),
            Stat::make('Nonaktif', $this->formatCount(EcosystemPartner::query()->withDisplayWindowStatus(DisplayWindowStatus::Inactive)->count()))
                ->description('Dimatikan manual')
                ->icon('heroicon-o-eye-slash')
                ->color('gray'),
        ];
    }
}
