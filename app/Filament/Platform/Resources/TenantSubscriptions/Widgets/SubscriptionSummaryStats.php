<?php

namespace App\Filament\Platform\Resources\TenantSubscriptions\Widgets;

use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionState;
use App\Filament\App\Widgets\ModuleSummaryStats;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Services\SubscriptionAccess;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;

class SubscriptionSummaryStats extends ModuleSummaryStats
{
    protected function getStats(): array
    {
        $counts = $this->subscribedSsbCounts();
        // The month is the Jakarta month; payment times are stored in UTC.
        $monthStart = CarbonImmutable::now(TenantTimezone::DEFAULT)->startOfMonth()->utc();

        $income = (int) SubscriptionInvoice::query()
            ->where('status', SubscriptionInvoiceStatus::Paid)
            ->where('paid_at', '>=', $monthStart)
            ->sum('total_amount');
        $unpaid = (int) SubscriptionInvoice::query()->unsettled()->sum('total_amount');

        return [
            $this->stat('SSB aktif', $this->countValue($counts['active']), 'Langganan berbayar atau masa gratis', Heroicon::OutlinedCheckCircle, 'success'),
            $this->stat('SSB trial', $this->countValue($counts['trial']), 'Sedang mencoba', Heroicon::OutlinedClock, 'info'),
            $this->stat('SSB terkunci', $this->countValue($counts['locked']), 'Belum membayar', Heroicon::OutlinedLockClosed, 'danger'),
            $this->stat('Pendapatan bulan ini', RupiahFormatter::format($income), 'Tagihan yang disetujui bulan ini', Heroicon::OutlinedBanknotes, 'primary'),
            $this->stat('Belum lunas', RupiahFormatter::format($unpaid), 'Termasuk yang menunggu verifikasi', Heroicon::OutlinedExclamationTriangle, 'warning'),
        ];
    }

    /** @return array{active: int, trial: int, locked: int} */
    private function subscribedSsbCounts(): array
    {
        $access = app(SubscriptionAccess::class);
        $counts = ['active' => 0, 'trial' => 0, 'locked' => 0];

        Tenant::query()
            ->whereHas('subscription')
            ->with('subscription')
            ->chunkById(200, function (Collection $tenants) use ($access, &$counts): void {
                foreach ($tenants as $tenant) {
                    $key = match (true) {
                        $access->isLocked($tenant) => 'locked',
                        $tenant->subscription->trial_ends_on !== null => 'trial',
                        $access->state($tenant) !== SubscriptionState::Unmanaged => 'active',
                        default => null,
                    };

                    if ($key !== null) {
                        $counts[$key]++;
                    }
                }
            });

        return $counts;
    }
}
