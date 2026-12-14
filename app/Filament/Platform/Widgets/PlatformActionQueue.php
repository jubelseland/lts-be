<?php

namespace App\Filament\Platform\Widgets;

use App\Filament\Platform\Pages\WalletReconciliation;
use App\Filament\Platform\Resources\SsbWithdrawals\SsbWithdrawalResource;
use App\Filament\Platform\Resources\StudentPaymentVerifications\StudentPaymentVerificationResource;
use App\Filament\Platform\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use App\Queries\PlatformDashboardQuery;
use App\Support\RupiahFormatter;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;

class PlatformActionQueue extends Widget
{
    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';

    protected string $view = 'filament.platform.widgets.action-queue';

    /** @return array{items: list<array{label: string, count: int, note: string, icon: Heroicon, url: string, tone: string}>, waiting: int} */
    protected function getViewData(): array
    {
        $query = app(PlatformDashboardQuery::class);
        $queue = $query->actionQueue();
        $items = [];

        if ($query->hasSubscriptions()) {
            $items[] = $this->item('Bukti langganan diperiksa', $queue['subscription_proofs'], 'Pembayaran paket dari SSB', Heroicon::OutlinedDocumentCheck, SubscriptionInvoiceResource::getUrl());
        }

        $items[] = $this->item('Bukti tagihan siswa diperiksa', $queue['student_proofs'], 'Pembayaran QRIS dari siswa', Heroicon::OutlinedClipboardDocumentCheck, StudentPaymentVerificationResource::getUrl());
        $items[] = $this->item('Penarikan menunggu transfer', $queue['withdrawals'], RupiahFormatter::format($queue['withdrawal_amount']) . ' harus ditransfer', Heroicon::OutlinedBanknotes, SsbWithdrawalResource::getUrl());
        $items[] = $this->item('Selisih dompet', $queue['wallet_issues'], $queue['wallet_issues'] === 0 ? 'Buku besar cocok dengan saldo' : 'Periksa rekonsiliasi', Heroicon::OutlinedScale, WalletReconciliation::getUrl(), 'alert');

        return [
            'items' => $items,
            'waiting' => array_sum(array_column($items, 'count')),
        ];
    }

    /** @return array{label: string, count: int, note: string, icon: Heroicon, url: string, tone: string} */
    private function item(string $label, int $count, string $note, Heroicon $icon, string $url, string $tone = 'waiting'): array
    {
        return [
            'label' => $label,
            'count' => $count,
            'note' => $note,
            'icon' => $icon,
            'url' => $url,
            'tone' => $count === 0 ? 'clear' : $tone,
        ];
    }
}
