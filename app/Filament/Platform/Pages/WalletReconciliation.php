<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Resources\SsbWallets\SsbWalletResource;
use App\Models\Tenant;
use App\Services\WalletReconciliationService;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Throwable;
use UnitEnum;

class WalletReconciliation extends Page
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedScale;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet & Pembayaran';

    protected static ?string $navigationLabel = 'Rekonsiliasi Dompet';

    protected static ?string $title = 'Rekonsiliasi Dompet & Pembayaran';

    protected static ?string $slug = 'wallet-reconciliation';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.platform.pages.wallet-reconciliation';

    public ?string $from = null;

    public ?string $until = null;

    public ?string $tenantId = null;

    public string $search = '';

    public bool $onlyIssues = false;

    public function mount(): void
    {
        $this->from = now(TenantTimezone::DEFAULT)->startOfMonth()->toDateString();
        $this->until = now(TenantTimezone::DEFAULT)->toDateString();
    }

    public function applyPreset(string $preset): void
    {
        [$this->from, $this->until] = static::presetRange($preset) ?? [$this->from, $this->until];
    }

    /**
     * @return array{0: ?string, 1: ?string}|null
     */
    protected static function presetRange(string $preset): ?array
    {
        $today = now(TenantTimezone::DEFAULT);
        $lastMonth = now(TenantTimezone::DEFAULT)->subMonthNoOverflow();

        return match ($preset) {
            'today' => [$today->toDateString(), $today->toDateString()],
            'last_7_days' => [$today->copy()->subDays(6)->toDateString(), $today->toDateString()],
            'this_month' => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()],
            'last_month' => [$lastMonth->copy()->startOfMonth()->toDateString(), $lastMonth->copy()->endOfMonth()->toDateString()],
            'all' => [null, null],
            default => null,
        };
    }

    /** @return array<string, string> */
    public function presetOptions(): array
    {
        return [
            'today' => 'Hari ini',
            'last_7_days' => '7 hari terakhir',
            'this_month' => 'Bulan ini',
            'last_month' => 'Bulan lalu',
            'all' => 'Semua waktu',
        ];
    }

    public function activePreset(): ?string
    {
        foreach (array_keys($this->presetOptions()) as $preset) {
            if (static::presetRange($preset) === [$this->from ?: null, $this->until ?: null]) {
                return $preset;
            }
        }

        return null;
    }

    public function hasInvalidPeriod(): bool
    {
        $from = $this->parseDate($this->from);
        $until = $this->parseDate($this->until);

        return $from !== null && $until !== null && $from->greaterThan($until);
    }

    public function periodLabel(): string
    {
        $from = $this->parseDate($this->from);
        $until = $this->parseDate($this->until);

        if ($from === null && $until === null) {
            return 'Semua waktu';
        }

        return ($from?->translatedFormat('d M Y') ?? 'Awal') . ' – ' . ($until?->translatedFormat('d M Y') ?? 'Sekarang');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function visibleRows(array $rows): array
    {
        $search = mb_strtolower(trim($this->search));

        return array_values(array_filter($rows, fn (array $row): bool => (! $this->onlyIssues || $row['issues'] !== [])
            && ($search === '' || str_contains(mb_strtolower((string) $row['tenant_name']), $search))));
    }

    public function walletUrl(?string $walletId): ?string
    {
        return $walletId === null ? null : SsbWalletResource::getUrl('view', ['record' => $walletId]);
    }

    /**
     * @param  array{rows: list<array<string, mixed>>, totals: array<string, int>, competition_platform_fee_receivable: int, issues_count: int}  $report
     * @return array<string, list<array{label: string, value: string, description: string, tone: string, icon: Heroicon}>>
     */
    public function summaryGroups(array $report): array
    {
        $totals = $report['totals'];
        $money = RupiahFormatter::format(...);
        $problemTenants = count(array_filter($report['rows'], fn (array $row): bool => $row['issues'] !== []));
        $clean = $report['issues_count'] === 0;

        return [
            'Arus dana pada periode ' . $this->periodLabel() => [
                ['label' => 'Dibayar siswa (bruto)', 'value' => $money($totals['gross_amount']), 'description' => $totals['payments_count'] . ' pembayaran terverifikasi', 'tone' => 'primary', 'icon' => Heroicon::OutlinedBanknotes],
                ['label' => 'MDR QRIS', 'value' => $money($totals['mdr_amount']), 'description' => 'Biaya acquirer QRIS', 'tone' => 'gray', 'icon' => Heroicon::OutlinedReceiptPercent],
                ['label' => 'Fee platform (pendapatan)', 'value' => $money($totals['platform_fee_amount']), 'description' => 'Pendapatan platform dari tagihan siswa', 'tone' => 'success', 'icon' => Heroicon::OutlinedArrowTrendingUp],
                ['label' => 'Dana bersih ke SSB', 'value' => $money($totals['net_credited']), 'description' => 'Dikreditkan ke dompet SSB', 'tone' => 'info', 'icon' => Heroicon::OutlinedWallet],
            ],
            'Posisi dompet saat ini' => [
                ['label' => 'Kewajiban ke SSB (saldo dompet)', 'value' => $money($totals['balance']), 'description' => 'Dana SSB yang masih dipegang platform', 'tone' => 'primary', 'icon' => Heroicon::OutlinedScale],
                ['label' => 'Menunggu transfer (tertahan)', 'value' => $money($totals['withdrawals_held']), 'description' => 'Penarikan diajukan, belum ditransfer', 'tone' => 'warning', 'icon' => Heroicon::OutlinedClock],
                ['label' => 'Sudah ditransfer ke SSB', 'value' => $money($totals['withdrawals_paid']), 'description' => 'Penarikan selesai pada periode', 'tone' => 'success', 'icon' => Heroicon::OutlinedCheckCircle],
            ],
            'Piutang dan integritas' => [
                ['label' => 'Piutang fee kompetisi dari LTS', 'value' => $money($report['competition_platform_fee_receivable']), 'description' => 'Ditagih manual di luar aplikasi', 'tone' => 'primary', 'icon' => Heroicon::OutlinedReceiptPercent],
                [
                    'label' => 'Pemeriksaan integritas',
                    'value' => $clean ? 'Semua sesuai' : $report['issues_count'] . ' temuan',
                    'description' => $clean ? count($report['rows']) . ' SSB diperiksa' : 'Pada ' . $problemTenants . ' SSB, perlu ditinjau',
                    'tone' => $clean ? 'success' : 'danger',
                    'icon' => $clean ? Heroicon::OutlinedShieldCheck : Heroicon::OutlinedExclamationTriangle,
                ],
            ],
        ];
    }

    /** @return array<string, string> */
    public function tenantOptions(): array
    {
        return Tenant::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array{rows: list<array<string, mixed>>, totals: array<string, int>, competition_platform_fee_receivable: int, issues_count: int}
     */
    public function report(): array
    {
        $bounds = TenantTimezone::utcBounds(
            $this->parseDate($this->from)?->toDateString(),
            $this->parseDate($this->until)?->toDateString(),
            TenantTimezone::DEFAULT,
        );

        return app(WalletReconciliationService::class)->report(
            $bounds['from'],
            $bounds['until'],
            filled($this->tenantId) ? $this->tenantId : null,
        );
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->url(fn (): string => route('platform.wallet-reconciliation.export', array_filter([
                    'from' => $this->from,
                    'until' => $this->until,
                    'tenant_id' => $this->tenantId,
                ])), shouldOpenInNewTab: true),
        ];
    }

    private function parseDate(?string $value): ?CarbonImmutable
    {
        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
