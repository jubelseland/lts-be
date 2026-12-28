<?php

namespace App\Filament\App\Resources\SsbWalletEntries\Pages;

use App\Filament\App\Resources\SsbPayoutAccounts\SsbPayoutAccountResource;
use App\Filament\App\Resources\SsbWalletEntries\SsbWalletEntryResource;
use App\Models\SsbPayoutAccount;
use App\Models\User;
use App\Services\SsbWalletOverviewService;
use App\Services\SsbWithdrawalService;
use App\Support\RupiahFormatter;
use App\Support\SsbWalletAccess;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View as ViewContract;

class ListSsbWalletEntries extends ListRecords
{
    /**
     * Withdrawals are requested by the system, so no SSB sees "Tarik Saldo". Set to true to bring the button back.
     */
    private const bool SHOWS_MANUAL_WITHDRAWAL = false;

    protected static string $resource = SsbWalletEntryResource::class;

    protected function authorizeAccess(): void
    {
        abort_unless(SsbWalletEntryResource::canViewAny(), 403);
    }

    public function getHeading(): string | Htmlable
    {
        return 'Dompet Digital';
    }

    public function getHeader(): ?ViewContract
    {
        return view('filament.app.pages.ssb-wallet-dashboard-header', [
            'breadcrumbs' => filament()->hasBreadcrumbs() ? $this->getBreadcrumbs() : [],
            'heading' => $this->getHeading(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.app.pages.ssb-wallet-dashboard')
                ->viewData(fn (): array => $this->overviewData()),
            Section::make('Riwayat transaksi')
                ->description('Lihat pembayaran tagihan siswa, penarikan, nominal, dan bukti transfer.')
                ->extraAttributes(['class' => 'ssb-wallet__history'])
                ->schema([
                    RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
                    EmbeddedTable::make(),
                    RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
                ]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function overviewData(): array
    {
        $user = auth()->user();
        $tenantId = $user instanceof User ? (string) $user->tenant_id : '';
        $overview = app(SsbWalletOverviewService::class);

        return [
            'summary' => $overview->summary($tenantId, TenantTimezone::forUser($user)),
            'transactions' => $overview->recentEntries($tenantId),
            'payoutAccountCards' => $overview->accountCards($tenantId),
            'withdrawalNote' => $overview->withdrawalNote($user instanceof User ? $user->tenant : null),
            'feePolicy' => $overview->feePolicySummary($tenantId),
            'ssbName' => $user instanceof User ? ($user->tenant?->name ?? 'SSB') : 'SSB',
            'walletActions' => collect($this->getCachedHeaderActions())->keyBy(fn ($action): string => $action->getName()),
            'canManage' => SsbWalletAccess::canManage(),
            'timezone' => TenantTimezone::forUser($user),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('managePayoutAccounts')
                ->label('Rekening Pencairan')
                ->icon(Heroicon::OutlinedBuildingLibrary)
                ->iconButton()
                ->tooltip('Kelola rekening pencairan')
                ->url(fn (): string => SsbPayoutAccountResource::getUrl('index'))
                ->visible(fn (): bool => SsbPayoutAccountResource::canViewAny()),
            Action::make('requestWithdrawal')
                ->label('Tarik Saldo')
                ->icon(Heroicon::OutlinedBanknotes)
                ->button()
                ->color('success')
                ->extraAttributes(['x-on:click.stop' => ''])
                ->visible(fn (): bool => self::SHOWS_MANUAL_WITHDRAWAL && SsbWalletAccess::canManage())
                ->disabled(fn (): bool => $this->withdrawalBlockedReason() !== null)
                ->tooltip(fn (): ?string => $this->withdrawalBlockedReason())
                ->modalHeading('Ajukan penarikan dana')
                ->modalDescription(fn (): string => 'Saldo dapat ditarik ' . RupiahFormatter::format($this->withdrawableBalance())
                    . '. Nominal langsung ditahan dari dompet hingga Platform mentransfer atau menolak.')
                ->modalSubmitActionLabel('Ajukan penarikan')
                ->fillForm(fn (): array => ['payout_account_id' => $this->defaultPayoutAccountId()])
                ->schema([
                    Select::make('payout_account_id')
                        ->label('Rekening tujuan')
                        ->options(fn (): array => $this->payoutAccountOptions())
                        ->native(false)
                        ->required(),
                    TextInput::make('amount')
                        ->label('Nominal penarikan')
                        ->prefix('Rp')
                        ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
                        ->stripCharacters('.')
                        ->numeric()
                        ->integer()
                        ->required()
                        ->minValue(fn (): int => $this->minimumWithdrawal())
                        ->maxValue(fn (): int => $this->withdrawableBalance())
                        ->live(debounce: 500)
                        ->afterStateUpdated(fn (TextInput $component) => $this->validateFieldImmediately($component))
                        ->validationMessages([
                            'min' => fn (): string => 'Penarikan minimal ' . RupiahFormatter::format($this->minimumWithdrawal()) . '.',
                            'max' => fn (): string => 'Nominal melebihi saldo yang dapat ditarik (' . RupiahFormatter::format($this->withdrawableBalance()) . ').',
                        ])
                        ->helperText(fn (): string => 'Minimal ' . RupiahFormatter::format($this->minimumWithdrawal())
                            . ', maksimal ' . RupiahFormatter::format($this->withdrawableBalance()) . '.'),
                ])
                ->action(fn (array $data) => SsbWalletAccess::guarded(function () use ($data): void {
                    app(SsbWithdrawalService::class)->request(SsbWalletAccess::actor(), (int) $data['amount'], (string) $data['payout_account_id']);
                    Notification::make()->success()->title('Penarikan diajukan')->body('Platform akan mentransfer ke rekening pencairan.')->send();
                })),
        ];
    }

    /**
     * Livewire's `validateOnly()` ignores a schema field's own messages, so they are passed in explicitly.
     */
    protected function validateFieldImmediately(TextInput $component): void
    {
        $statePath = $component->getStatePath();

        $this->validateOnly($statePath, messages: collect($component->getValidationMessages())
            ->mapWithKeys(fn (string $message, string $rule): array => ["{$statePath}.{$rule}" => $message])
            ->all());
    }

    protected function withdrawalBlockedReason(): ?string
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return null;
        }

        $tenantId = (string) $user->tenant_id;
        $service = app(SsbWithdrawalService::class);

        return match (true) {
            $service->payoutAccountsFor($tenantId)->isEmpty() => 'Lengkapi rekening pencairan terlebih dahulu.',
            $service->hasOpenRequest($tenantId) => 'Masih ada penarikan yang menunggu proses Platform.',
            $this->withdrawableBalance() < $this->minimumWithdrawal() => 'Saldo yang dapat ditarik belum mencapai minimum penarikan ' . RupiahFormatter::format($this->minimumWithdrawal()) . '.',
            default => null,
        };
    }

    protected function minimumWithdrawal(): int
    {
        $user = auth()->user();

        return app(SsbWithdrawalService::class)->minimumAmount($user instanceof User ? (string) $user->tenant_id : null);
    }

    protected function withdrawableBalance(): int
    {
        $user = auth()->user();

        return $user instanceof User
            ? app(SsbWithdrawalService::class)->withdrawableAmount((string) $user->tenant_id)
            : 0;
    }

    protected function defaultPayoutAccountId(): ?string
    {
        $user = auth()->user();

        return $user instanceof User
            ? app(SsbWithdrawalService::class)->defaultPayoutAccount((string) $user->tenant_id)?->getKey()
            : null;
    }

    /**
     * @return array<string, string>
     */
    protected function payoutAccountOptions(): array
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return [];
        }

        return app(SsbWithdrawalService::class)->payoutAccountsFor((string) $user->tenant_id)
            ->mapWithKeys(fn (SsbPayoutAccount $account): array => [
                (string) $account->getKey() => $account->bank_name . ' ' . $account->maskedAccountNumber() . ' a.n. ' . $account->account_holder_name
                    . ($account->is_default ? ' (utama)' : ''),
            ])
            ->all();
    }
}
