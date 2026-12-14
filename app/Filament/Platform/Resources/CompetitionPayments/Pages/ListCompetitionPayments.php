<?php

namespace App\Filament\Platform\Resources\CompetitionPayments\Pages;

use App\Enums\CompetitionPaymentStatus;
use App\Filament\Platform\Concerns\HasFiltersAboveSummary;
use App\Filament\Platform\Resources\CompetitionPayments\CompetitionPaymentResource;
use App\Filament\Platform\Resources\CompetitionPayments\Widgets\CompetitionPaymentSummaryStats;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListCompetitionPayments extends ListRecords
{
    use ExposesTableToWidgets;
    use HasFiltersAboveSummary;

    protected static string $resource = CompetitionPaymentResource::class;

    /** @return array<class-string> */
    protected function getSummaryWidgets(): array
    {
        return [CompetitionPaymentSummaryStats::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')->icon(Heroicon::OutlinedRectangleStack),
            CompetitionPaymentStatus::PendingVerification->value => $this->statusTab(CompetitionPaymentStatus::PendingVerification, Heroicon::OutlinedClock),
            CompetitionPaymentStatus::Verified->value => $this->statusTab(CompetitionPaymentStatus::Verified, Heroicon::OutlinedCheckCircle),
            CompetitionPaymentStatus::Rejected->value => $this->statusTab(CompetitionPaymentStatus::Rejected, Heroicon::OutlinedXCircle),
        ];
    }

    private function statusTab(CompetitionPaymentStatus $status, Heroicon $icon): Tab
    {
        return Tab::make($status->getLabel())
            ->icon($icon)
            ->badge(fn (): int => CompetitionPaymentResource::getEloquentQuery()->where('status', $status->value)->count())
            ->badgeColor($status->getColor())
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status->value));
    }
}
