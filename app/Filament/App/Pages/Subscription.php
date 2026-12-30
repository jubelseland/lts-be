<?php

namespace App\Filament\App\Pages;

use App\Enums\PlanChangeTiming;
use App\Enums\PlatformQrisUsage;
use App\Enums\SubscriptionFeature;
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
use App\Services\SubscriptionCalculator;
use App\Services\SubscriptionInvoiceService;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use BackedEnum;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View as SchemaView;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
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

    /** The cycle length the plan cards are priced in. */
    public int $shownMonths = 1;

    public function mount(): void
    {
        $subscription = $this->currentSubscription();

        $this->issueDueRenewal($subscription);

        $this->shownMonths = $subscription?->month_count ?? $this->listedPlans(null)->flatMap->cycleMonths()->min() ?? 1;
    }

    /**
     * The nightly job issues renewals. Doing it here too means an admin can still pay on a server where
     * that job has not run.
     */
    private function issueDueRenewal(?TenantSubscription $subscription): void
    {
        if ($subscription !== null && static::isAdmin()) {
            app(SubscriptionInvoiceService::class)->issueRenewalIfDue($subscription);
        }
    }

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
                Action::make('invoice')
                    ->label('Invoice')
                    ->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (SubscriptionInvoice $record): string => route('app.subscription-invoices.show', $record))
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

    /** The button on the card of the plan an unpaid upgrade is for. */
    public function cancelUpgradeAction(): Action
    {
        return Action::make('cancelUpgrade')
            ->label('Batalkan upgrade')
            ->color('gray')
            ->extraAttributes(['class' => 'w-full'])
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
            });
    }

    /** The button on the card of the plan scheduled for the next bill. */
    public function cancelScheduledChangeAction(): Action
    {
        return Action::make('cancelScheduledChange')
            ->label('Batalkan perubahan')
            ->color('gray')
            ->extraAttributes(['class' => 'w-full'])
            ->visible(fn (): bool => static::isAdmin() && $this->currentSubscription()?->next_plan_id !== null)
            ->requiresConfirmation()
            ->modalHeading('Batalkan perubahan paket')
            ->modalDescription(fn (): string => $this->scheduledChangeDescription())
            ->action(function (): void {
                $subscription = $this->currentSubscription();

                abort_unless($subscription !== null, 403);

                $this->applyPlanChange($subscription->paidPlan(), $subscription->paidMonthCount(), 'Perubahan paket dibatalkan');
            });
    }

    /** What is scheduled and from when, so the admin knows what cancelling gives up. */
    private function scheduledChangeDescription(): string
    {
        $subscription = $this->currentSubscription();

        if ($subscription?->nextPlan === null) {
            return 'Tidak ada perubahan paket yang dijadwalkan.';
        }

        $months = (int) $subscription->next_month_count;
        $price = RupiahFormatter::format($subscription->nextPlan->price($months)) . ' ' . SubscriptionPlan::priceSuffix($months);
        $startsOn = $this->changeStartsOn($subscription, $subscription->next_plan_id, $months);
        $when = $startsOn === null
            ? 'setelah pembayaran tagihan berikutnya disetujui'
            : 'untuk masa aktif mulai ' . $startsOn->locale('id')->translatedFormat('j F Y');

        return "Dijadwalkan: paket {$subscription->nextPlan->name}, siklus {$months} bulan ({$price}), berlaku {$when}. "
            . "Jika dibatalkan, tetap paket {$subscription->paidPlan()->name}, siklus {$subscription->paidMonthCount()} bulan.";
    }

    /** First day of the period that will use a change to this plan and cycle, null when it depends on the payment date. */
    private function changeStartsOn(TenantSubscription $subscription, string $planId, int $months): ?CarbonImmutable
    {
        $activeUntil = $subscription->active_until;

        if ($activeUntil === null || $activeUntil->toDateString() < app(SubscriptionService::class)->today()->toDateString()) {
            return null;
        }

        $startsOn = $activeUntil->addDay();
        $invoice = $this->unsettledInvoice();

        // A bill for the old plan that is being verified takes the next period first.
        $oldPlanFirst = $invoice?->status === SubscriptionInvoiceStatus::PendingVerification
            && ($invoice->plan_id !== $planId || $invoice->month_count !== $months);

        return $oldPlanFirst
            ? app(SubscriptionCalculator::class)->periodEnd($startsOn, $invoice->month_count)->addDay()
            : $startsOn;
    }

    /**
     * QRIS and proof upload of the bill named in the arguments: the one on screen when the button was
     * pressed, so a bill replaced in the meantime is refused instead of silently swapped.
     */
    public function payInvoiceAction(): Action
    {
        return Action::make('payInvoice')
            ->label('Bayar tagihan')
            ->visible(fn (): bool => static::isAdmin()
                && $this->unsettledInvoice()?->status === SubscriptionInvoiceStatus::Open
                && PlatformQris::activeFor(PlatformQrisUsage::Subscription) !== null)
            ->modalHeading('Bayar tagihan')
            ->modalWidth(Width::Large)
            ->modalContent(fn (array $arguments): View => $this->invoicePayment($arguments))
            ->schema([$this->proofUpload()])
            ->modalSubmitActionLabel('Kirim bukti pembayaran')
            ->action(function (array $data, array $arguments): void {
                $user = Filament::auth()->user();
                $invoice = $this->ownInvoice($arguments);

                abort_unless($user instanceof User && $invoice !== null, 403);

                $this->sendProof(fn () => app(SubscriptionPaymentService::class)->submit($user, $invoice, $data['proof_file']));
            });
    }

    /** @param array<string, mixed> $arguments */
    private function invoicePayment(array $arguments): View
    {
        $invoice = $this->ownInvoice($arguments);

        return $this->paymentView(
            blockedReason: $invoice?->status === SubscriptionInvoiceStatus::Open ? null : 'Tagihan ini sudah berubah. Tutup jendela ini untuk melihat tagihan terbaru.',
            summary: $invoice === null ? [] : [
                'Nomor' => $invoice->number,
                'Paket' => "{$invoice->plan_name}, {$invoice->month_count} bulan",
                'Jatuh tempo' => $invoice->due_on->locale('id')->translatedFormat('j F Y'),
                'Harga paket' => RupiahFormatter::format($invoice->price_amount),
                ...($invoice->payer_fee_amount > 0 ? ['Biaya MDR QRIS' => RupiahFormatter::format($invoice->payer_fee_amount)] : []),
            ],
            total: $invoice?->total_amount ?? 0,
        );
    }

    /** @param array<string, string> $summary */
    private function paymentView(?string $blockedReason, array $summary, int $total): View
    {
        return view('filament.app.pages.subscription-payment', $this->paymentViewData($blockedReason, $summary, $total));
    }

    /**
     * @param  array<string, string>  $summary
     * @return array{blockedReason: ?string, summary: array<string, string>, total: int, qris: ?PlatformQris, warning: ?string}
     */
    private function paymentViewData(?string $blockedReason, array $summary, int $total, ?string $warning = null): array
    {
        $qris = PlatformQris::activeFor(PlatformQrisUsage::Subscription);

        return [
            'blockedReason' => $blockedReason ?? ($qris === null ? 'QRIS pembayaran belum tersedia. Hubungi admin Platform.' : null),
            'summary' => $summary,
            'total' => $total,
            'qris' => $qris,
            'warning' => $warning,
        ];
    }

    private function proofUpload(): FileUpload
    {
        return FileUpload::make('proof_file')
            ->label('Foto bukti pembayaran')
            ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
            ->maxSize(ImageStorage::MAX_SIZE_KB)
            ->helperText(ImageStorage::uploadHelperText())
            ->storeFiles(false)
            ->required();
    }

    private function sendProof(Closure $send): void
    {
        try {
            $send();
        } catch (ValidationException | ApiException $exception) {
            Notification::make()->danger()->title('Bukti tidak dapat dikirim')->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title('Bukti pembayaran terkirim')->body('Platform akan memeriksa pembayaran Anda.')->send();
    }

    /** @param array<string, mixed> $arguments */
    private function ownInvoice(array $arguments): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()->where('tenant_id', static::tenantId())->find($arguments['invoice'] ?? null);
    }

    /**
     * The button on a plan card. The card passes the plan, the cycle it shows and its total. An upgrade
     * lets the admin pay now in the modal or schedule it for the next bill; any other change only waits
     * for the next bill.
     */
    public function changePlanAction(): Action
    {
        return Action::make('changePlan')
            ->label(fn (array $arguments): string => $this->changeLabel($this->offeredPlan($arguments)))
            ->color(fn (array $arguments): string => $this->changeLabel($this->offeredPlan($arguments)) === 'Turun paket' ? 'gray' : 'primary')
            ->extraAttributes(['class' => 'w-full'])
            ->visible(fn (): bool => static::isAdmin() && $this->currentSubscription() !== null)
            ->modalHeading(function (array $arguments): string {
                $plan = $this->offeredPlan($arguments);
                $label = $this->changeLabel($plan);

                return $label === 'Ganti siklus' ? "{$label} {$plan?->name}" : "{$label} ke {$plan?->name}";
            })
            ->modalDescription(fn (array $arguments): string => $this->isUpgrade($arguments)
                ? 'Pilih kapan paket baru berlaku.'
                : 'Tidak ada pembayaran sekarang. Perubahan ini dipakai di tagihan berikutnya.')
            ->modalIcon(fn (array $arguments): ?Heroicon => match ($this->changeLabel($this->offeredPlan($arguments))) {
                'Turun paket' => Heroicon::OutlinedArrowTrendingDown,
                'Ganti siklus' => Heroicon::OutlinedArrowPath,
                default => null,
            })
            ->modalWidth(Width::Large)
            ->modalContent(fn (array $arguments): ?View => $this->isUpgrade($arguments) ? null : $this->changeSummary($arguments))
            ->schema(fn (array $arguments): array => $this->isUpgrade($arguments) ? $this->upgradeSchema($arguments) : [])
            ->modalSubmitActionLabel(fn (array $arguments): string => $this->isUpgrade($arguments) && $this->chosenTiming() === PlanChangeTiming::Immediately
                ? 'Kirim bukti pembayaran'
                : 'Jadwalkan')
            ->modalSubmitAction(fn (Action $action, array $arguments): Action | bool => $this->isUpgrade($arguments)
                && $this->chosenTiming() === PlanChangeTiming::Immediately
                && $this->upgradeBlockedReason() !== null
                ? false
                : $action)
            ->action(function (array $data, array $arguments): void {
                $plan = $this->offeredPlan($arguments);
                $months = (int) ($arguments['month_count'] ?? 0);

                abort_unless($plan !== null, 404);

                if (! $this->isUpgrade($arguments)) {
                    $this->applyPlanChange($plan, $months, 'Perubahan paket dijadwalkan');

                    return;
                }

                if ($this->timingFrom($data['timing'] ?? null) === PlanChangeTiming::Scheduled) {
                    $this->applyPlanChange($plan, $months, 'Upgrade dijadwalkan', PlanChangeTiming::Scheduled);

                    return;
                }

                $user = Filament::auth()->user();
                $subscription = $this->currentSubscription();

                abort_unless($user instanceof User && $subscription !== null, 403);

                if (! isset($data['proof_file'])) {
                    Notification::make()->danger()->title('Bukti tidak dapat dikirim')->body($this->upgradeBlockedReason() ?? 'Unggah foto bukti pembayaran.')->send();

                    return;
                }

                $this->sendProof(fn () => app(SubscriptionPaymentService::class)
                    ->submitUpgrade($user, $subscription, $plan, $months, (int) ($arguments['total'] ?? 0), $data['proof_file']));
            });
    }

    /**
     * The choice between paying now and waiting for the next bill, with what each one shows.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<int, mixed>
     */
    private function upgradeSchema(array $arguments): array
    {
        $isNow = fn (Get $get): bool => $this->timingFrom($get('timing')) === PlanChangeTiming::Immediately;

        return [
            Radio::make('timing')
                ->hiddenLabel()
                ->options(PlanChangeTiming::class)
                ->default(PlanChangeTiming::Immediately->value)
                ->required()
                ->live(),
            SchemaView::make('filament.app.pages.subscription-payment')
                ->viewData(fn (): array => $this->upgradePayment($arguments))
                ->visible($isNow),
            $this->proofUpload()
                ->visible(fn (Get $get): bool => $isNow($get) && $this->upgradeBlockedReason() === null),
            SchemaView::make('filament.app.pages.subscription-change')
                ->viewData(fn (): array => $this->changeSummaryData($arguments) ?? [])
                ->visible(fn (Get $get): bool => ! $isNow($get) && $this->changeSummaryData($arguments) !== null),
        ];
    }

    /** The timing picked in the open modal; a fresh modal starts on paying now. */
    private function chosenTiming(): PlanChangeTiming
    {
        return $this->timingFrom(data_get($this->mountedActions, '0.data.timing'));
    }

    private function timingFrom(mixed $state): PlanChangeTiming
    {
        return match (true) {
            $state instanceof PlanChangeTiming => $state,
            is_string($state) => PlanChangeTiming::tryFrom($state) ?? PlanChangeTiming::Immediately,
            default => PlanChangeTiming::Immediately,
        };
    }

    /** @param array<string, mixed> $arguments */
    private function isUpgrade(array $arguments): bool
    {
        return $this->changeLabel($this->offeredPlan($arguments)) === 'Upgrade';
    }

    private function upgradeBlockedReason(): ?string
    {
        return match (true) {
            $this->unsettledInvoice()?->status === SubscriptionInvoiceStatus::PendingVerification => 'Masih ada bukti pembayaran yang menunggu verifikasi. Tunggu sampai selesai diperiksa.',
            PlatformQris::activeFor(PlatformQrisUsage::Subscription) === null => 'QRIS pembayaran belum tersedia. Hubungi admin Platform.',
            default => null,
        };
    }

    /**
     * View data for paying an upgrade now, with the days it forfeits.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function upgradePayment(array $arguments): array
    {
        $plan = $this->offeredPlan($arguments);
        $subscription = $this->currentSubscription();
        $months = (int) ($arguments['month_count'] ?? 0);
        $price = $plan?->price($months) ?? 0;

        if ($plan === null || $subscription === null || $price < 1) {
            return $this->paymentViewData('Paket ini sudah tidak ditawarkan. Tutup jendela ini lalu pilih lagi.', [], 0);
        }

        $quote = app(SubscriptionInvoiceService::class)->quote($price);
        $forfeited = app(SubscriptionService::class)->remainingDays($subscription);
        $activeUntil = $subscription->active_until;
        $runningPlan = $subscription->plan ?? $subscription->paidPlan();
        $warning = $forfeited > 0 && $activeUntil !== null
            ? "Sisa {$forfeited} hari paket {$runningPlan->name} (berlaku sampai "
                . $activeUntil->locale('id')->translatedFormat('j F Y')
                . ") akan hangus saat pembayaran disetujui. Paket {$plan->name} berlaku {$months} bulan sejak disetujui."
            : null;

        return $this->paymentViewData(
            blockedReason: $this->upgradeBlockedReason(),
            summary: [
                'Paket' => "{$plan->name}, {$months} bulan",
                'Harga paket' => RupiahFormatter::format($price),
                ...($quote->payerFeeAmount > 0 ? ['Biaya MDR QRIS' => RupiahFormatter::format($quote->payerFeeAmount)] : []),
            ],
            total: $quote->grossAmount,
            warning: $warning,
        );
    }

    /**
     * What a change that waits for the next bill costs then, when it starts, and what it takes away.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function changeSummary(array $arguments): ?View
    {
        $data = $this->changeSummaryData($arguments);

        return $data === null ? null : view('filament.app.pages.subscription-change', $data);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    private function changeSummaryData(array $arguments): ?array
    {
        $plan = $this->offeredPlan($arguments);
        $subscription = $this->currentSubscription();
        $months = (int) ($arguments['month_count'] ?? 0);
        $price = $plan?->price($months) ?? 0;

        if ($plan === null || $subscription === null || $price < 1) {
            return null;
        }

        $current = $subscription->paidPlan();
        $quote = app(SubscriptionInvoiceService::class)->quote($price);

        return [
            'from' => [
                'label' => $subscription->paid_changes === null ? 'Sekarang' : 'Sudah dibayar',
                'name' => $current->name,
                'months' => $subscription->paidMonthCount(),
                'price' => $current->price($subscription->paidMonthCount()),
            ],
            'to' => ['name' => $plan->name, 'months' => $months, 'price' => $price],
            'fee' => $quote->payerFeeAmount,
            'total' => $quote->grossAmount,
            'startsOn' => $this->changeStartsOn($subscription, $plan->getKey(), $months),
            'lost' => array_values(array_filter(
                SubscriptionFeature::cases(),
                fn (SubscriptionFeature $feature): bool => $current->hasFeature($feature) && ! $plan->hasFeature($feature),
            )),
        ];
    }

    private function applyPlanChange(SubscriptionPlan $plan, int $months, string $title, PlanChangeTiming $timing = PlanChangeTiming::Scheduled): void
    {
        $user = Filament::auth()->user();
        $subscription = $this->currentSubscription();

        abort_unless($user instanceof User && $subscription !== null, 403);

        try {
            app(SubscriptionService::class)->changePlan($subscription, $plan, $months, $user, $timing);
        } catch (ValidationException $exception) {
            Notification::make()->danger()->title('Paket tidak dapat diganti')->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title($title)->send();
    }

    private function changeLabel(?SubscriptionPlan $plan): string
    {
        $current = $this->currentSubscription()?->plan;

        return match (true) {
            $plan === null || $current === null => 'Turun paket',
            $plan->is($current) => 'Ganti siklus',
            $plan->isPricierThan($current) => 'Upgrade',
            default => 'Turun paket',
        };
    }

    /** @param array<string, mixed> $arguments */
    private function offeredPlan(array $arguments): ?SubscriptionPlan
    {
        return $this->listedPlans($this->currentSubscription())->firstWhere('id', $arguments['plan'] ?? null);
    }

    /**
     * Every plan on offer with a price, and the running or scheduled one even when it no longer is.
     *
     * @return Collection<int, SubscriptionPlan>
     */
    private function listedPlans(?TenantSubscription $subscription): Collection
    {
        return SubscriptionPlan::query()
            ->where(fn (Builder $query): Builder => $query->where('is_active', true)->where('is_public', true))
            ->when($subscription !== null, fn (Builder $query): Builder => $query->orWhereIn('id', $this->heldPlanIds($subscription)))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (SubscriptionPlan $plan): bool => $plan->cycles !== []
                || ($subscription !== null && in_array($plan->id, $this->heldPlanIds($subscription), true)))
            ->values();
    }

    /** @return list<string> Plans the SSB is on, has paid for, or has scheduled. */
    private function heldPlanIds(TenantSubscription $subscription): array
    {
        return array_values(array_filter([
            $subscription->plan_id,
            $subscription->next_plan_id,
            $subscription->lastPaidChange()['plan_id'] ?? null,
        ]));
    }

    private function currentSubscription(): ?TenantSubscription
    {
        $subscription = TenantSubscription::query()->with(['plan', 'nextPlan'])->where('tenant_id', static::tenantId())->first();

        return $subscription === null ? null : app(SubscriptionService::class)->applyDueChanges($subscription);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $isAdmin = static::isAdmin();
        $invoice = $isAdmin ? $this->unsettledInvoice() : null;
        $lastProof = $invoice?->latestProof()->first();

        $subscription = $this->currentSubscription();

        $plans = $isAdmin ? $this->listedPlans($subscription) : new Collection;

        return [
            'subscription' => $subscription,
            'plans' => $plans,
            'cycleOptions' => $plans->flatMap->cycleMonths()->unique()->sort()->values(),
            'periodDays' => $subscription?->active_until === null || $subscription->period_starts_on === null
                ? null
                : (int) $subscription->period_starts_on->diffInDays($subscription->active_until) + 1,
            'daysLeft' => $subscription?->active_until === null
                ? null
                : (int) app(SubscriptionService::class)->today()->diffInDays($subscription->active_until, false),
            'isAdmin' => $isAdmin,
            'invoice' => $invoice,
            'upgradeInvoice' => $invoice?->type === SubscriptionInvoiceType::Upgrade ? $invoice : null,
            'scheduledStartsOn' => $subscription?->next_plan_id === null
                ? null
                : $this->changeStartsOn($subscription, $subscription->next_plan_id, (int) $subscription->next_month_count),
            'hasQris' => $invoice !== null && PlatformQris::activeFor(PlatformQrisUsage::Subscription) !== null,
            'feeNote' => app(SubscriptionInvoiceService::class)->feeNote(...),
            'totalOf' => fn (int $price): int => app(SubscriptionInvoiceService::class)->quote($price)->grossAmount,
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
