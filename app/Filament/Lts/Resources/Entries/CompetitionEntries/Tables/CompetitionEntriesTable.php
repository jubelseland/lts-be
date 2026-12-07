<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Tables;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionInvoiceStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionFinanceService;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Component as LivewireComponent;

class CompetitionEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('invoice.invoice_number')
                    ->label('Nomor invoice')
                    ->placeholder('—')
                    ->fontFamily('mono')
                    ->copyable()
                    ->searchable()
                    ->forceSearchCaseInsensitive()
                    ->sortable(),
                TextColumn::make('category.competition.name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('category.name')->label('Kelompok usia')->searchable()->sortable(),
                TextColumn::make('participant_label')
                    ->label('Tim turnamen SSB')
                    ->state(fn (CompetitionEntry $record): string => $record->participantLabel())
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $pattern = '%' . mb_strtolower(addcslashes($search, '%_\\')) . '%';

                        return $query
                            ->whereRaw('LOWER(competition_entries.display_name) LIKE ?', [$pattern])
                            ->orWhereHas('tournamentTeam', fn (Builder $teamQuery): Builder => $teamQuery
                                ->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                            ->orWhereHas('tenant', fn (Builder $tenantQuery): Builder => $tenantQuery
                                ->whereRaw('LOWER(name) LIKE ?', [$pattern]));
                    })
                    ->wrap(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (CompetitionEntryStatus $state): string => $state->getLabel())
                    ->color(fn (CompetitionEntryStatus $state): string => $state->getColor()),
                TextColumn::make('payment_status')->label('Status tagihan')->badge()
                    ->state(fn (CompetitionEntry $record): string => self::paymentStatusLabel($record))
                    ->color(fn (CompetitionEntry $record): string => self::paymentStatusColor($record)),
                TextColumn::make('invoice.amount')->label('Ditagihkan')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : RupiahFormatter::format($state))
                    ->placeholder('—')
                    ->sortable()
                    ->visible(fn (): bool => self::canViewFinance())
                    ->toggleable(),
                TextColumn::make('invoice_paid')->label('Diterima')
                    ->state(fn (CompetitionEntry $record): ?int => self::invoiceSummaryValue($record, 'paid'))
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : RupiahFormatter::format($state))
                    ->placeholder('—')
                    ->visible(fn (): bool => self::canViewFinance())
                    ->toggleable(),
                TextColumn::make('invoice_outstanding')->label('Sisa')
                    ->state(fn (CompetitionEntry $record): ?int => self::invoiceSummaryValue($record, 'outstanding'))
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : RupiahFormatter::format($state))
                    ->placeholder('—')
                    ->visible(fn (): bool => self::canViewFinance())
                    ->toggleable(),
                TextColumn::make('invoice.due_at')->label('Jatuh tempo')
                    ->date('d M Y')
                    ->placeholder('—')
                    ->sortable()
                    ->visible(fn (): bool => self::canViewFinance())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('submitted_at')->label('Diajukan')->dateTime('d M Y H:i')->sortable()->placeholder('—'),
                TextColumn::make('reviewed_at')->label('Ditinjau')->dateTime('d M Y H:i')->sortable()->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options([
                    CompetitionEntryStatus::Submitted->value => CompetitionEntryStatus::Submitted->getLabel(),
                    CompetitionEntryStatus::UnderReview->value => CompetitionEntryStatus::UnderReview->getLabel(),
                    CompetitionEntryStatus::Approved->value => CompetitionEntryStatus::Approved->getLabel(),
                    CompetitionEntryStatus::Rejected->value => CompetitionEntryStatus::Rejected->getLabel(),
                    CompetitionEntryStatus::Withdrawn->value => CompetitionEntryStatus::Withdrawn->getLabel(),
                ]),
                SelectFilter::make('competition')->label('Kompetisi')->relationship('category.competition', 'name')->searchable()->preload(),
                SelectFilter::make('age_group')->label('Kelompok usia')->relationship(
                    'category.ageGroup',
                    'name',
                    modifyQueryUsing: fn (Builder $query): Builder => $query->distinct(),
                )->searchable()->preload(),
                SelectFilter::make('participant')->label('Peserta')->relationship('tournamentTeam', 'name')->searchable()->preload(),
                SelectFilter::make('tenant')->label('SSB')->relationship('tenant', 'name')->searchable()->preload(),
                SelectFilter::make('invoice_status')->label('Status tagihan')->options([
                    'no_invoice' => 'Tanpa tagihan',
                    'pending_verification' => 'Menunggu verifikasi',
                    'unpaid' => 'Belum dibayar',
                    'partially_paid' => 'Dibayar sebagian',
                    'paid' => 'Lunas',
                    'cancelled' => 'Dibatalkan',
                ])->query(function (Builder $query, array $data): Builder {
                    $status = $data['value'] ?? null;
                    $verifiedPayments = "(SELECT COALESCE(SUM(competition_payments.amount), 0) FROM competition_payments WHERE competition_payments.competition_invoice_id = competition_invoices.id AND competition_payments.status = 'verified' AND competition_payments.voided_at IS NULL)";

                    return match ($status) {
                        'no_invoice' => $query->whereDoesntHave('invoice'),
                        'pending_verification' => $query->whereHas('invoice.payments', fn (Builder $payments): Builder => $payments->where('status', 'pending_verification')),
                        'unpaid' => $query->whereHas('invoice', fn (Builder $invoice): Builder => $invoice
                            ->whereNull('cancelled_at')->whereRaw("{$verifiedPayments} = 0")
                            ->whereDoesntHave('payments', fn (Builder $payments): Builder => $payments->where('status', 'pending_verification'))),
                        'partially_paid' => $query->whereHas('invoice', fn (Builder $invoice): Builder => $invoice
                            ->whereNull('cancelled_at')->whereRaw("{$verifiedPayments} > 0 AND {$verifiedPayments} < competition_invoices.amount")),
                        'paid' => $query->whereHas('invoice', fn (Builder $invoice): Builder => $invoice
                            ->whereNull('cancelled_at')->whereRaw("{$verifiedPayments} >= competition_invoices.amount")),
                        'cancelled' => $query->whereHas('invoice', fn (Builder $invoice): Builder => $invoice->whereNotNull('cancelled_at')),
                        default => $query,
                    };
                }),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 3, 'xl' => 5])
            ->deferFilters(false)
            ->recordActions([
                Action::make('viewPaymentProof')
                    ->label('Lihat bukti pembayaran')
                    ->icon(Heroicon::OutlinedPhoto)
                    ->iconButton()
                    ->tooltip('Lihat bukti pembayaran yang diunggah SSB')
                    ->color('info')
                    ->modalHeading(fn (CompetitionEntry $record): string => 'Bukti pembayaran: ' . $record->participantLabel())
                    ->modalWidth('2xl')
                    ->modalContent(fn (CompetitionEntry $record) => view(
                        'filament.lts.resources.entries.competition-entries.payment-proof-modal',
                        ['payment' => self::latestProofPayment($record)],
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelAction(fn (Action $action): Action => $action->label('Tutup'))
                    ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canView($record)
                        && self::latestProofPayment($record) instanceof CompetitionPayment),
                Action::make('review')
                    ->label(fn (CompetitionEntry $record): string => self::isPendingReview($record) ? 'Proses' : 'Tinjau')
                    ->icon(fn (CompetitionEntry $record): Heroicon => self::isPendingReview($record)
                        ? Heroicon::OutlinedClipboardDocumentCheck
                        : Heroicon::OutlinedEye)
                    ->iconButton()
                    ->tooltip(fn (CompetitionEntry $record): string => self::isPendingReview($record)
                        ? 'Proses pendaftaran: periksa data, bukti pembayaran, dan pilih Terima atau Tolak.'
                        : 'Tinjau pendaftaran: lihat detail pendaftaran, tagihan, dan daftar siswa.')
                    ->color(fn (CompetitionEntry $record): string => self::isPendingReview($record) ? 'primary' : 'gray')
                    ->modalHeading(fn (CompetitionEntry $record): string => (self::isPendingReview($record) ? 'Proses' : 'Tinjau') . ' pendaftaran: ' . $record->participantLabel())
                    ->modalDescription(fn (CompetitionEntry $record): string => self::isPendingReview($record)
                        ? 'Periksa informasi pendaftaran, bukti pembayaran, dan daftar siswa sebelum memilih Terima atau Tolak.'
                        : 'Detail informasi pendaftaran, bukti pembayaran, dan daftar siswa.')
                    ->modalWidth('7xl')
                    ->modalContent(fn (CompetitionEntry $record) => view(
                        'filament.lts.resources.entries.competition-entries.review-modal',
                        ['entry' => $record->loadMissing('invoice.payments')],
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelAction(fn (Action $action): Action => $action->label('Tutup'))
                    ->extraModalFooterActions(fn (): array => self::lifecycleActions())
                    ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canView($record)),
                Action::make('verifyPaymentProof')
                    ->label('Setujui pembayaran')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip('Setujui pembayaran yang menunggu verifikasi')
                    ->color('success')
                    ->modalHeading('Verifikasi bukti pembayaran')
                    ->modalSubmitActionLabel('Setujui pembayaran')
                    ->modalWidth('3xl')
                    ->modalContent(fn (CompetitionEntry $record): View => self::invoicePaymentProofView($record))
                    ->visible(fn (CompetitionEntry $record): bool => self::canManageApprovedPendingProof($record))
                    ->action(function (CompetitionEntry $record, CompetitionFinanceService $service, LivewireComponent $livewire): void {
                        abort_unless(self::canManageFinance(), 403);
                        $payment = self::pendingInvoicePayment($record);

                        if (! $payment instanceof CompetitionPayment) {
                            throw ValidationException::withMessages(['payment' => 'Bukti pembayaran tidak lagi menunggu verifikasi. Muat ulang halaman.']);
                        }

                        $service->verifyPaymentProof($payment, self::ltsActor());

                        Notification::make()->success()->title('Pembayaran diverifikasi')->send();
                        $livewire->dispatch('competition-payment-proof-reviewed');
                    }),
                Action::make('rejectPaymentProof')
                    ->label('Tolak bukti')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->iconButton()
                    ->tooltip('Tolak bukti pembayaran yang diunggah SSB')
                    ->color('danger')
                    ->modalHeading('Tolak bukti pembayaran')
                    ->modalSubmitActionLabel('Tolak bukti')
                    ->modalWidth('3xl')
                    ->modalContent(fn (CompetitionEntry $record): View => self::invoicePaymentProofView($record))
                    ->schema([
                        Textarea::make('reason')->label('Alasan penolakan')->required()->minLength(3)->maxLength(10000),
                    ])
                    ->visible(fn (CompetitionEntry $record): bool => self::canManageApprovedPendingProof($record))
                    ->action(function (CompetitionEntry $record, array $data, CompetitionFinanceService $service, LivewireComponent $livewire): void {
                        abort_unless(self::canManageFinance(), 403);
                        $payment = self::pendingInvoicePayment($record);

                        if (! $payment instanceof CompetitionPayment) {
                            throw ValidationException::withMessages(['payment' => 'Bukti pembayaran tidak lagi menunggu verifikasi. Muat ulang halaman.']);
                        }

                        $service->rejectPaymentProof($payment, $data['reason'], self::ltsActor());

                        Notification::make()->warning()->title('Bukti pembayaran ditolak')->send();
                        $livewire->dispatch('competition-payment-proof-reviewed');
                    }),
                Action::make('recordPayment')
                    ->label('Catat pembayaran')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->iconButton()
                    ->tooltip('Catat pembayaran manual untuk tagihan ini')
                    ->color('success')
                    ->modalHeading(fn (CompetitionEntry $record): string => 'Catat pembayaran: ' . ($record->invoice instanceof CompetitionInvoice ? $record->invoice->invoice_number : $record->participantLabel()))
                    ->schema([
                        TextInput::make('amount')->label('Nominal')->numeric()->integer()->minValue(1)->prefix('Rp')->required(),
                        Select::make('method')->label('Metode')->options(CompetitionPaymentMethod::class)->required(),
                        DateTimePicker::make('paid_at')->label('Tanggal dan waktu pembayaran')->default(now())->required(),
                        TextInput::make('reference')->label('Referensi')->maxLength(180),
                        Textarea::make('notes')->label('Catatan internal')->rows(2)->maxLength(10000),
                    ])
                    ->fillForm(fn (CompetitionEntry $record): array => [
                        'amount' => self::invoiceSummaryValue($record, 'outstanding') ?? 0,
                        'paid_at' => now(),
                    ])
                    ->visible(fn (CompetitionEntry $record): bool => self::canRecordPayment($record))
                    ->action(function (CompetitionEntry $record, array $data, CompetitionFinanceService $service, LivewireComponent $livewire): void {
                        abort_unless(self::canManageFinance(), 403);
                        $invoice = $record->invoice;

                        if (! $invoice instanceof CompetitionInvoice) {
                            throw ValidationException::withMessages(['invoice' => 'Tagihan tidak ditemukan.']);
                        }

                        $service->recordPayment(
                            $invoice,
                            $data['amount'],
                            $data['method'],
                            CarbonImmutable::parse($data['paid_at']),
                            self::ltsActor(),
                            $data['reference'] ?? null,
                            $data['notes'] ?? null,
                        );

                        Notification::make()->title('Pembayaran dicatat')->success()->send();
                        $livewire->dispatch('competition-payment-proof-reviewed');
                    }),
                Action::make('cancelInvoice')
                    ->label('Batalkan tagihan')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->iconButton()
                    ->tooltip('Batalkan tagihan pendaftaran ini')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading(fn (CompetitionEntry $record): string => 'Batalkan tagihan: ' . ($record->invoice instanceof CompetitionInvoice ? $record->invoice->invoice_number : $record->participantLabel()))
                    ->schema([
                        Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(3)->maxLength(10000),
                    ])
                    ->visible(fn (CompetitionEntry $record): bool => self::canCancelInvoice($record))
                    ->action(function (CompetitionEntry $record, array $data, CompetitionFinanceService $service, LivewireComponent $livewire): void {
                        abort_unless(self::canManageFinance(), 403);
                        $invoice = $record->invoice;

                        if (! $invoice instanceof CompetitionInvoice) {
                            throw ValidationException::withMessages(['invoice' => 'Tagihan tidak ditemukan.']);
                        }

                        $service->cancelInvoice($invoice, $data['reason'], self::ltsActor());

                        Notification::make()->title('Tagihan dibatalkan')->warning()->send();
                        $livewire->dispatch('competition-payment-proof-reviewed');
                    }),
                Action::make('viewInvoice')
                    ->label('Detail tagihan')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->iconButton()
                    ->tooltip('Buka detail tagihan & riwayat pembayaran')
                    ->color('gray')
                    ->url(fn (CompetitionEntry $record): ?string => $record->invoice instanceof CompetitionInvoice
                        ? CompetitionInvoiceResource::getUrl('view', ['record' => $record->invoice])
                        : null)
                    ->visible(fn (CompetitionEntry $record): bool => $record->invoice instanceof CompetitionInvoice
                        && CompetitionInvoiceResource::canView($record->invoice)),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query
                ->orderByRaw('COALESCE(competition_entries.submitted_at, competition_entries.created_at) DESC')
                ->orderByDesc('competition_entries.created_at')
                ->orderByDesc('competition_entries.id'))
            ->emptyStateHeading('Belum ada pendaftaran')
            ->emptyStateDescription('Pendaftaran tim dari setiap tenant akan tampil di sini untuk diproses LTS.');
    }

    /** @return list<Action> */
    private static function lifecycleActions(): array
    {
        return [
            Action::make('submit')
                ->label('Ajukan pendaftaran')
                ->requiresConfirmation()
                ->modalHeading('Ajukan pendaftaran ini?')
                ->modalDescription('Tim turnamen beserta roster siswa akan dikirim untuk diproses.')
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && $record->status === CompetitionEntryStatus::Draft)
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry {
                    self::authorizeManagement($record);

                    return $lifecycle->submit($record, self::ltsActor());
                }),
            Action::make('accept')
                ->label('Terima')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Terima pendaftaran ini?')
                ->modalDescription(fn (CompetitionEntry $record): string => self::hasPendingPaymentProof($record)
                    ? 'Bukti pembayaran akan diverifikasi lunas dan pendaftaran beserta roster tim akan langsung diterima.'
                    : 'Pendaftaran beserta roster tim akan langsung diterima.')
                ->visible(fn (CompetitionEntry $record): bool => self::canProcessEntry($record))
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle, LivewireComponent $livewire): CompetitionEntry {
                    self::authorizeManagement($record);

                    $updated = self::hasPendingPaymentProof($record)
                        ? $lifecycle->approveWithPaymentProof($record, self::ltsActor())
                        : $lifecycle->approve($record, self::ltsActor());

                    $livewire->dispatch('competition-payment-proof-reviewed');

                    return $updated;
                }),
            Action::make('reject')
                ->label('Tolak')
                ->color('danger')
                ->schema([
                    Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => self::canProcessEntry($record))
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle, LivewireComponent $livewire): CompetitionEntry {
                    self::authorizeManagement($record);

                    $updated = $lifecycle->reject($record, self::ltsActor(), $data['reason']);
                    $livewire->dispatch('competition-payment-proof-reviewed');

                    return $updated;
                }),
            Action::make('withdraw')
                ->label('Tarik pendaftaran')
                ->color('gray')
                ->schema([
                    Textarea::make('reason')->label('Alasan penarikan')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && $record->status->canTransitionTo(CompetitionEntryStatus::Withdrawn)
                    && ($record->status !== CompetitionEntryStatus::Approved || $record->competition->status === CompetitionStatus::Registration))
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle, LivewireComponent $livewire): CompetitionEntry {
                    self::authorizeManagement($record);

                    $updated = $lifecycle->withdraw($record, self::ltsActor(), $data['reason']);
                    $livewire->dispatch('competition-payment-proof-reviewed');

                    return $updated;
                }),
        ];
    }

    private static function authorizeManagement(CompetitionEntry $record): void
    {
        abort_unless(CompetitionEntryResource::canEdit($record), 403);
    }

    private static function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            abort(403);
        }

        return $actor;
    }

    private static function isPendingReview(CompetitionEntry $entry): bool
    {
        return in_array($entry->status, [
            CompetitionEntryStatus::Draft,
            CompetitionEntryStatus::Submitted,
            CompetitionEntryStatus::UnderReview,
        ], true);
    }

    private static function canProcessEntry(CompetitionEntry $entry): bool
    {
        return CompetitionEntryResource::canEdit($entry)
            && in_array($entry->status, [CompetitionEntryStatus::Submitted, CompetitionEntryStatus::UnderReview], true);
    }

    private static function latestProofPayment(CompetitionEntry $entry): ?CompetitionPayment
    {
        $entry->loadMissing('invoice.payments');
        $payments = $entry->invoice?->payments;

        if ($payments === null) {
            return null;
        }

        return $payments
            ->first(fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification && filled($payment->proof_path))
            ?? $payments
                ->filter(fn (CompetitionPayment $payment): bool => filled($payment->proof_path))
                ->sortByDesc('created_at')
                ->first();
    }

    private static function hasPendingPaymentProof(CompetitionEntry $entry): bool
    {
        $entry->loadMissing('invoice.payments');

        return $entry->invoice?->payments?->contains(
            fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification,
        ) ?? false;
    }

    private static function paymentStatusLabel(CompetitionEntry $entry): string
    {
        $invoice = $entry->invoice;

        if (! $invoice instanceof CompetitionInvoice) {
            return 'Tanpa biaya';
        }

        if ($invoice->cancelled_at !== null) {
            return 'Dibatalkan';
        }

        $status = app(CompetitionFinanceService::class)->invoiceSummary($invoice)['status'];

        if ($status === CompetitionInvoiceStatus::Paid->value) {
            return 'Lunas';
        }

        if (self::hasPendingPaymentProof($entry)) {
            return 'Menunggu verifikasi';
        }

        $latestPayment = $invoice->payments->sortByDesc('created_at')->first();

        if ($latestPayment instanceof CompetitionPayment && $latestPayment->status === CompetitionPaymentStatus::Rejected) {
            return 'Bukti ditolak';
        }

        return match ($status) {
            CompetitionInvoiceStatus::PartiallyPaid->value => 'Dibayar sebagian',
            CompetitionInvoiceStatus::Overdue->value => 'Jatuh tempo',
            default => 'Belum dibayar',
        };
    }

    private static function canViewFinance(): bool
    {
        $user = auth('lts')->user();

        return $user instanceof LtsUser
            && $user->is_active
            && $user->hasAnyPermission('competition-finance.view', 'competition-finance.manage');
    }

    private static function canManageFinance(): bool
    {
        $user = auth('lts')->user();

        return $user instanceof LtsUser
            && $user->is_active
            && $user->hasPermission('competition-finance.manage');
    }

    /** @param 'amount'|'paid'|'outstanding' $key */
    private static function invoiceSummaryValue(CompetitionEntry $entry, string $key): ?int
    {
        $invoice = $entry->invoice;

        if (! $invoice instanceof CompetitionInvoice) {
            return null;
        }

        return (int) app(CompetitionFinanceService::class)->invoiceSummary($invoice)[$key];
    }

    private static function pendingInvoicePayment(CompetitionEntry $entry): ?CompetitionPayment
    {
        $entry->loadMissing('invoice.payments');

        return $entry->invoice?->payments->first(
            fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification
                && $payment->voided_at === null,
        );
    }

    private static function canManageApprovedPendingProof(CompetitionEntry $entry): bool
    {
        return self::canManageFinance()
            && $entry->status === CompetitionEntryStatus::Approved
            && $entry->invoice instanceof CompetitionInvoice
            && $entry->invoice->cancelled_at === null
            && self::pendingInvoicePayment($entry) instanceof CompetitionPayment;
    }

    private static function canRecordPayment(CompetitionEntry $entry): bool
    {
        $invoice = $entry->invoice;

        if (! self::canManageFinance()
            || ! $invoice instanceof CompetitionInvoice
            || $invoice->cancelled_at !== null
            || $entry->status !== CompetitionEntryStatus::Approved) {
            return false;
        }

        if (self::pendingInvoicePayment($entry) instanceof CompetitionPayment) {
            return false;
        }

        return app(CompetitionFinanceService::class)->invoiceSummary($invoice)['outstanding'] > 0;
    }

    private static function canCancelInvoice(CompetitionEntry $entry): bool
    {
        $invoice = $entry->invoice;

        if (! self::canManageFinance() || ! $invoice instanceof CompetitionInvoice || $invoice->cancelled_at !== null) {
            return false;
        }

        $entry->loadMissing('invoice.payments');

        return ! $invoice->payments->contains(
            fn (CompetitionPayment $payment): bool => $payment->voided_at === null
                && in_array($payment->status, [
                    CompetitionPaymentStatus::PendingVerification,
                    CompetitionPaymentStatus::Verified,
                ], true),
        );
    }

    private static function invoicePaymentProofView(CompetitionEntry $entry): View
    {
        $payment = self::pendingInvoicePayment($entry);
        $previewUrl = $payment instanceof CompetitionPayment
            && filled($payment->proof_path)
            && Storage::disk('s3')->exists($payment->proof_path)
                ? ImageStorage::temporaryUrl($payment->proof_path)
                : null;

        return view('filament.lts.resources.finance.invoices.competition-invoices.payment-proof', [
            'payment' => $payment,
            'previewUrl' => $previewUrl,
        ]);
    }

    private static function paymentStatusColor(CompetitionEntry $entry): string
    {
        return match (self::paymentStatusLabel($entry)) {
            'Lunas' => 'success',
            'Menunggu verifikasi', 'Dibayar sebagian' => 'warning',
            'Dibatalkan', 'Bukti ditolak', 'Jatuh tempo' => 'danger',
            default => 'gray',
        };
    }
}
