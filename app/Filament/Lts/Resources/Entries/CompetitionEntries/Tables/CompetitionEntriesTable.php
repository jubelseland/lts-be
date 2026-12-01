<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries\Tables;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionInvoiceStatus;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Services\CompetitionEntryLifecycleService;
use App\Services\CompetitionFinanceService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CompetitionEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category.competition.name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('category.name')->label('Kelompok usia')->searchable()->sortable(),
                TextColumn::make('participant_label')
                    ->label('Tim turnamen SSB')
                    ->state(fn (CompetitionEntry $record): string => $record->participantLabel())
                    ->searchable(['display_name', 'tournamentTeam.name', 'tenant.name'])
                    ->wrap(),
                TextColumn::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (CompetitionEntryStatus $state): string => $state->getLabel())
                    ->color(fn (CompetitionEntryStatus $state): string => $state->getColor()),
                TextColumn::make('payment_status')->label('Status tagihan')->badge()
                    ->state(fn (CompetitionEntry $record): string => self::paymentStatusLabel($record))
                    ->color(fn (CompetitionEntry $record): string => self::paymentStatusColor($record)),
                TextColumn::make('submitted_at')->label('Diajukan')->dateTime('d M Y H:i')->sortable()->placeholder('—'),
                TextColumn::make('reviewed_at')->label('Ditinjau')->dateTime('d M Y H:i')->sortable()->placeholder('—'),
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
                SelectFilter::make('tenant')->label('Tenant')->relationship('tenant', 'name')->searchable()->preload(),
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
            ->recordActions([
                Action::make('review')
                    ->label('Tinjau')
                    ->icon(Heroicon::OutlinedEye)
                    ->color('gray')
                    ->modalHeading(fn (CompetitionEntry $record): string => 'Tinjau pendaftaran: ' . $record->participantLabel())
                    ->modalDescription('Periksa informasi pendaftaran dan daftar siswa sebelum memproses statusnya.')
                    ->modalWidth('7xl')
                    ->modalContent(fn (CompetitionEntry $record) => view(
                        'filament.lts.resources.entries.competition-entries.review-modal',
                        ['entry' => $record->loadMissing('invoice.payments')],
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelAction(fn (Action $action): Action => $action->label('Tutup'))
                    ->extraModalFooterActions(fn (): array => self::lifecycleActions())
                    ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canView($record)),
            ])
            ->emptyStateHeading('Belum ada pendaftaran')
            ->emptyStateDescription('Pendaftaran tim dari setiap tenant akan tampil di sini untuk ditinjau LTS.');
    }

    /** @return list<Action> */
    private static function lifecycleActions(): array
    {
        return [
            Action::make('submit')
                ->label('Ajukan pendaftaran')
                ->requiresConfirmation()
                ->modalHeading('Ajukan pendaftaran ini?')
                ->modalDescription('Tim turnamen beserta roster siswa akan dikirim untuk ditinjau.')
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && $record->status === CompetitionEntryStatus::Draft)
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry {
                    self::authorizeManagement($record);

                    return $lifecycle->submit($record, self::ltsActor());
                }),
            Action::make('startReview')
                ->label('Mulai tinjau')
                ->requiresConfirmation()
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && $record->status === CompetitionEntryStatus::Submitted)
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry {
                    self::authorizeManagement($record);

                    return $lifecycle->startReview($record);
                }),
            Action::make('approve')
                ->label('Setujui keikutsertaan')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Setujui peserta ini?')
                ->modalDescription('Pendaftaran hanya dapat disetujui jika tagihan kategori lunas dan pembayarannya sudah diverifikasi.')
                ->visible(fn (CompetitionEntry $record): bool => self::canApproveWithoutPendingPaymentProof($record))
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry {
                    self::authorizeManagement($record);

                    return $lifecycle->approve($record, self::ltsActor());
                }),
            Action::make('approvePaymentAndEntry')
                ->label('Setujui tagihan & keikutsertaan')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Verifikasi pembayaran dan setujui pendaftaran?')
                ->modalDescription('Pembayaran akan dicatat lunas dan pendaftaran beserta roster tim akan disetujui dalam satu proses.')
                ->visible(fn (CompetitionEntry $record): bool => self::hasPendingPaymentProof($record)
                    && CompetitionEntryResource::canEdit($record)
                    && $record->status === CompetitionEntryStatus::UnderReview)
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry {
                    self::authorizeManagement($record);

                    return $lifecycle->approveWithPaymentProof($record, self::ltsActor());
                }),
            Action::make('reject')
                ->label('Tolak')
                ->color('danger')
                ->schema([
                    Textarea::make('reason')->label('Alasan penolakan')->required()->maxLength(10000),
                ])
                ->visible(fn (CompetitionEntry $record): bool => CompetitionEntryResource::canEdit($record)
                    && $record->status === CompetitionEntryStatus::UnderReview)
                ->cancelParentActions()
                ->action(function (CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry {
                    self::authorizeManagement($record);

                    return $lifecycle->reject($record, self::ltsActor(), $data['reason']);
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
                ->action(function (CompetitionEntry $record, array $data, CompetitionEntryLifecycleService $lifecycle): CompetitionEntry {
                    self::authorizeManagement($record);

                    return $lifecycle->withdraw($record, self::ltsActor(), $data['reason']);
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

    private static function hasPendingPaymentProof(CompetitionEntry $entry): bool
    {
        return $entry->invoice?->payments?->contains(
            fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification,
        ) ?? false;
    }

    private static function canApproveWithoutPendingPaymentProof(CompetitionEntry $entry): bool
    {
        if (! CompetitionEntryResource::canEdit($entry) || $entry->status !== CompetitionEntryStatus::UnderReview
            || self::hasPendingPaymentProof($entry)) {
            return false;
        }

        $invoice = $entry->invoice;

        if (($entry->category->registration_fee ?? 0) < 1) {
            return true;
        }

        return $invoice instanceof CompetitionInvoice
            && $invoice->cancelled_at === null
            && app(CompetitionFinanceService::class)->invoiceSummary($invoice)['status'] === CompetitionInvoiceStatus::Paid->value;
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
