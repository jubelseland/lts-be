<?php

namespace App\Filament\Platform\Resources\SsbWithdrawals\Pages;

use App\Filament\Platform\Concerns\HasFiltersAboveSummary;
use App\Filament\Platform\Resources\SsbWithdrawals\SsbWithdrawalResource;
use App\Filament\Platform\Resources\SsbWithdrawals\Widgets\SsbWithdrawalSummaryStats;
use App\Models\SsbWithdrawal;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListSsbWithdrawals extends ListRecords
{
    use ExposesTableToWidgets;
    use HasFiltersAboveSummary;

    protected static string $resource = SsbWithdrawalResource::class;

    /** @return array<class-string> */
    protected function getSummaryWidgets(): array
    {
        return [SsbWithdrawalSummaryStats::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')->icon(Heroicon::OutlinedRectangleStack),
            'requested' => $this->statusTab('Menunggu transfer', SsbWithdrawal::STATUS_REQUESTED, Heroicon::OutlinedClock, 'warning'),
            'paid' => $this->statusTab('Sudah ditransfer', SsbWithdrawal::STATUS_PAID, Heroicon::OutlinedCheckCircle, 'success'),
            'rejected' => $this->statusTab('Ditolak', SsbWithdrawal::STATUS_REJECTED, Heroicon::OutlinedXCircle, 'danger'),
            'cancelled' => $this->statusTab('Dibatalkan', SsbWithdrawal::STATUS_CANCELLED, Heroicon::OutlinedArrowUturnLeft, 'gray'),
        ];
    }

    private function statusTab(string $label, string $status, Heroicon $icon, string $color): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->badge(fn (): int => SsbWithdrawalResource::getEloquentQuery()->reorder()->where('status', $status)->count())
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));
    }
}
