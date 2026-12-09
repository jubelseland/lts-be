<?php

namespace App\Services;

use App\Enums\CompetitionPaymentStatus;
use App\Models\CompetitionPayment;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\SsbWallet;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Support\RupiahFormatter;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class WalletReconciliationService
{
    /** @var list<string> */
    public const array FLOW_KEYS = [
        'payments_count', 'gross_amount', 'mdr_amount', 'platform_fee_amount', 'net_credited',
        'withdrawals_requested', 'withdrawals_paid', 'withdrawals_reversed',
    ];

    /**
     * Period flows per SSB, current balances, and lifetime integrity checks.
     *
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     totals: array<string, int>,
     *     competition_platform_fee_receivable: int,
     *     issues_count: int
     * }
     */
    public function report(?CarbonInterface $from = null, ?CarbonInterface $until = null, ?string $tenantId = null): array
    {
        $periodPayments = $this->paymentAggregates($from, $until, $tenantId);
        $allPayments = $this->paymentAggregates(null, null, $tenantId);
        $periodLedger = $this->ledgerAggregates($from, $until, $tenantId);
        $allLedger = $this->ledgerAggregates(null, null, $tenantId);
        $paidOut = $this->withdrawalSums(SsbWithdrawal::STATUS_PAID, 'paid_at', $from, $until, $tenantId);
        $paidOutAll = $this->withdrawalSums(SsbWithdrawal::STATUS_PAID, 'paid_at', null, null, $tenantId);
        $held = $this->withdrawalSums(SsbWithdrawal::STATUS_REQUESTED, 'created_at', null, null, $tenantId);
        $wallets = SsbWallet::query()->when($tenantId, fn (Builder $query) => $query->where('tenant_id', $tenantId))->get()->keyBy('tenant_id');
        $brokenInvariant = $this->brokenInvariantCounts($tenantId);
        $missingEntries = $this->missingLedgerEntryCounts($tenantId);

        $tenantIds = collect([$periodPayments, $allPayments, $allLedger, $paidOutAll, $held, $wallets])
            ->flatMap(fn (Collection $items): Collection => $items->keys())
            ->unique()
            ->values();
        $names = Tenant::query()->whereIn('id', $tenantIds)->pluck('name', 'id');

        $rows = [];

        foreach ($tenantIds as $id) {
            $id = (string) $id;
            $balance = (int) ($wallets->get($id)?->balance_amount ?? 0);
            $ledgerCredits = $this->ledgerSum($allLedger, $id, SsbWalletEntry::DIRECTION_CREDIT);
            $ledgerDebits = $this->ledgerSum($allLedger, $id, SsbWalletEntry::DIRECTION_DEBIT);
            $ledgerBalance = $ledgerCredits - $ledgerDebits;
            $heldAmount = (int) ($held->get($id) ?? 0);
            $withdrawalNet = $this->ledgerSum($allLedger, $id, SsbWalletEntry::DIRECTION_DEBIT, SsbWalletEntry::SOURCE_WITHDRAWAL)
                - $this->ledgerSum($allLedger, $id, SsbWalletEntry::DIRECTION_CREDIT, SsbWalletEntry::SOURCE_WITHDRAWAL_REVERSAL);
            $paymentCredits = $this->ledgerSum($allLedger, $id, SsbWalletEntry::DIRECTION_CREDIT, SsbWalletEntry::SOURCE_STUDENT_PAYMENT);

            $issues = [];

            if ($balance !== $ledgerBalance) {
                $issues[] = 'Saldo dompet (' . RupiahFormatter::format($balance) . ') tidak sama dengan hasil buku besar (' . RupiahFormatter::format($ledgerBalance) . ').';
            }

            if ($paymentCredits !== (int) ($allPayments->get($id)['net'] ?? 0)) {
                $issues[] = 'Kredit dompet dari pembayaran siswa (' . RupiahFormatter::format($paymentCredits) . ') tidak sama dengan dana bersih pembayaran terverifikasi (' . RupiahFormatter::format((int) ($allPayments->get($id)['net'] ?? 0)) . ').';
            }

            if (($missingEntries->get($id) ?? 0) > 0) {
                $issues[] = $missingEntries->get($id) . ' pembayaran terverifikasi belum tercatat di buku besar dompet.';
            }

            if ($withdrawalNet !== (int) ($paidOutAll->get($id) ?? 0) + $heldAmount) {
                $issues[] = 'Dana penarikan pada buku besar (' . RupiahFormatter::format($withdrawalNet) . ') tidak sama dengan penarikan ditransfer + tertahan (' . RupiahFormatter::format((int) ($paidOutAll->get($id) ?? 0) + $heldAmount) . ').';
            }

            if (($brokenInvariant->get($id) ?? 0) > 0) {
                $issues[] = $brokenInvariant->get($id) . ' pembayaran memiliki rincian biaya yang tidak seimbang (bruto ≠ MDR + fee platform + dana bersih).';
            }

            $payments = $periodPayments->get($id) ?? [];
            $rows[] = [
                'tenant_id' => $id,
                'wallet_id' => $wallets->get($id)?->id,
                'tenant_name' => (string) ($names->get($id) ?? $id),
                'payments_count' => (int) ($payments['count'] ?? 0),
                'gross_amount' => (int) ($payments['gross'] ?? 0),
                'mdr_amount' => (int) ($payments['mdr'] ?? 0),
                'platform_fee_amount' => (int) ($payments['fee'] ?? 0),
                'net_credited' => $this->ledgerSum($periodLedger, $id, SsbWalletEntry::DIRECTION_CREDIT, SsbWalletEntry::SOURCE_STUDENT_PAYMENT),
                'withdrawals_requested' => $this->ledgerSum($periodLedger, $id, SsbWalletEntry::DIRECTION_DEBIT, SsbWalletEntry::SOURCE_WITHDRAWAL),
                'withdrawals_paid' => (int) ($paidOut->get($id) ?? 0),
                'withdrawals_reversed' => $this->ledgerSum($periodLedger, $id, SsbWalletEntry::DIRECTION_CREDIT, SsbWalletEntry::SOURCE_WITHDRAWAL_REVERSAL),
                'withdrawals_held' => $heldAmount,
                'balance' => $balance,
                'ledger_balance' => $ledgerBalance,
                'issues' => $issues,
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp($a['tenant_name'], $b['tenant_name']));

        $totals = [];

        foreach ([...self::FLOW_KEYS, 'withdrawals_held', 'balance', 'ledger_balance'] as $key) {
            $totals[$key] = (int) array_sum(array_column($rows, $key));
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
            'competition_platform_fee_receivable' => $this->competitionPlatformFeeReceivable($from, $until),
            'issues_count' => (int) array_sum(array_map(fn (array $row): int => count($row['issues']), $rows)),
        ];
    }

    /**
     * @return Collection<string, array{count: int, principal: int, gross: int, mdr: int, fee: int, net: int}>
     */
    private function paymentAggregates(?CarbonInterface $from, ?CarbonInterface $until, ?string $tenantId): Collection
    {
        return FinancePaymentAttempt::query()
            ->where('provider', FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS)
            ->where('status', 'paid')
            ->when($tenantId, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->when($from, fn (Builder $query) => $query->where('reviewed_at', '>=', $from))
            ->when($until, fn (Builder $query) => $query->where('reviewed_at', '<=', $until))
            ->selectRaw('tenant_id, count(*) as payments_count, sum(amount) as principal_sum, sum(payer_fee_amount) as payer_fee_sum, sum(mdr_amount) as mdr_sum, sum(platform_fee_amount) as fee_sum, sum(coalesce(receiver_net_amount, 0)) as net_sum')
            ->groupBy('tenant_id')
            ->get()
            ->mapWithKeys(fn (FinancePaymentAttempt $row): array => [(string) $row->tenant_id => [
                'count' => (int) $row->getAttribute('payments_count'),
                'principal' => (int) round((float) $row->getAttribute('principal_sum')),
                'gross' => (int) round((float) $row->getAttribute('principal_sum')) + (int) $row->getAttribute('payer_fee_sum'),
                'mdr' => (int) $row->getAttribute('mdr_sum'),
                'fee' => (int) $row->getAttribute('fee_sum'),
                'net' => (int) $row->getAttribute('net_sum'),
            ]]);
    }

    /**
     * @return Collection<string, array<string, int>>
     */
    private function ledgerAggregates(?CarbonInterface $from, ?CarbonInterface $until, ?string $tenantId): Collection
    {
        return SsbWalletEntry::query()
            ->when($tenantId, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', $from))
            ->when($until, fn (Builder $query) => $query->where('created_at', '<=', $until))
            ->selectRaw('tenant_id, direction, source_type, sum(amount) as total')
            ->groupBy('tenant_id', 'direction', 'source_type')
            ->get()
            ->groupBy('tenant_id')
            ->map(fn (Collection $entries): array => $entries
                ->mapWithKeys(fn (SsbWalletEntry $entry): array => [$entry->direction . '|' . $entry->source_type => (int) $entry->getAttribute('total')])
                ->all());
    }

    /**
     * @param  Collection<string, array<string, int>>  $aggregates
     */
    private function ledgerSum(Collection $aggregates, string $tenantId, string $direction, ?string $sourceType = null): int
    {
        $entries = $aggregates->get($tenantId, []);

        if ($sourceType !== null) {
            return (int) ($entries[$direction . '|' . $sourceType] ?? 0);
        }

        $sum = 0;

        foreach ($entries as $key => $total) {
            if (str_starts_with((string) $key, $direction . '|')) {
                $sum += $total;
            }
        }

        return $sum;
    }

    /**
     * @return Collection<string, int>
     */
    private function withdrawalSums(string $status, string $dateColumn, ?CarbonInterface $from, ?CarbonInterface $until, ?string $tenantId): Collection
    {
        return SsbWithdrawal::query()
            ->where('status', $status)
            ->when($tenantId, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->when($from, fn (Builder $query) => $query->where($dateColumn, '>=', $from))
            ->when($until, fn (Builder $query) => $query->where($dateColumn, '<=', $until))
            ->selectRaw('tenant_id, sum(amount) as total')
            ->groupBy('tenant_id')
            ->get()
            ->mapWithKeys(fn (SsbWithdrawal $row): array => [(string) $row->tenant_id => (int) $row->getAttribute('total')]);
    }

    /**
     * @return Collection<string, int>
     */
    private function brokenInvariantCounts(?string $tenantId): Collection
    {
        return FinancePaymentAttempt::query()
            ->where('provider', FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS)
            ->where('status', 'paid')
            ->when($tenantId, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->whereRaw('abs((amount + payer_fee_amount) - (mdr_amount + platform_fee_amount + coalesce(receiver_net_amount, 0))) > 0.5')
            ->selectRaw('tenant_id, count(*) as broken')
            ->groupBy('tenant_id')
            ->get()
            ->mapWithKeys(fn (FinancePaymentAttempt $row): array => [(string) $row->tenant_id => (int) $row->getAttribute('broken')]);
    }

    /**
     * @return Collection<string, int>
     */
    private function missingLedgerEntryCounts(?string $tenantId): Collection
    {
        return FinancePayment::query()
            ->whereIn('payment_attempt_id', FinancePaymentAttempt::query()
                ->where('provider', FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS)
                ->where('status', 'paid')
                ->select('id'))
            ->when($tenantId, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->whereNotIn('id', SsbWalletEntry::query()->where('source_type', SsbWalletEntry::SOURCE_STUDENT_PAYMENT)->select('source_id'))
            ->selectRaw('tenant_id, count(*) as missing')
            ->groupBy('tenant_id')
            ->get()
            ->mapWithKeys(fn (FinancePayment $row): array => [(string) $row->tenant_id => (int) $row->getAttribute('missing')]);
    }

    private function competitionPlatformFeeReceivable(?CarbonInterface $from, ?CarbonInterface $until): int
    {
        return (int) CompetitionPayment::query()
            ->where('status', CompetitionPaymentStatus::Verified)
            ->whereNull('voided_at')
            ->when($from, fn (Builder $query) => $query->where('reviewed_at', '>=', $from))
            ->when($until, fn (Builder $query) => $query->where('reviewed_at', '<=', $until))
            ->sum('platform_fee_amount');
    }
}
