<?php

namespace App\Filament\Platform\Widgets;

use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Queries\PlatformDashboardQuery;
use App\Support\RupiahFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

class PlatformKeyStats extends ModuleSummaryStats
{
    use InteractsWithPageFilters;

    protected function getStats(): array
    {
        $query = app(PlatformDashboardQuery::class);
        $period = $query::normalizePeriod($this->pageFilters['period'] ?? null);
        $revenue = $query->revenue($period);
        $wallets = $query->wallets($period);
        $saas = $query->saas();
        $subscriptions = $query->hasSubscriptions();

        return [
            $subscriptions
                ? $this->stat('Pendapatan berulang bulanan', RupiahFormatter::format($saas['mrr']), 'Nilai per bulan dari SSB yang membayar', Heroicon::OutlinedArrowPath, 'primary')
                : $this->stat('SSB terdaftar', $this->countValue($saas['tenants']), 'Seluruh SSB di instalasi ini', Heroicon::OutlinedBuildingOffice2, 'primary'),
            $subscriptions
                ? $this->stat('SSB berlangganan', $this->countValue($saas['active'] + $saas['trial']), 'dari ' . $this->countValue($saas['tenants']) . ' SSB, ' . $this->countValue($saas['trial']) . ' masih uji coba', Heroicon::OutlinedBuildingOffice2, 'success')
                : $this->stat('Penarikan selesai', RupiahFormatter::format($wallets['paid_out']), $query::PERIODS[$period], Heroicon::OutlinedBanknotes, 'success'),
            $this->stat('Transaksi diproses', RupiahFormatter::format($revenue['volume']), $this->countValue($revenue['count']) . ' transaksi, MDR QRIS ' . RupiahFormatter::format($revenue['mdr']), Heroicon::OutlinedArrowsRightLeft, 'info'),
            $this->stat('Saldo dompet SSB', RupiahFormatter::format($wallets['balance']), 'Dana titipan, ' . RupiahFormatter::format($wallets['held']) . ' sedang ditarik', Heroicon::OutlinedWallet, 'warning'),
        ];
    }
}
