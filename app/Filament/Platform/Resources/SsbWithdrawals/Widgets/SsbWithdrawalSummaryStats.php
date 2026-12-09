<?php

namespace App\Filament\Platform\Resources\SsbWithdrawals\Widgets;

use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Filament\Platform\Resources\SsbWithdrawals\Pages\ListSsbWithdrawals;
use App\Models\SsbWithdrawal;
use App\Support\RupiahFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use stdClass;

class SsbWithdrawalSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListSsbWithdrawals::class;
    }

    protected function getStats(): array
    {
        $page = $this->getTablePageInstance();
        $page->activeTab = null;

        $totals = $page->getFilteredSortedTableQuery()
            ->reorder()
            ->toBase()
            ->selectRaw('status, count(*) as total, sum(amount) as amount')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $requested = $totals->get(SsbWithdrawal::STATUS_REQUESTED);
        $paid = $totals->get(SsbWithdrawal::STATUS_PAID);
        $rejected = $totals->get(SsbWithdrawal::STATUS_REJECTED);
        $cancelled = $totals->get(SsbWithdrawal::STATUS_CANCELLED);

        return [
            $this->stat('Menunggu transfer', $this->countValue($this->count($requested)), RupiahFormatter::format($this->amount($requested)) . ' perlu ditransfer', Heroicon::OutlinedClock, 'warning'),
            $this->stat('Sudah ditransfer', $this->countValue($this->count($paid)), RupiahFormatter::format($this->amount($paid)) . ' sudah dikirim ke SSB', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('Ditolak', $this->countValue($this->count($rejected)), RupiahFormatter::format($this->amount($rejected)) . ' dikembalikan ke dompet', Heroicon::OutlinedXCircle, 'danger'),
            $this->stat('Dibatalkan SSB', $this->countValue($this->count($cancelled)), RupiahFormatter::format($this->amount($cancelled)) . ' dikembalikan ke dompet', Heroicon::OutlinedArrowUturnLeft, 'gray'),
        ];
    }

    private function count(?stdClass $row): int
    {
        return $row instanceof stdClass ? (int) $row->total : 0;
    }

    private function amount(?stdClass $row): int
    {
        return $row instanceof stdClass ? (int) $row->amount : 0;
    }
}
