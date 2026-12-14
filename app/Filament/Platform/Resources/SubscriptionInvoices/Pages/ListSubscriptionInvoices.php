<?php

namespace App\Filament\Platform\Resources\SubscriptionInvoices\Pages;

use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\Platform\Concerns\HasFiltersAboveSummary;
use App\Filament\Platform\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use App\Filament\Platform\Resources\SubscriptionInvoices\Widgets\SubscriptionInvoiceSummaryStats;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListSubscriptionInvoices extends ListRecords
{
    use ExposesTableToWidgets;
    use HasFiltersAboveSummary;

    protected static string $resource = SubscriptionInvoiceResource::class;

    /** @return array<class-string> */
    protected function getSummaryWidgets(): array
    {
        return [SubscriptionInvoiceSummaryStats::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')->icon(Heroicon::OutlinedRectangleStack),
            'pending' => $this->statusTab('Perlu diverifikasi', SubscriptionInvoiceStatus::PendingVerification, Heroicon::OutlinedClock),
            'open' => $this->statusTab('Belum dibayar', SubscriptionInvoiceStatus::Open, Heroicon::OutlinedExclamationTriangle),
            'paid' => $this->statusTab('Lunas', SubscriptionInvoiceStatus::Paid, Heroicon::OutlinedCheckCircle),
            'cancelled' => $this->statusTab('Dibatalkan', SubscriptionInvoiceStatus::Cancelled, Heroicon::OutlinedXCircle),
        ];
    }

    private function statusTab(string $label, SubscriptionInvoiceStatus $status, Heroicon $icon): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->badge(fn (): int => SubscriptionInvoiceResource::getEloquentQuery()->reorder()->where('status', $status)->count())
            ->badgeColor($status->getColor())
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));
    }
}
