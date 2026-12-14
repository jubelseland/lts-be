<?php

namespace App\Filament\Platform\Resources\StudentPaymentVerifications\Pages;

use App\Filament\Platform\Concerns\HasFiltersAboveSummary;
use App\Filament\Platform\Resources\StudentPaymentVerifications\StudentPaymentVerificationResource;
use App\Filament\Platform\Resources\StudentPaymentVerifications\Widgets\StudentPaymentSummaryStats;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListStudentPaymentVerifications extends ListRecords
{
    use ExposesTableToWidgets;
    use HasFiltersAboveSummary;

    protected static string $resource = StudentPaymentVerificationResource::class;

    /** @return array<class-string> */
    protected function getSummaryWidgets(): array
    {
        return [StudentPaymentSummaryStats::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->icon(Heroicon::OutlinedRectangleStack),
            'pending' => $this->statusTab('Perlu diverifikasi', 'pending', Heroicon::OutlinedClock, 'warning'),
            'approved' => $this->statusTab('Disetujui', 'paid', Heroicon::OutlinedCheckCircle, 'success'),
            'rejected' => $this->statusTab('Ditolak', 'failed', Heroicon::OutlinedXCircle, 'danger'),
        ];
    }

    private function statusTab(string $label, string $status, Heroicon $icon, string $color): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->badge(fn (): int => StudentPaymentVerificationResource::getEloquentQuery()->reorder()->where('status', $status)->count())
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));
    }
}
