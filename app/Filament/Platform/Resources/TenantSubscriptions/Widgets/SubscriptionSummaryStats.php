<?php

namespace App\Filament\Platform\Resources\TenantSubscriptions\Widgets;

use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Filament\Platform\Resources\TenantSubscriptions\Pages\ListTenantSubscriptions;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Services\SubscriptionAccess;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Concerns\InteractsWithPageTable;

/** Figures of the SSBs left by the filters above, whichever tab is open. */
class SubscriptionSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable;

    protected function getTablePage(): string
    {
        return ListTenantSubscriptions::class;
    }

    protected function getStats(): array
    {
        $page = $this->getTablePageInstance();
        $page->activeTab = null;

        $tenantIds = $page->getFilteredSortedTableQuery()->reorder()->pluck('tenants.id')->map(fn (mixed $id): string => (string) $id)->all();
        $groups = array_map(
            fn (array $ids): int => count(array_intersect($ids, $tenantIds)),
            app(SubscriptionAccess::class)->tenantGroups(),
        );
        $without = Tenant::query()->whereKey($tenantIds)->whereDoesntHave('subscription')->count();
        // The month is the Jakarta month; payment times are stored in UTC.
        $monthStart = CarbonImmutable::now(TenantTimezone::DEFAULT)->startOfMonth()->utc();

        $income = (int) SubscriptionInvoice::query()
            ->whereIn('tenant_id', $tenantIds)
            ->where('status', SubscriptionInvoiceStatus::Paid)
            ->where('paid_at', '>=', $monthStart)
            ->sum('total_amount');
        $unpaid = (int) SubscriptionInvoice::query()->whereIn('tenant_id', $tenantIds)->unsettled()->sum('total_amount');

        return [
            $this->stat('SSB aktif', $this->countValue($groups['active']), 'Langganan berbayar atau masa gratis', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('SSB trial', $this->countValue($groups['trial']), 'Sedang mencoba', Heroicon::OutlinedClock, 'info'),
            $this->stat('SSB terkunci', $this->countValue($groups['locked']), 'Belum membayar', Heroicon::OutlinedLockClosed, 'danger'),
            $this->stat('Belum diberi paket', $this->countValue($without), 'Tidak ditagih dan tidak dikunci', Heroicon::OutlinedMinusCircle, 'gray'),
            $this->stat('Pendapatan bulan ini', RupiahFormatter::format($income), 'Tagihan yang disetujui bulan ini', Heroicon::OutlinedBanknotes, 'primary'),
            $this->stat('Belum lunas', RupiahFormatter::format($unpaid), 'Termasuk yang menunggu verifikasi', Heroicon::OutlinedExclamationTriangle, 'warning'),
        ];
    }
}
