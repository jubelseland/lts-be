<?php

namespace App\Queries;

use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\SubscriptionInvoiceStatus;
use App\Models\CompetitionPayment;
use App\Models\FinancePaymentAttempt;
use App\Models\SsbWallet;
use App\Models\SsbWithdrawal;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\DeploymentModePolicy;
use App\Services\SubscriptionAccess;
use App\Services\WalletReconciliationService;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The figures of the Platform dashboard. Money counts on the day it was approved, read in Jakarta time.
 * Platform earns from subscriptions (net of the QRIS MDR) and from its fee on student bills and
 * competition payments. The competition fee is paid into the LTS QRIS, so it is still owed to Platform.
 *
 * @phpstan-type Event array{at: CarbonImmutable, source: string, tenant_id: ?string, revenue: int, volume: int, mdr: int}
 */
class PlatformDashboardQuery
{
    /** @var array<string, string> */
    public const array PERIODS = [
        '30d' => '30 hari terakhir',
        '3' => '3 bulan terakhir',
        '6' => '6 bulan terakhir',
        '12' => '12 bulan terakhir',
    ];

    public const string DEFAULT_PERIOD = '6';

    /** @var array<string, array{label: string, color: string}> */
    public const array SOURCES = [
        'subscription' => ['label' => 'Langganan SSB', 'color' => '#1f5fbf'],
        'student_bill' => ['label' => 'Biaya tagihan siswa', 'color' => '#12976f'],
        'competition' => ['label' => 'Biaya kompetisi', 'color' => '#c98500'],
    ];

    private const int ENDING_WINDOW_DAYS = 30;

    public function __construct(
        private readonly DeploymentModePolicy $modes,
        private readonly SubscriptionAccess $access,
        private readonly WalletReconciliationService $reconciliation,
    ) {}

    public static function normalizePeriod(mixed $period): string
    {
        $period = is_scalar($period) ? (string) $period : '';

        return array_key_exists($period, self::PERIODS) ? $period : self::DEFAULT_PERIOD;
    }

    public function hasSubscriptions(): bool
    {
        return $this->modes->subscriptionBillingEnabled();
    }

    /** @return array<string, array{label: string, color: string}> */
    public function sources(): array
    {
        return $this->hasSubscriptions()
            ? self::SOURCES
            : array_diff_key(self::SOURCES, ['subscription' => true]);
    }

    /**
     * Totals of the period, compared with the same stretch of time right before it.
     *
     * @return array{total: int, previous: int, change: ?float, volume: int, count: int, mdr: int, sources: array<string, array{revenue: int, volume: int, count: int}>}
     */
    public function revenue(string $period): array
    {
        [$from, $until, $previousFrom, $previousUntil] = $this->range($period);
        $events = $this->events($from, $until);
        $total = (int) $events->sum('revenue');
        $previous = (int) $this->events($previousFrom, $previousUntil)->sum('revenue');

        return [
            'total' => $total,
            'previous' => $previous,
            'change' => $previous === 0 ? null : round(($total - $previous) / $previous * 100, 1),
            'volume' => (int) $events->sum('volume'),
            'count' => $events->count(),
            'mdr' => (int) $events->sum('mdr'),
            'sources' => array_map(function (string $source) use ($events): array {
                $own = $events->where('source', $source);

                return ['revenue' => (int) $own->sum('revenue'), 'volume' => (int) $own->sum('volume'), 'count' => $own->count()];
            }, array_combine(array_keys($this->sources()), array_keys($this->sources()))),
        ];
    }

    /** @return array{labels: list<string>, revenue: array<string, list<int>>, volume: array<string, list<int>>} */
    public function trend(string $period): array
    {
        [$from, $until] = $this->range($period);
        $buckets = $this->buckets($period);
        $events = $this->events($from, $until)
            ->groupBy(fn (array $event): string => $event['source'] . '|' . $this->bucketKey($event['at'], $period));
        $series = ['revenue' => [], 'volume' => []];

        foreach (array_keys($this->sources()) as $source) {
            foreach (array_keys($series) as $measure) {
                $series[$measure][$source] = array_map(
                    fn (string $key): int => (int) ($events->get($source . '|' . $key)?->sum($measure) ?? 0),
                    array_keys($buckets),
                );
            }
        }

        return ['labels' => array_values($buckets), ...$series];
    }

    /** @return list<array{name: string, revenue: int, volume: int}> */
    public function topTenants(string $period, int $limit = 5): array
    {
        [$from, $until] = $this->range($period);
        $totals = $this->events($from, $until)
            ->whereNotNull('tenant_id')
            ->groupBy('tenant_id')
            ->map(fn (Collection $events): array => ['revenue' => (int) $events->sum('revenue'), 'volume' => (int) $events->sum('volume')])
            ->sortByDesc('revenue')
            ->take($limit);
        $names = Tenant::query()->whereIn('id', $totals->keys())->pluck('name', 'id');

        return $totals
            ->map(fn (array $total, string $tenantId): array => ['name' => (string) ($names[$tenantId] ?? 'SSB terhapus'), ...$total])
            ->values()
            ->all();
    }

    /** @return list<array{at: CarbonImmutable, name: string, source: string, volume: int, revenue: int}> */
    public function recentTransactions(string $period, int $limit = 8): array
    {
        [$from, $until] = $this->range($period);
        $events = $this->events($from, $until)->sortByDesc('at')->take($limit);
        $names = Tenant::query()->whereIn('id', $events->pluck('tenant_id')->filter())->pluck('name', 'id');

        return $events
            ->map(fn (array $event): array => [
                'at' => $event['at']->setTimezone(TenantTimezone::DEFAULT),
                'name' => (string) ($names[$event['tenant_id']] ?? 'Tanpa SSB'),
                'source' => $event['source'],
                'volume' => $event['volume'],
                'revenue' => $event['revenue'],
            ])
            ->values()
            ->all();
    }

    /** @return array{subscription_proofs: int, student_proofs: int, withdrawals: int, withdrawal_amount: int, wallet_issues: int} */
    public function actionQueue(): array
    {
        $withdrawals = SsbWithdrawal::query()->where('status', SsbWithdrawal::STATUS_REQUESTED);

        return [
            'subscription_proofs' => SubscriptionPaymentProof::query()->where('status', SubscriptionPaymentProof::STATUS_PENDING)->count(),
            'student_proofs' => FinancePaymentAttempt::query()
                ->where('provider', FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS)
                ->where('status', 'pending')
                ->count(),
            'withdrawals' => (clone $withdrawals)->count(),
            'withdrawal_amount' => (int) $withdrawals->sum('amount'),
            'wallet_issues' => $this->reconciliation->report()['issues_count'],
        ];
    }

    /**
     * "ending" overlaps the other states: it counts every SSB inside its reminder or grace days. Monthly
     * recurring revenue counts paying SSBs only, so trials and locked ones are left out.
     *
     * @return array{tenants: int, active: int, trial: int, ending: int, locked: int, unsubscribed: int, mrr: int, plans: list<array{name: string, count: int}>}
     */
    public function saas(): array
    {
        $groups = $this->access->tenantGroups();
        $subscriptions = TenantSubscription::query()->with('plan')->get();
        $paying = $subscriptions->whereIn('tenant_id', $groups['active']);
        $tenants = Tenant::query()->count();

        return [
            'tenants' => $tenants,
            'active' => count($groups['active']),
            'trial' => count($groups['trial']),
            'ending' => count($groups['ending']),
            'locked' => count($groups['locked']),
            'unsubscribed' => max(0, $tenants - $subscriptions->count()),
            'mrr' => (int) $paying->sum(fn (TenantSubscription $subscription): int => (int) round(
                (int) $subscription->plan->price($subscription->month_count) / max(1, $subscription->month_count),
            )),
            'plans' => $subscriptions
                ->groupBy(fn (TenantSubscription $subscription): string => $subscription->plan->name)
                ->map(fn (Collection $own, string $name): array => ['name' => $name, 'count' => $own->count()])
                ->sortByDesc('count')
                ->values()
                ->all(),
        ];
    }

    /** @return list<array{name: string, plan: string, date: CarbonImmutable, days: int, trial: bool}> */
    public function endingSoon(int $limit = 5): array
    {
        $today = CarbonImmutable::now(TenantTimezone::DEFAULT)->startOfDay();

        return TenantSubscription::query()
            ->with(['tenant', 'plan'])
            ->whereDate('active_until', '>=', $today->toDateString())
            ->whereDate('active_until', '<=', $today->addDays(self::ENDING_WINDOW_DAYS)->toDateString())
            ->orderBy('active_until')
            ->limit($limit)
            ->get()
            ->map(fn (TenantSubscription $subscription): array => [
                'name' => (string) $subscription->tenant?->name,
                'plan' => (string) $subscription->plan->name,
                'date' => $subscription->active_until,
                'days' => (int) $today->diffInDays($subscription->active_until->toDateString()),
                'trial' => $subscription->trial_ends_on !== null,
            ])
            ->values()
            ->all();
    }

    /** @return array{balance: int, held: int, paid_out: int} */
    public function wallets(string $period): array
    {
        [$from, $until] = $this->range($period);

        return [
            'balance' => (int) SsbWallet::query()->sum('balance_amount'),
            'held' => (int) SsbWithdrawal::query()->where('status', SsbWithdrawal::STATUS_REQUESTED)->sum('amount'),
            'paid_out' => (int) SsbWithdrawal::query()
                ->where('status', SsbWithdrawal::STATUS_PAID)
                ->whereBetween('paid_at', [$from, $until])
                ->sum('amount'),
        ];
    }

    /** @return array{labels: list<string>, values: list<int>} */
    public function newTenants(string $period): array
    {
        [$from, $until] = $this->range($period);
        $buckets = $this->buckets($period);
        $counts = Tenant::query()
            ->whereBetween('created_at', [$from, $until])
            ->get(['id', 'created_at'])
            ->countBy(fn (Tenant $tenant): string => $this->bucketKey($tenant->created_at->toImmutable(), $period));

        return [
            'labels' => array_values($buckets),
            'values' => array_map(fn (string $key): int => (int) ($counts[$key] ?? 0), array_keys($buckets)),
        ];
    }

    /** @return Collection<int, Event> */
    private function events(CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        $student = FinancePaymentAttempt::query()
            ->where('provider', FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS)
            ->where('status', 'paid')
            ->whereBetween('reviewed_at', [$from, $until])
            ->get(['id', 'tenant_id', 'amount', 'payer_fee_amount', 'mdr_amount', 'platform_fee_amount', 'reviewed_at'])
            ->map(fn (FinancePaymentAttempt $attempt): array => $this->event(
                'student_bill',
                $attempt->reviewed_at,
                $attempt->tenant_id,
                revenue: (int) $attempt->platform_fee_amount,
                volume: (int) round((float) $attempt->amount) + (int) $attempt->payer_fee_amount,
                mdr: (int) $attempt->mdr_amount,
            ));

        $competition = CompetitionPayment::query()
            ->with('invoice.entry')
            ->where('method', CompetitionPaymentMethod::Qris)
            ->where('status', CompetitionPaymentStatus::Verified)
            ->whereNull('voided_at')
            ->whereBetween('reviewed_at', [$from, $until])
            ->get()
            ->map(fn (CompetitionPayment $payment): array => $this->event(
                'competition',
                $payment->reviewed_at,
                $payment->invoice?->entry?->tenant_id,
                revenue: (int) $payment->platform_fee_amount,
                volume: $payment->grossAmount(),
                mdr: (int) $payment->mdr_amount,
            ));

        $subscription = ! $this->hasSubscriptions() ? collect() : SubscriptionInvoice::query()
            ->where('status', SubscriptionInvoiceStatus::Paid)
            ->whereBetween('paid_at', [$from, $until])
            ->get(['id', 'tenant_id', 'total_amount', 'mdr_basis_points', 'paid_at'])
            ->map(function (SubscriptionInvoice $invoice): array {
                $mdr = intdiv($invoice->total_amount * $invoice->mdr_basis_points + 5_000, 10_000);

                return $this->event(
                    'subscription',
                    $invoice->paid_at,
                    $invoice->tenant_id,
                    revenue: $invoice->total_amount - $mdr,
                    volume: $invoice->total_amount,
                    mdr: $mdr,
                );
            });

        return collect([...$subscription->all(), ...$student->all(), ...$competition->all()]);
    }

    /** @return Event */
    private function event(string $source, CarbonInterface $at, ?string $tenantId, int $revenue, int $volume, int $mdr): array
    {
        return [
            'at' => CarbonImmutable::instance($at),
            'source' => $source,
            'tenant_id' => $tenantId,
            'revenue' => $revenue,
            'volume' => $volume,
            'mdr' => $mdr,
        ];
    }

    /**
     * Start and end of the period and of the equally long stretch before it, in UTC for querying.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: CarbonImmutable, 3: CarbonImmutable}
     */
    private function range(string $period): array
    {
        $period = self::normalizePeriod($period);
        $now = CarbonImmutable::now(TenantTimezone::DEFAULT);

        if ($period === '30d') {
            $from = $now->startOfDay()->subDays(29);
            $range = [$from, $now, $from->subDays(30), $now->subDays(30)];
        } else {
            $months = (int) $period;
            $from = $now->startOfMonth()->subMonthsNoOverflow($months - 1);
            $range = [$from, $now, $from->subMonthsNoOverflow($months), $now->subMonthsNoOverflow($months)];
        }

        return array_map(fn (CarbonImmutable $date): CarbonImmutable => $date->utc(), $range);
    }

    /** @return array<string, string> Bucket key to axis label, oldest first. */
    private function buckets(string $period): array
    {
        $period = self::normalizePeriod($period);
        $now = CarbonImmutable::now(TenantTimezone::DEFAULT)->locale('id');
        $daily = $period === '30d';
        $steps = $daily ? 30 : (int) $period;
        $buckets = [];

        for ($ago = $steps - 1; $ago >= 0; $ago--) {
            $date = $daily ? $now->subDays($ago) : $now->startOfMonth()->subMonthsNoOverflow($ago);
            $buckets[$date->format($daily ? 'Y-m-d' : 'Y-m')] = $date->translatedFormat($daily ? 'j M' : 'M Y');
        }

        return $buckets;
    }

    private function bucketKey(CarbonImmutable $at, string $period): string
    {
        return $at->setTimezone(TenantTimezone::DEFAULT)->format(self::normalizePeriod($period) === '30d' ? 'Y-m-d' : 'Y-m');
    }
}
