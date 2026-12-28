<?php

namespace App\Services;

use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Models\SsbPayoutAccount;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Support\BasisPointFormatter;
use App\Support\RupiahFormatter;
use App\Support\SsbBankCatalog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

final class SsbWalletOverviewService
{
    public function __construct(
        private readonly SsbWalletLedger $wallets,
        private readonly SsbWithdrawalService $withdrawals,
        private readonly PaymentFeePolicyResolver $policies,
    ) {}

    /**
     * @return array{balance: int, reserved: int, withdrawable: int, pending: int, paid_out: int, incoming_this_month: int, minimum: int, has_open_request: bool}
     */
    public function summary(string $tenantId, ?string $timezone = null): array
    {
        $monthStart = Carbon::now($timezone ?? config('app.timezone'))->startOfMonth()->utc();

        $balance = $this->wallets->balanceFor($tenantId);
        $reserve = $this->withdrawals->reserveAmount($tenantId);

        return [
            'balance' => $balance,
            'reserved' => $reserve,
            'withdrawable' => max(0, $balance - $reserve),
            'pending' => $this->withdrawalTotal($tenantId, SsbWithdrawal::STATUS_REQUESTED),
            'paid_out' => $this->withdrawalTotal($tenantId, SsbWithdrawal::STATUS_PAID),
            'incoming_this_month' => (int) SsbWalletEntry::query()
                ->where('tenant_id', $tenantId)
                ->where('source_type', SsbWalletEntry::SOURCE_STUDENT_PAYMENT)
                ->where('created_at', '>=', $monthStart)
                ->sum('amount'),
            'minimum' => $this->withdrawals->minimumAmount($tenantId),
            'has_open_request' => $this->withdrawals->hasOpenRequest($tenantId),
        ];
    }

    /**
     * One line telling the SSB how often its money is withdrawn, following the setting that applies to it.
     */
    public function withdrawalNote(?Tenant $tenant): string
    {
        if (! $this->withdrawals->autoWithdrawalEnabled($tenant)) {
            return 'Penarikan saldo sedang tidak aktif.';
        }

        $days = $this->withdrawals->autoWithdrawalIntervalDays($tenant);

        return 'Penarikan saldo dilakukan setiap ' . ($days === 1 ? 'hari' : $days . ' hari') . '.';
    }

    /**
     * @return Collection<int, SsbWalletEntry>
     */
    public function recentEntries(string $tenantId, int $limit = 4): Collection
    {
        return SsbWalletEntry::query()
            ->with('withdrawal')
            ->where('tenant_id', $tenantId)
            ->latest('created_at')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return list<array{id: string, bank_code: string, bank_name: string, card_art: ?string, card_theme: string, account_holder_name: string, account_number: string, is_default: bool}>
     */
    public function accountCards(string $tenantId): array
    {
        return $this->withdrawals->payoutAccountsFor($tenantId)
            ->map(fn (SsbPayoutAccount $account): array => [
                'id' => (string) $account->getKey(),
                'bank_code' => SsbBankCatalog::codeForName($account->bank_name) ?? 'BANK',
                'bank_name' => $account->bank_name,
                'card_art' => SsbBankCatalog::cardArtwork($account->bank_name),
                'card_theme' => SsbBankCatalog::cardTheme($account->bank_name),
                'account_holder_name' => $account->account_holder_name,
                'account_number' => '•••• ' . substr($account->account_number, -4),
                'is_default' => $account->is_default,
            ])
            ->values()
            ->all();
    }

    /**
     * Read-only summary of the student bill fee policy that applies to this SSB.
     *
     * @return array{source_label: string, platform_fee_label: string, mdr_label: string, payer_label: string, payer_share_label: string, explanation: string}
     */
    public function feePolicySummary(string $tenantId): array
    {
        $policy = $this->policies->resolve(PaymentFeePurpose::StudentBill, $tenantId);
        $isCustom = $policy->tenant_id !== null;
        $payerShare = $policy->payer_share_basis_points;

        $payerLabel = match (true) {
            $payerShare >= 10_000 => 'Ditanggung Siswa',
            $payerShare <= 0 => 'Ditanggung SSB',
            default => 'Siswa ' . BasisPointFormatter::format($payerShare) . ' · SSB ' . BasisPointFormatter::format(10_000 - $payerShare),
        };

        return [
            'source_label' => $isCustom ? 'Kebijakan Khusus SSB' : 'Kebijakan Global',
            'platform_fee_label' => $policy->platform_fee_mode === PlatformFeeMode::Fixed
                ? RupiahFormatter::format($policy->platform_fee_fixed_amount)
                : BasisPointFormatter::format($policy->platform_fee_basis_points) . ' dari pokok',
            'mdr_label' => BasisPointFormatter::format($policy->estimated_mdr_basis_points),
            'payer_label' => $payerLabel,
            'payer_share_label' => BasisPointFormatter::format($payerShare),
            'explanation' => 'Biaya yang dibagi adalah MDR QRIS ditambah biaya platform. Porsi yang ditanggung SSB dipotong dari dana yang masuk ke dompet, sehingga dana bersih bisa lebih kecil dari nominal tagihan.',
        ];
    }

    private function withdrawalTotal(string $tenantId, string $status): int
    {
        return (int) SsbWithdrawal::query()
            ->where('tenant_id', $tenantId)
            ->where('status', $status)
            ->sum('amount');
    }
}
