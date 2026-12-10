<?php

namespace App\Filament\Platform\Resources\SsbWallets\Widgets;

use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Filament\Platform\Resources\SsbWallets\Pages\ListSsbWallets;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Support\RupiahFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Illuminate\Database\Query\Builder;

class SsbWalletSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListSsbWallets::class;
    }

    protected function getStats(): array
    {
        $walletQuery = $this->getPageTableQuery()->reorder()->toBase();
        $walletIds = (clone $walletQuery)->select('ssb_wallets.id');

        $wallets = (clone $walletQuery)
            ->selectRaw('count(*) as total, sum(balance_amount) as balance, sum(case when balance_amount > 0 then 1 else 0 end) as funded')
            ->first();

        $received = (int) SsbWalletEntry::query()
            ->whereIn('ssb_wallet_id', $walletIds)
            ->where('direction', SsbWalletEntry::DIRECTION_CREDIT)
            ->where('source_type', SsbWalletEntry::SOURCE_STUDENT_PAYMENT)
            ->sum('amount');

        $pendingWithdrawals = $this->withdrawalTotals($walletIds, SsbWithdrawal::STATUS_REQUESTED);
        $paidWithdrawals = $this->withdrawalTotals($walletIds, SsbWithdrawal::STATUS_PAID);

        $total = (int) ($wallets->total ?? 0);

        return [
            $this->stat('Total saldo dompet', RupiahFormatter::format((int) ($wallets->balance ?? 0)), $this->countValue($total) . ' dompet SSB', Heroicon::OutlinedWallet, 'primary'),
            $this->stat('SSB punya saldo', $this->countValue((int) ($wallets->funded ?? 0)), 'dari ' . $this->countValue($total) . ' dompet SSB', Heroicon::OutlinedBuildingLibrary, 'info'),
            $this->stat('Masuk dari siswa', RupiahFormatter::format($received), 'Pembayaran tagihan yang disetujui', Heroicon::OutlinedArrowDownTray, 'success'),
            $this->stat('Penarikan menunggu', RupiahFormatter::format($pendingWithdrawals['amount']), $this->countValue($pendingWithdrawals['count']) . ' permintaan perlu diproses', Heroicon::OutlinedClock, 'warning'),
            $this->stat('Sudah ditarik', RupiahFormatter::format($paidWithdrawals['amount']), $this->countValue($paidWithdrawals['count']) . ' penarikan selesai', Heroicon::OutlinedBanknotes, 'gray'),
        ];
    }

    /**
     * @return array{count: int, amount: int}
     */
    private function withdrawalTotals(Builder $walletIds, string $status): array
    {
        $row = SsbWithdrawal::query()
            ->whereIn('ssb_wallet_id', $walletIds)
            ->where('status', $status)
            ->toBase()
            ->selectRaw('count(*) as total, sum(amount) as amount')
            ->first();

        return ['count' => (int) ($row->total ?? 0), 'amount' => (int) ($row->amount ?? 0)];
    }
}
