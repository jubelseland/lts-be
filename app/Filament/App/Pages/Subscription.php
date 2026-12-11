<?php

namespace App\Filament\App\Pages;

use App\Enums\BillingCycle;
use App\Enums\PlatformQrisUsage;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Exceptions\ApiException;
use App\Models\PlatformQris;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\DeploymentModePolicy;
use App\Services\SubscriptionInvoiceService;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use UnitEnum;

/**
 * The SSB's own plan, open bill and payment history. Amounts and payment are for SSB admins only;
 * other staff see which plan is running.
 */
class Subscription extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $slug = 'paket';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string | UnitEnum | null $navigationGroup = 'Akun & Akses';

    protected static ?string $navigationLabel = 'Paket';

    protected static ?string $title = 'Paket Langganan';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.app.pages.subscription';

    /** The unpaid bill on screen, which a proof is sent against even if another has replaced it since. */
    #[Locked]
    public ?string $shownInvoiceId = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return app(DeploymentModePolicy::class)->subscriptionBillingEnabled()
            && $user instanceof User
            && $user->is_active
            && $user->tenant_id !== null;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && static::isAdmin();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => SubscriptionInvoice::query()
                ->where('tenant_id', static::tenantId())
                ->when(! static::isAdmin(), fn (Builder $query): Builder => $query->whereRaw('1 = 0'))
                ->with('latestProof'))
            ->heading('Riwayat tagihan')
            ->columns([
                TextColumn::make('number')->label('Nomor'),
                TextColumn::make('plan_name')->label('Paket'),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('total_amount')->label('Total')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('due_on')->label('Jatuh tempo')->date('d M Y'),
                TextColumn::make('period_ends_on')->label('Aktif sampai')->date('d M Y')->placeholder('-'),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->recordActions([
                Action::make('pdf')
                    ->label('PDF')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->url(fn (SubscriptionInvoice $record): string => route('app.subscription-invoices.pdf', $record))
                    ->openUrlInNewTab(),
                Action::make('viewProof')
                    ->label('Bukti')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->url(fn (SubscriptionInvoice $record): ?string => $record->latestProof === null
                        ? null
                        : route('app.subscription-proofs.download', ['proof' => $record->latestProof, 'inline' => 1]))
                    ->openUrlInNewTab()
                    ->visible(fn (SubscriptionInvoice $record): bool => $record->latestProof !== null),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('Belum ada tagihan');
    }

    /** @return array<int, Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('uploadProof')
                ->label('Unggah bukti bayar')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn (): bool => static::isAdmin()
                    && $this->unsettledInvoice()?->status === SubscriptionInvoiceStatus::Open
                    && PlatformQris::activeFor(PlatformQrisUsage::Subscription) !== null)
                ->modalHeading('Unggah bukti pembayaran')
                ->schema([
                    Hidden::make('invoice_id')
                        ->default(fn (): ?string => $this->shownInvoiceId),
                    FileUpload::make('proof_file')
                        ->label('Foto bukti pembayaran')
                        ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                        ->maxSize(ImageStorage::MAX_SIZE_KB)
                        ->helperText(ImageStorage::uploadHelperText())
                        ->storeFiles(false)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $user = Filament::auth()->user();
                    $invoice = SubscriptionInvoice::query()->where('tenant_id', static::tenantId())->find($data['invoice_id'] ?? null);

                    abort_unless($user instanceof User && $invoice !== null, 403);

                    try {
                        app(SubscriptionPaymentService::class)->submit($user, $invoice, $data['proof_file']);
                    } catch (ValidationException | ApiException $exception) {
                        Notification::make()->danger()->title('Bukti tidak dapat dikirim')->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Bukti pembayaran terkirim')->body('Platform akan memeriksa pembayaran Anda.')->send();
                }),
            Action::make('cancelUpgrade')
                ->label('Batalkan upgrade')
                ->color('gray')
                ->visible(function (): bool {
                    $invoice = static::isAdmin() ? $this->unsettledInvoice() : null;

                    return $invoice?->type === SubscriptionInvoiceType::Upgrade && $invoice->status === SubscriptionInvoiceStatus::Open;
                })
                ->requiresConfirmation()
                ->action(function (): void {
                    $invoice = $this->unsettledInvoice();

                    abort_unless(static::isAdmin() && $invoice !== null, 403);

                    try {
                        app(SubscriptionInvoiceService::class)->cancelUpgrade($invoice);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Upgrade tidak dapat dibatalkan')->body($exception->getMessage())->send();

                        return;
                    }

                    Notification::make()->success()->title('Upgrade dibatalkan')->send();
                }),
            Action::make('cancelScheduledChange')
                ->label('Batalkan perubahan paket')
                ->color('gray')
                ->visible(fn (): bool => static::isAdmin() && $this->currentSubscription()?->next_plan_id !== null)
                ->requiresConfirmation()
                ->action(function (): void {
                    $subscription = $this->currentSubscription();

                    abort_unless($subscription !== null, 403);

                    $this->applyPlanChange($subscription->plan, $subscription->billing_cycle, $subscription->month_count, 'Perubahan paket dibatalkan');
                }),
        ];
    }

    /** The button on each other plan, called from the view with the plan id. */
    public function changePlanAction(): Action
    {
        return Action::make('changePlan')
            ->label(fn (array $arguments): string => $this->changeLabel($this->offeredPlan($arguments)))
            ->visible(fn (): bool => static::isAdmin() && $this->currentSubscription() !== null)
            ->modalHeading(fn (array $arguments): string => $this->changeLabel($this->offeredPlan($arguments)) . ' ke ' . $this->offeredPlan($arguments)?->name)
            ->modalDescription(fn (array $arguments): string => $this->changeLabel($this->offeredPlan($arguments)) === 'Upgrade'
                ? 'Tagihan baru seharga paket ini diterbitkan. Paket aktif setelah pembayaran disetujui, dan sisa masa aktif menjadi bonus hari.'
                : 'Paket yang sedang berjalan tetap aktif. Paket ini berlaku mulai tagihan berikutnya.')
            ->schema(fn (array $arguments): array => [
                Select::make('billing_cycle')
                    ->label('Siklus')
                    ->options(BillingCycle::class)
                    ->default($this->currentSubscription()?->billing_cycle->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live(),
                TextInput::make('month_count')
                    ->label('Jumlah bulan')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(BillingCycle::MAX_MONTH_COUNT)
                    ->default(1)
                    ->required()
                    ->live(onBlur: true)
                    ->visible(fn (Get $get): bool => $this->asCycle($get('billing_cycle')) === BillingCycle::Monthly),
                TextEntry::make('estimate')
                    ->label('Perkiraan')
                    ->state(fn (Get $get): string => $this->changeEstimate($this->offeredPlan($arguments), $this->asCycle($get('billing_cycle')), (int) $get('month_count'))),
            ])
            ->action(function (array $data, array $arguments): void {
                $plan = $this->offeredPlan($arguments);

                abort_unless($plan !== null, 404);

                $this->applyPlanChange($plan, $this->asCycle($data['billing_cycle']), (int) ($data['month_count'] ?? 1), 'Perubahan paket dijadwalkan');
            });
    }

    private function applyPlanChange(SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount, string $scheduledTitle): void
    {
        $user = Filament::auth()->user();
        $subscription = $this->currentSubscription();

        abort_unless($user instanceof User && $subscription !== null, 403);

        try {
            $invoice = app(SubscriptionService::class)->changePlan($subscription, $plan, $cycle, $monthCount, $user);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Paket tidak dapat diganti')->body($exception->getMessage())->send();

            return;
        }

        $invoice === null
            ? Notification::make()->success()->title($scheduledTitle)->send()
            : Notification::make()->success()->title('Tagihan upgrade diterbitkan')->body('Bayar lewat QRIS lalu unggah buktinya.')->send();
    }

    private function changeLabel(?SubscriptionPlan $plan): string
    {
        return $plan !== null && $plan->monthly_price > (int) $this->currentSubscription()?->plan->monthly_price ? 'Upgrade' : 'Turun paket';
    }

    private function changeEstimate(?SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount): string
    {
        $subscription = $this->currentSubscription();

        if ($plan === null || $subscription === null) {
            return '-';
        }

        $monthCount = max(1, min(BillingCycle::MAX_MONTH_COUNT, $monthCount));
        $price = RupiahFormatter::format($plan->price($cycle, $monthCount));

        if ($this->changeLabel($plan) !== 'Upgrade') {
            return $price . ' pada tagihan berikutnya';
        }

        $bonusDays = app(SubscriptionService::class)->estimatedBonusDays($subscription, $plan, $cycle, $monthCount);

        return $price . ($bonusDays > 0 ? ", ditambah kira-kira {$bonusDays} hari bonus" : '');
    }

    private function asCycle(mixed $cycle): BillingCycle
    {
        return $cycle instanceof BillingCycle ? $cycle : (BillingCycle::tryFrom((string) $cycle) ?? BillingCycle::Monthly);
    }

    /** @param array<string, mixed> $arguments */
    private function offeredPlan(array $arguments): ?SubscriptionPlan
    {
        return $this->otherPlans()->firstWhere('id', $arguments['plan'] ?? null);
    }

    /** @return Collection<int, SubscriptionPlan> */
    private function otherPlans(): Collection
    {
        return SubscriptionPlan::query()
            ->where('is_active', true)
            ->where('is_public', true)
            ->whereKeyNot($this->currentSubscription()?->plan_id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    private function currentSubscription(): ?TenantSubscription
    {
        return TenantSubscription::query()->with(['plan', 'nextPlan'])->where('tenant_id', static::tenantId())->first();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $isAdmin = static::isAdmin();
        $invoice = $isAdmin ? $this->unsettledInvoice() : null;
        $this->shownInvoiceId = $invoice?->getKey();
        $lastProof = $invoice?->latestProof()->first();

        $subscription = $this->currentSubscription();

        return [
            'subscription' => $subscription,
            'otherPlans' => $isAdmin && $subscription !== null ? $this->otherPlans() : new Collection,
            'isAdmin' => $isAdmin,
            'invoice' => $invoice,
            'qris' => $invoice?->status === SubscriptionInvoiceStatus::Open
                ? PlatformQris::activeFor(PlatformQrisUsage::Subscription)
                : null,
            'rejectionReason' => $lastProof?->status === SubscriptionPaymentProof::STATUS_REJECTED ? $lastProof->rejection_reason : null,
        ];
    }

    protected function unsettledInvoice(): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()->unsettled()->where('tenant_id', static::tenantId())->first();
    }

    protected static function tenantId(): ?string
    {
        return Filament::auth()->user()?->tenant_id;
    }

    protected static function isAdmin(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->hasRole('admin');
    }
}
