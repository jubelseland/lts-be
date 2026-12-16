<?php

namespace App\Queries;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionMatchStatus;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Models\Club;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\CompetitionExpense;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionMatch;
use App\Models\CompetitionPayment;
use App\Models\Player;
use App\Models\Tenant;
use App\Models\TenantApplication;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LtsDashboardAnalyticsQuery
{
    private const CACHE_TTL_SECONDS = 30;

    /** @return array{ssb: int, clubs: int, players: int, active_competitions: int, pending_tenant_applications: int, pending_entries: int, awaiting_results: int, pending_payments: int} */
    public function summaryCounts(): array
    {
        return Cache::remember('lts-dashboard:summary-counts:v2', now()->addSeconds(self::CACHE_TTL_SECONDS), function (): array {
            $counts = DB::query()
                ->selectSub(Tenant::query()->where('status', 'active')->selectRaw('COUNT(*)'), 'ssb')
                ->selectSub(Club::query()->where('is_active', true)->selectRaw('COUNT(*)'), 'clubs')
                ->selectSub(Player::query()->where('is_active', true)->selectRaw('COUNT(*)'), 'players')
                ->selectSub(Competition::query()->where('status', CompetitionStatus::Active)->selectRaw('COUNT(*)'), 'active_competitions')
                ->selectSub(
                    TenantApplication::query()->where('status', TenantApplication::STATUS_PENDING)->selectRaw('COUNT(*)'),
                    'pending_tenant_applications',
                )
                ->selectSub(
                    CompetitionEntry::query()
                        ->whereIn('status', [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview])
                        ->selectRaw('COUNT(*)'),
                    'pending_entries',
                )
                ->selectSub(
                    CompetitionMatch::query()
                        ->where('status', CompetitionMatchStatus::AwaitingResult)
                        ->selectRaw('COUNT(*)'),
                    'awaiting_results',
                )
                ->selectSub(
                    CompetitionPayment::query()
                        ->where('status', CompetitionPaymentStatus::PendingVerification)
                        ->whereNull('voided_at')
                        ->selectRaw('COUNT(*)'),
                    'pending_payments',
                )
                ->first();

            return [
                'ssb' => (int) $counts->ssb,
                'clubs' => (int) $counts->clubs,
                'players' => (int) $counts->players,
                'active_competitions' => (int) $counts->active_competitions,
                'pending_tenant_applications' => (int) $counts->pending_tenant_applications,
                'pending_entries' => (int) $counts->pending_entries,
                'awaiting_results' => (int) $counts->awaiting_results,
                'pending_payments' => (int) $counts->pending_payments,
            ];
        });
    }

    public function normalizePeriod(mixed $period): int
    {
        $period = filter_var($period, FILTER_VALIDATE_INT);

        return in_array($period, [3, 6, 12, 24], true) ? $period : 12;
    }

    /** @return array{labels: list<string>, values: list<int>} */
    public function monthlyCounts(Builder $query, string $dateColumn, int $period = 12): array
    {
        $period = $this->normalizePeriod($period);
        $cacheKey = $this->cacheKey('monthly-counts', $query, $dateColumn, (string) $period);

        return Cache::remember($cacheKey, now()->addSeconds(self::CACHE_TTL_SECONDS), function () use ($query, $dateColumn, $period): array {
            $months = $this->months($period);
            $expression = $this->monthExpression($dateColumn);
            $counts = $query
                ->where($dateColumn, '>=', $months[0]['start'])
                ->where($dateColumn, '<', $months[array_key_last($months)]['end'])
                ->selectRaw("{$expression} as month_key")
                ->selectRaw('COUNT(*) as aggregate')
                ->groupByRaw($expression)
                ->pluck('aggregate', 'month_key');

            return [
                'labels' => array_column($months, 'label'),
                'values' => array_map(fn (array $month): int => (int) ($counts[$month['key']] ?? 0), $months),
            ];
        });
    }

    /** @return array{labels: list<string>, values: list<int>} */
    public function monthlyTotals(Builder $query, string $dateColumn, string $amountColumn, int $period = 12): array
    {
        $period = $this->normalizePeriod($period);
        $cacheKey = $this->cacheKey('monthly-totals', $query, $dateColumn, $amountColumn, (string) $period);

        return Cache::remember($cacheKey, now()->addSeconds(self::CACHE_TTL_SECONDS), function () use ($query, $dateColumn, $amountColumn, $period): array {
            $months = $this->months($period);
            $expression = $this->monthExpression($dateColumn);
            $totals = $query
                ->where($dateColumn, '>=', $months[0]['start'])
                ->where($dateColumn, '<', $months[array_key_last($months)]['end'])
                ->selectRaw("{$expression} as month_key")
                ->selectRaw("SUM({$amountColumn}) as aggregate")
                ->groupByRaw($expression)
                ->pluck('aggregate', 'month_key');

            return [
                'labels' => array_column($months, 'label'),
                'values' => array_map(fn (array $month): int => (int) ($totals[$month['key']] ?? 0), $months),
            ];
        });
    }

    /** @return array{invoiced: int, paid: int, expenses: int, balance: int} */
    public function financialSummary(int $period): array
    {
        $period = $this->normalizePeriod($period);
        $invoiced = $this->monthlyTotals(
            CompetitionInvoice::query()->whereNull('cancelled_at'),
            'issued_at',
            'amount',
            $period,
        );
        $paid = $this->monthlyTotals(
            CompetitionPayment::query()
                ->where('status', CompetitionPaymentStatus::Verified)
                ->whereNull('voided_at')
                ->whereHas('invoice', fn (Builder $query): Builder => $query->whereNull('cancelled_at')),
            'paid_at',
            'amount',
            $period,
        );
        $expenses = $this->monthlyTotals(
            CompetitionExpense::query()->whereNull('voided_at'),
            'occurred_on',
            'amount',
            $period,
        );

        $invoicedTotal = array_sum($invoiced['values']);
        $paidTotal = array_sum($paid['values']);
        $expensesTotal = array_sum($expenses['values']);

        return [
            'invoiced' => $invoicedTotal,
            'paid' => $paidTotal,
            'expenses' => $expensesTotal,
            'balance' => $paidTotal - $expensesTotal,
        ];
    }

    /**
     * @return array{totals: array{invoiced: int, paid: int, expenses: int, balance: int}, rows: list<array{competition_id: string, competition: string, invoiced: int, invoice_count: int, paid: int, payment_count: int, expenses: int, balance: int}>}
     */
    public function financialSummaryByCompetition(?int $period = null, ?string $competitionId = null): array
    {
        $period = $period === null ? null : $this->normalizePeriod($period);
        $now = CarbonImmutable::now();
        $periodStart = $period === null ? null : $now->startOfMonth()->subMonths($period - 1);
        $periodEnd = $period === null ? null : $now->startOfMonth()->addMonth();
        $cacheKey = 'lts-dashboard:finance-by-competition:' . hash('sha256', serialize([
            $period,
            $competitionId,
            $periodStart?->toDateString(),
        ]));

        return Cache::remember($cacheKey, now()->addSeconds(self::CACHE_TTL_SECONDS), function () use ($periodStart, $periodEnd, $competitionId): array {
            $competitionQuery = Competition::query()->orderBy('name');
            if (filled($competitionId)) {
                $competitionQuery->whereKey($competitionId);
            }

            $competitions = $competitionQuery->get(['id', 'name']);
            $competitionIds = $competitions->modelKeys();

            if ($competitionIds === []) {
                return [
                    'totals' => ['invoiced' => 0, 'paid' => 0, 'expenses' => 0, 'balance' => 0],
                    'rows' => [],
                ];
            }

            $invoiceQuery = DB::table('competition_invoices as invoices')
                ->join('competition_entries as entries', 'entries.id', '=', 'invoices.competition_entry_id')
                ->join('competition_categories as categories', 'categories.id', '=', 'entries.competition_category_id')
                ->whereIn('categories.competition_id', $competitionIds)
                ->whereNull('invoices.cancelled_at')
                ->groupBy('categories.competition_id')
                ->selectRaw('categories.competition_id, SUM(invoices.amount) as total, COUNT(*) as item_count');

            if ($periodStart !== null && $periodEnd !== null) {
                $invoiceQuery->where('invoices.issued_at', '>=', $periodStart)
                    ->where('invoices.issued_at', '<', $periodEnd);
            }

            $invoices = $invoiceQuery->get()
                ->keyBy('competition_id');

            $paymentQuery = DB::table('competition_payments as payments')
                ->join('competition_invoices as invoices', 'invoices.id', '=', 'payments.competition_invoice_id')
                ->join('competition_entries as entries', 'entries.id', '=', 'invoices.competition_entry_id')
                ->join('competition_categories as categories', 'categories.id', '=', 'entries.competition_category_id')
                ->whereIn('categories.competition_id', $competitionIds)
                ->where('payments.status', CompetitionPaymentStatus::Verified->value)
                ->whereNull('payments.voided_at')
                ->whereNull('invoices.cancelled_at')
                ->groupBy('categories.competition_id')
                ->selectRaw('categories.competition_id, SUM(payments.amount) as total, COUNT(*) as item_count');

            if ($periodStart !== null && $periodEnd !== null) {
                $paymentQuery->where('payments.paid_at', '>=', $periodStart)
                    ->where('payments.paid_at', '<', $periodEnd);
            }

            $payments = $paymentQuery->get()
                ->keyBy('competition_id');

            $expenseQuery = DB::table('competition_expenses')
                ->whereIn('competition_id', $competitionIds)
                ->whereNull('voided_at')
                ->groupBy('competition_id')
                ->selectRaw('competition_id, SUM(amount) as total');

            if ($periodStart !== null && $periodEnd !== null) {
                $expenseQuery->where('occurred_on', '>=', $periodStart->toDateString())
                    ->where('occurred_on', '<', $periodEnd->toDateString());
            }

            $expenses = $expenseQuery->get()
                ->keyBy('competition_id');

            $rows = $competitions->map(function (Competition $competition) use ($invoices, $payments, $expenses): array {
                $invoiced = (int) ($invoices[$competition->id]->total ?? 0);
                $paid = (int) ($payments[$competition->id]->total ?? 0);
                $expenseTotal = (int) ($expenses[$competition->id]->total ?? 0);

                return [
                    'competition_id' => (string) $competition->id,
                    'competition' => $competition->name,
                    'invoiced' => $invoiced,
                    'invoice_count' => (int) ($invoices[$competition->id]->item_count ?? 0),
                    'paid' => $paid,
                    'payment_count' => (int) ($payments[$competition->id]->item_count ?? 0),
                    'expenses' => $expenseTotal,
                    'balance' => $paid - $expenseTotal,
                ];
            })->all();

            $totals = [
                'invoiced' => array_sum(array_column($rows, 'invoiced')),
                'paid' => array_sum(array_column($rows, 'paid')),
                'expenses' => array_sum(array_column($rows, 'expenses')),
            ];
            $totals['balance'] = $totals['paid'] - $totals['expenses'];

            return ['totals' => $totals, 'rows' => $rows];
        });
    }

    /** @return list<array{kickoff: string, competition: string, category: string, home: string, away: string, venue: string}> */
    public function upcomingMatches(): array
    {
        return Cache::remember('lts-dashboard:upcoming-matches:v1', now()->addSeconds(self::CACHE_TTL_SECONDS), function (): array {
            $matches = DB::table('matches as match')
                ->join('competition_categories as category', 'category.id', '=', 'match.competition_category_id')
                ->join('competitions as competition', 'competition.id', '=', 'category.competition_id')
                ->leftJoin('competition_entries as home_entry', 'home_entry.id', '=', 'match.home_entry_id')
                ->leftJoin('tournament_teams as home_team', 'home_team.id', '=', 'home_entry.tournament_team_id')
                ->leftJoin('tenants as home_tenant', 'home_tenant.id', '=', 'home_entry.tenant_id')
                ->leftJoin('competition_entries as away_entry', 'away_entry.id', '=', 'match.away_entry_id')
                ->leftJoin('tournament_teams as away_team', 'away_team.id', '=', 'away_entry.tournament_team_id')
                ->leftJoin('tenants as away_tenant', 'away_tenant.id', '=', 'away_entry.tenant_id')
                ->leftJoin('venues as venue', 'venue.id', '=', 'match.venue_id')
                ->where('match.status', CompetitionMatchStatus::Scheduled)
                ->whereNotNull('match.kickoff_at')
                ->whereBetween('match.kickoff_at', [now(), now()->addDays(7)->endOfDay()])
                ->orderBy('match.kickoff_at')
                ->limit(5)
                ->get([
                    'match.kickoff_at',
                    'competition.name as competition_name',
                    'category.name as category_name',
                    'home_team.name as home_team_name',
                    'home_entry.display_name as home_display_name',
                    'home_tenant.name as home_tenant_name',
                    'away_team.name as away_team_name',
                    'away_entry.display_name as away_display_name',
                    'away_tenant.name as away_tenant_name',
                    'venue.name as venue_name',
                ]);

            return $matches->map(function (object $match): array {
                $kickoff = TenantTimezone::local(CarbonImmutable::parse($match->kickoff_at))->locale('id');

                return [
                    'kickoff' => $kickoff->translatedFormat('D, d M Y • H:i') . ' WIB',
                    'competition' => $match->competition_name,
                    'category' => $match->category_name,
                    'home' => $this->participantName($match->home_team_name, $match->home_display_name, $match->home_tenant_name),
                    'away' => $this->participantName($match->away_team_name, $match->away_display_name, $match->away_tenant_name),
                    'venue' => $match->venue_name ?: 'Lokasi belum ditentukan',
                ];
            })->all();
        });
    }

    /** @return list<array{key: string, label: string, start: CarbonImmutable, end: CarbonImmutable}> */
    private function months(int $period): array
    {
        $firstMonth = CarbonImmutable::now()->startOfMonth()->subMonths($period - 1);
        $months = [];

        for ($offset = 0; $offset < $period; $offset++) {
            $start = $firstMonth->addMonths($offset);

            $months[] = [
                'key' => $start->format('Y-m'),
                'label' => $start->locale('id')->translatedFormat('M y'),
                'start' => $start,
                'end' => $start->addMonth(),
            ];
        }

        return $months;
    }

    private function cacheKey(string $type, Builder $query, string ...$parts): string
    {
        $baseQuery = $query->toBase();
        $fingerprint = hash('sha256', $baseQuery->toSql() . serialize($baseQuery->getBindings()));

        return 'lts-dashboard:' . $type . ':' . hash('sha256', implode(':', [$fingerprint, ...$parts]));
    }

    private function monthExpression(string $dateColumn): string
    {
        $driver = DB::connection()->getDriverName();

        return match ($driver) {
            'pgsql' => "TO_CHAR(DATE_TRUNC('month', {$dateColumn}), 'YYYY-MM')",
            'sqlite' => "strftime('%Y-%m', {$dateColumn})",
            'mysql', 'mariadb' => "DATE_FORMAT({$dateColumn}, '%Y-%m')",
            default => throw new RuntimeException("Dashboard LTS belum mendukung database [{$driver}]."),
        };
    }

    private function participantName(?string $teamName, ?string $displayName, ?string $tenantName): string
    {
        $name = $teamName ?: $displayName ?: 'Peserta belum ditentukan';

        return $teamName && $tenantName ? "{$teamName} - {$tenantName}" : $name;
    }
}
