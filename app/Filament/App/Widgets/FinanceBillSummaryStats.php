<?php

namespace App\Filament\App\Widgets;

use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\FinanceBills\Pages\ManageFinanceBills;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Contracts\HasTable;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FinanceBillSummaryStats extends ModuleSummaryStats
{
    use InteractsWithPageTable {
        getTablePageInstance as protected baseGetTablePageInstance;
    }

    public string $periodFilter = 'month';

    public ?string $dateFrom = null;

    public ?string $dateUntil = null;

    public ?string $statusFilter = null;

    public ?string $billTypeFilter = null;

    public ?string $ageClassFilter = null;

    public ?string $squadFilter = null;

    public ?string $dueDateFrom = null;

    public ?string $dueDateUntil = null;

    protected string $view = 'filament.app.widgets.finance-bill-summary-stats';

    /** @return array<string, string> */
    public static function periodOptions(): array
    {
        return FinanceBillResource::periodOptions();
    }

    public function mount(): void
    {
        $this->hydrateFiltersFromTableFilters();
    }

    public function updatedTableFilters(): void
    {
        unset($this->tablePage);
        $this->hydrateFiltersFromTableFilters();
    }

    public function updated(string $property): void
    {
        $filterProperties = [
            'periodFilter',
            'dateFrom',
            'dateUntil',
            'statusFilter',
            'billTypeFilter',
            'ageClassFilter',
            'squadFilter',
            'dueDateFrom',
            'dueDateUntil',
        ];

        if (! in_array($property, $filterProperties, true)) {
            return;
        }

        if ($property === 'periodFilter' && $this->periodFilter !== 'custom') {
            $this->dateFrom = null;
            $this->dateUntil = null;
        }

        unset($this->tablePage);
        $this->dispatch('finance-bill-filters-updated', filters: $this->toTableFilters());
    }

    public function resetUnifiedFilters(): void
    {
        $this->periodFilter = 'month';
        $this->dateFrom = null;
        $this->dateUntil = null;
        $this->statusFilter = null;
        $this->billTypeFilter = null;
        $this->ageClassFilter = null;
        $this->squadFilter = null;
        $this->dueDateFrom = null;
        $this->dueDateUntil = null;

        unset($this->tablePage);
        $this->dispatch('finance-bill-filters-updated', filters: $this->toTableFilters());
    }

    protected function getTablePage(): string
    {
        return ManageFinanceBills::class;
    }

    protected function getTablePageInstance(): HasTable
    {
        $page = $this->baseGetTablePageInstance();

        if ($page instanceof ManageFinanceBills) {
            $page->tableFilters = $this->effectiveTableFilters();
        }

        return $page;
    }

    /**
     * @return array{
     *     cards: list<array{label: mixed, value: mixed, description: mixed, tone: string, icon: mixed, badge: string}>,
     *     periodOptions: array<string, string>,
     *     statusOptions: array<string, string>,
     *     billTypeOptions: array<string, string>,
     *     ageClassOptions: array<string, string>,
     *     squadOptions: array<string, string>,
     *     periodLabel: string,
     *     periodFilter: string,
     *     hasCustomFilters: bool,
     * }
     */
    protected function getViewData(): array
    {
        $periodLabel = $this->activePeriodLabel();
        $base = parent::getViewData();

        return [
            'cards' => array_map(
                static fn (array $card): array => [
                    ...$card,
                    'badge' => 'Periode: ' . $periodLabel,
                ],
                $base['cards'],
            ),
            'periodOptions' => FinanceBillResource::periodOptions(),
            'statusOptions' => FinanceBillResource::statusOptions(),
            'billTypeOptions' => FinanceBillResource::billTypeOptions(),
            'ageClassOptions' => FinanceBillResource::ageClassOptions(),
            'squadOptions' => FinanceBillResource::squadOptions(),
            'periodLabel' => $periodLabel,
            'periodFilter' => $this->normalizedPeriodFilter(),
            'hasCustomFilters' => $this->hasCustomFilters(),
        ];
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null) {
            return [];
        }

        $user = auth()->user();
        $timezone = TenantTimezone::forUser($user instanceof User ? $user : null);
        $today = TenantTimezone::todayForUser($user instanceof User ? $user : null);
        $filters = $this->effectiveTableFilters();

        $baseQuery = $this->getPageTableQuery()
            ->where('finance_bills.tenant_id', $tenantId)
            ->where('finance_bills.status', '!=', 'cancelled');

        /** @var Collection<int, FinanceBill> $bills */
        $bills = (clone $baseQuery)
            ->withSum('payments', 'amount_paid')
            ->get(['finance_bills.id', 'finance_bills.status', 'finance_bills.amount_due', 'finance_bills.discount_amount', 'finance_bills.due_date']);

        $billIds = $bills->pluck('id')->map(static fn (mixed $id): string => (string) $id)->all();
        $paidCount = $bills->where('status', 'paid')->count();
        $unpaidBills = $bills->whereIn('status', ['issued', 'partially_paid', 'overdue'])->values();
        $unpaidCount = $unpaidBills->count();
        $totalActiveCount = $bills->count();

        $pendingAttempts = $billIds === []
            ? collect()
            : FinancePaymentAttempt::query()
                ->where('tenant_id', $tenantId)
                ->where('status', 'pending')
                ->whereIn('finance_bill_id', $billIds)
                ->get(['id', 'finance_bill_id', 'amount']);
        $pendingVerificationCount = $pendingAttempts->count();
        $pendingVerificationAmount = (float) $pendingAttempts->sum('amount');
        $billIdsWithPendingAttempt = $pendingAttempts
            ->pluck('finance_bill_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        $outstandingForBill = static function (FinanceBill $bill): float {
            if ($bill->status === 'paid') {
                return 0.0;
            }

            $paid = (float) ($bill->getAttribute('payments_sum_amount_paid') ?? 0);

            return max((float) $bill->amount_due - $paid, 0.0);
        };

        $withoutActiveAttemptBills = $unpaidBills->filter(
            static fn (FinanceBill $bill): bool => ! in_array((string) $bill->getKey(), $billIdsWithPendingAttempt, true),
        );
        $withoutActiveAttemptCount = $withoutActiveAttemptBills->count();
        $withoutActiveAttemptOutstanding = (float) $withoutActiveAttemptBills->sum($outstandingForBill);

        $overdueBills = $unpaidBills->filter(
            static fn (FinanceBill $bill): bool => $bill->status === 'overdue'
                || ($bill->due_date !== null && $bill->due_date->toDateString() < $today->toDateString()),
        );
        $overdueCount = $overdueBills->count();
        $overdueAmount = (float) $overdueBills->sum($outstandingForBill);

        $totalIssuedAmount = (float) $bills->sum(static fn (FinanceBill $bill): float => (float) $bill->amount_due);
        $totalScholarshipDiscount = (float) $bills->sum(static fn (FinanceBill $bill): float => (float) $bill->discount_amount);
        $totalOutstandingAmount = (float) $bills->sum($outstandingForBill);
        $totalReceivedAmount = $this->receivedAmount($tenantId, $filters, $bills, $timezone);

        return [
            $this->stat(
                'Total tagihan aktif',
                $this->countValue($totalActiveCount),
                $this->countValue($unpaidCount) . ' belum lunas · ' . $this->countValue($paidCount) . ' selesai',
                Heroicon::OutlinedRectangleStack,
                'primary',
            ),
            $this->stat(
                'Belum ada pengajuan aktif',
                $this->countValue($withoutActiveAttemptCount),
                $this->moneyValue($withoutActiveAttemptOutstanding) . ' sisa belum dibayar',
                Heroicon::OutlinedClock,
                $withoutActiveAttemptCount > 0 ? 'warning' : 'success',
            ),
            $this->stat(
                'Menunggu verifikasi',
                $this->countValue($pendingVerificationCount),
                $this->moneyValue($pendingVerificationAmount) . ' perlu ditinjau',
                Heroicon::OutlinedReceiptPercent,
                $pendingVerificationCount > 0 ? 'warning' : 'success',
            ),
            $this->stat(
                'Jatuh tempo',
                $this->countValue($overdueCount),
                $this->moneyValue($overdueAmount) . ' sisa terlambat',
                Heroicon::OutlinedExclamationTriangle,
                $overdueCount > 0 ? 'danger' : 'success',
            ),
            $this->stat(
                'Nilai tagihan diterbitkan',
                $this->moneyValue($totalIssuedAmount),
                $totalScholarshipDiscount > 0
                    ? 'Setelah potongan beasiswa ' . $this->moneyValue($totalScholarshipDiscount)
                    : 'Nominal tagihan aktif pada periode ini',
                Heroicon::OutlinedBanknotes,
                'primary',
            ),
            $this->stat(
                'Pembayaran diterima',
                $this->moneyValue($totalReceivedAmount),
                'Dana yang diselesaikan pada periode ini',
                Heroicon::OutlinedCheckCircle,
                'success',
            ),
            $this->stat(
                'Sisa tagihan aktif',
                $this->moneyValue($totalOutstandingAmount),
                'Belum dibayar dari tagihan aktif',
                Heroicon::OutlinedClock,
                $totalOutstandingAmount > 0 ? 'warning' : 'success',
            ),
            $this->stat(
                'Nominal menunggu verifikasi',
                $this->moneyValue($pendingVerificationAmount),
                $this->countValue($pendingVerificationCount) . ' pengajuan perlu ditinjau',
                Heroicon::OutlinedReceiptPercent,
                $pendingVerificationCount > 0 ? 'warning' : 'success',
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  Collection<int, FinanceBill>  $periodBills
     */
    private function receivedAmount(string $tenantId, array $filters, Collection $periodBills, string $timezone): float
    {
        $nonDateFilters = $filters;
        unset($nonDateFilters['period'], $nonDateFilters['issued_date_range']);

        /** @var Builder<FinanceBill> $nonDateBillsQuery */
        $nonDateBillsQuery = FinanceBill::query()
            ->where('finance_bills.tenant_id', $tenantId)
            ->where('finance_bills.status', '!=', 'cancelled');
        FinanceBillResource::applyTableFiltersToQuery($nonDateBillsQuery, $nonDateFilters);

        $period = data_get($filters, 'period.value');
        $dateFrom = data_get($filters, 'issued_date_range.date_from');
        $dateUntil = data_get($filters, 'issued_date_range.date_until');
        $bounds = (filled($dateFrom) || filled($dateUntil))
            ? FinanceBillResource::periodUtcBounds('custom', is_string($dateFrom) ? $dateFrom : null, is_string($dateUntil) ? $dateUntil : null, $timezone)
            : FinanceBillResource::periodUtcBounds(is_string($period) ? $period : 'month', null, null, $timezone);

        $paymentQuery = FinancePayment::query()
            ->where('finance_payments.tenant_id', $tenantId)
            ->whereIn('finance_payments.finance_bill_id', $nonDateBillsQuery->select('finance_bills.id'));

        $recordedPayments = (float) FinanceBillResource::applyTimestampBounds(
            $paymentQuery,
            'finance_payments.paid_at',
            'finance_payments.created_at',
            $bounds,
        )->sum('finance_payments.amount_paid');

        $legacyPaidWithoutPayments = (float) $periodBills
            ->filter(static fn (FinanceBill $bill): bool => $bill->status === 'paid'
                && (float) ($bill->getAttribute('payments_sum_amount_paid') ?? 0) <= 0.0)
            ->sum(static fn (FinanceBill $bill): float => (float) $bill->amount_due);

        return $recordedPayments + $legacyPaidWithoutPayments;
    }

    private function hydrateFiltersFromTableFilters(): void
    {
        if (! is_array($this->tableFilters)) {
            return;
        }

        $period = data_get($this->tableFilters, 'period.value');
        $issuedFrom = data_get($this->tableFilters, 'issued_date_range.date_from');
        $issuedUntil = data_get($this->tableFilters, 'issued_date_range.date_until');

        if ((filled($issuedFrom) || filled($issuedUntil)) && blank($period)) {
            $period = 'custom';
        }

        $this->periodFilter = is_string($period) && array_key_exists($period, FinanceBillResource::periodOptions())
            ? $period
            : 'month';
        $this->dateFrom = filled($issuedFrom) ? (string) $issuedFrom : null;
        $this->dateUntil = filled($issuedUntil) ? (string) $issuedUntil : null;
        $this->statusFilter = filled(data_get($this->tableFilters, 'status.value')) ? (string) data_get($this->tableFilters, 'status.value') : null;
        $this->billTypeFilter = filled(data_get($this->tableFilters, 'bill_type_id.value')) ? (string) data_get($this->tableFilters, 'bill_type_id.value') : null;
        $this->ageClassFilter = filled(data_get($this->tableFilters, 'age_class_id.value')) ? (string) data_get($this->tableFilters, 'age_class_id.value') : null;
        $this->squadFilter = filled(data_get($this->tableFilters, 'squad_id.value')) ? (string) data_get($this->tableFilters, 'squad_id.value') : null;
        $this->dueDateFrom = filled(data_get($this->tableFilters, 'due_date_range.date_from')) ? (string) data_get($this->tableFilters, 'due_date_range.date_from') : null;
        $this->dueDateUntil = filled(data_get($this->tableFilters, 'due_date_range.date_until')) ? (string) data_get($this->tableFilters, 'due_date_range.date_until') : null;
    }

    /** @return array<string, mixed> */
    private function toTableFilters(): array
    {
        $period = $this->normalizedPeriodFilter();

        return [
            'period' => ['value' => $period],
            'status' => ['value' => filled($this->statusFilter) ? $this->statusFilter : null],
            'bill_type_id' => ['value' => filled($this->billTypeFilter) ? $this->billTypeFilter : null],
            'age_class_id' => ['value' => filled($this->ageClassFilter) ? $this->ageClassFilter : null],
            'squad_id' => ['value' => filled($this->squadFilter) ? $this->squadFilter : null],
            'due_date_range' => [
                'date_from' => filled($this->dueDateFrom) ? $this->dueDateFrom : null,
                'date_until' => filled($this->dueDateUntil) ? $this->dueDateUntil : null,
            ],
            'issued_date_range' => [
                'date_from' => $period === 'custom' && filled($this->dateFrom) ? $this->dateFrom : null,
                'date_until' => $period === 'custom' && filled($this->dateUntil) ? $this->dateUntil : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function effectiveTableFilters(): array
    {
        return $this->toTableFilters();
    }

    private function hasCustomFilters(): bool
    {
        return $this->normalizedPeriodFilter() !== 'month'
            || filled($this->dateFrom)
            || filled($this->dateUntil)
            || filled($this->statusFilter)
            || filled($this->billTypeFilter)
            || filled($this->ageClassFilter)
            || filled($this->squadFilter)
            || filled($this->dueDateFrom)
            || filled($this->dueDateUntil);
    }

    private function activePeriodLabel(): string
    {
        $filter = $this->normalizedPeriodFilter();

        if ($filter !== 'custom') {
            return FinanceBillResource::periodOptions()[$filter];
        }

        $user = auth()->user();
        $timezone = TenantTimezone::forUser($user instanceof User ? $user : null);
        $from = FinanceBillResource::parseLocalDate($this->dateFrom, $timezone);
        $until = FinanceBillResource::parseLocalDate($this->dateUntil, $timezone);

        if ($from !== null && $until !== null && $from->greaterThan($until)) {
            [$from, $until] = [$until, $from];
        }

        if ($from !== null && $until !== null) {
            return $this->formatShortDate($from) . ' - ' . $this->formatShortDate($until);
        }

        if ($from !== null) {
            return 'Mulai ' . $this->formatShortDate($from);
        }

        if ($until !== null) {
            return 'Sampai ' . $this->formatShortDate($until);
        }

        return FinanceBillResource::periodOptions()['custom'];
    }

    private function normalizedPeriodFilter(): string
    {
        return array_key_exists($this->periodFilter, FinanceBillResource::periodOptions())
            ? $this->periodFilter
            : 'month';
    }

    private function formatShortDate(CarbonImmutable $date): string
    {
        $months = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];

        return $date->format('d') . ' ' . $months[(int) $date->format('n')] . ' ' . $date->format('Y');
    }

    private function moneyValue(mixed $value): string
    {
        return 'Rp' . number_format((float) $value, 0, ',', '.');
    }
}
