<?php

namespace App\Filament\Platform\Resources\TenantSubscriptions\Pages;

use App\Filament\Platform\Concerns\HasFiltersAboveSummary;
use App\Filament\Platform\Resources\TenantSubscriptions\TenantSubscriptionResource;
use App\Filament\Platform\Resources\TenantSubscriptions\Widgets\SubscriptionSummaryStats;
use App\Services\SubscriptionAccess;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListTenantSubscriptions extends ListRecords
{
    use ExposesTableToWidgets;
    use HasFiltersAboveSummary;

    protected static string $resource = TenantSubscriptionResource::class;

    /** @var array<string, list<string>>|null */
    private ?array $groups = null;

    /** States are worked out again for every render, so an action just taken shows in the tabs. */
    public function rendering(): void
    {
        $this->groups = null;
    }

    /** @return array<class-string> */
    protected function getSummaryWidgets(): array
    {
        return [SubscriptionSummaryStats::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')->icon(Heroicon::OutlinedRectangleStack),
            'active' => $this->groupTab('Aktif', 'active', Heroicon::OutlinedCheckCircle, 'success'),
            'trial' => $this->groupTab('Trial', 'trial', Heroicon::OutlinedClock, 'info'),
            'ending' => $this->groupTab('Segera habis', 'ending', Heroicon::OutlinedExclamationTriangle, 'warning'),
            'locked' => $this->groupTab('Terkunci', 'locked', Heroicon::OutlinedLockClosed, 'danger'),
            'none' => Tab::make('Belum diberi paket')
                ->icon(Heroicon::OutlinedMinusCircle)
                ->badge(fn (): int => TenantSubscriptionResource::getEloquentQuery()->whereDoesntHave('subscription')->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereDoesntHave('subscription')),
        ];
    }

    private function groupTab(string $label, string $group, Heroicon $icon, string $color): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->badge(fn (): int => count($this->tenantIdsIn($group)))
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('tenants.id', $this->tenantIdsIn($group)));
    }

    /** @return list<string> */
    private function tenantIdsIn(string $group): array
    {
        $this->groups ??= app(SubscriptionAccess::class)->tenantGroups();

        return $this->groups[$group];
    }
}
