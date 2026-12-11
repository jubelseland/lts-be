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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Throwable;
use UnitEnum;

class WalletReconciliation extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedScale;

    protected static string | UnitEnum | null $navigationGroup = 'Dompet & Transaksi';

    protected static ?string $navigationLabel = 'Rekonsiliasi Dompet';

    protected static ?string $title = 'Rekonsiliasi Dompet & Pembayaran';

    protected static ?string $slug = 'wallet-reconciliation';

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.platform.pages.wallet-reconciliation';

    public ?string $from = null;

    public ?string $until = null;

    public ?string $tenantId = null;

    /** @var array<string, array<string, mixed>> */
    private array $reports = [];

    public function mount(): void
    {
        $this->from = now(TenantTimezone::DEFAULT)->startOfMonth()->toDateString();
        $this->until = now(TenantTimezone::DEFAULT)->toDateString();
    }

    public function applyPreset(string $preset): void
    {
        [$this->from, $this->until] = static::presetRange($preset) ?? [$this->from, $this->until];

        $this->resetPage($this->getTablePaginationPageName());
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['from', 'until', 'tenantId'], true)) {
            $this->resetPage($this->getTablePaginationPageName());
        }
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Rincian per SSB')
            ->description(fn (): string => $this->filteredRows($this->getTableSearch(), $this->onlyIssues())->count()
                . ' dari ' . count($this->report()['rows']) . ' SSB ditampilkan.')
            ->records(function (?string $search, ?array $filters, ?string $sortColumn, ?string $sortDirection, int | string $page, int | string $recordsPerPage): LengthAwarePaginator {
                $rows = $this->filteredRows($search, (bool) ($filters['only_issues']['isActive'] ?? false))
                    ->when(filled($sortColumn), fn (Collection $rows): Collection => $rows->sortBy($sortColumn, SORT_NATURAL | SORT_FLAG_CASE, $sortDirection === 'desc'));

                return new LengthAwarePaginator($rows->forPage((int) $page, (int) $recordsPerPage), $rows->count(), (int) $recordsPerPage, (int) $page);
            })
            ->columns([
                TextColumn::make('tenant_name')->label('SSB')->weight('medium')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (array $record): string => $record['issues'] === [] ? 'Sesuai' : count($record['issues']) . ' temuan')
                    ->color(fn (array $record): string => $record['issues'] === [] ? 'success' : 'danger')
                    ->description(fn (array $record): ?string => $record['issues'] === [] ? null : implode(' ', $record['issues']))
                    ->wrap(),
                TextColumn::make('payments_count')->label('Pembayaran')->sortable(),
                $this->moneyColumn('gross_amount', 'Bruto'),
                $this->moneyColumn('mdr_amount', 'MDR'),
                $this->moneyColumn('platform_fee_amount', 'Fee platform'),
                $this->moneyColumn('net_credited', 'Kredit dompet'),
                $this->moneyColumn('withdrawals_paid', 'Ditransfer'),
                $this->moneyColumn('withdrawals_held', 'Tertahan'),
                $this->moneyColumn('balance', 'Saldo')->weight('medium'),
            ])
            ->searchable()
            ->searchPlaceholder('Cari nama SSB...')
            ->deferFilters(false)
            ->filters([
                Filter::make('only_issues')->label('Hanya yang bermasalah')->toggle(),
            ])
            ->recordUrl(fn (array $record): ?string => $this->walletUrl($record['wallet_id']))
            ->contentFooter(fn (): View => view('filament.platform.pages.wallet-reconciliation-totals', [
                'totals' => $this->totals($this->filteredRows($this->getTableSearch(), $this->onlyIssues())),
            ]))
            ->emptyStateHeading(fn (): string => $this->onlyIssues() || filled($this->getTableSearch())
                ? 'Tidak ada SSB yang cocok dengan pencarian atau filter ini.'
                : 'Belum ada transaksi dompet.');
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

        return $this->reports["{$this->from}|{$this->until}|{$this->tenantId}"] ??= app(WalletReconciliationService::class)->report(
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

    /** @return Collection<string, array<string, mixed>> */
    private function filteredRows(?string $search, bool $onlyIssues): Collection
    {
        $search = mb_strtolower(trim((string) $search));

        return collect($this->report()['rows'])
            ->filter(fn (array $row): bool => (! $onlyIssues || $row['issues'] !== [])
                && ($search === '' || str_contains(mb_strtolower((string) $row['tenant_name']), $search)))
            ->keyBy('tenant_id');
    }

    private function onlyIssues(): bool
    {
        return (bool) ($this->tableFilters['only_issues']['isActive'] ?? false);
    }

    /**
     * @param  Collection<string, array<string, mixed>>  $rows
     * @return array<string, string>
     */
    private function totals(Collection $rows): array
    {
        $money = fn (string $key): string => RupiahFormatter::format((int) $rows->sum($key));

        return [
            'tenant_name' => 'Total (' . $rows->count() . ' SSB)',
            'payments_count' => (string) $rows->sum('payments_count'),
            'gross_amount' => $money('gross_amount'),
            'mdr_amount' => $money('mdr_amount'),
            'platform_fee_amount' => $money('platform_fee_amount'),
            'net_credited' => $money('net_credited'),
            'withdrawals_paid' => $money('withdrawals_paid'),
            'withdrawals_held' => $money('withdrawals_held'),
            'balance' => $money('balance'),
        ];
    }

    private function moneyColumn(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)->label($label)
            ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
            ->sortable();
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
