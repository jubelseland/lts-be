<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Tables;

use App\Enums\CompetitionPaymentStatus;
use App\Models\Competition;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component as LivewireComponent;

class CompetitionInvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('invoice_number')->label('Nomor tagihan')->searchable()->sortable(),
                TextColumn::make('entry.category.competition.name')->label('Kompetisi')->searchable()->sortable()->wrap(),
                TextColumn::make('entry.category.name')->label('Kelompok usia')->searchable(),
                TextColumn::make('entry.participant_label')
                    ->label('Tim - SSB')
                    ->state(fn (CompetitionInvoice $record): string => $record->entry->participantLabel())
                    ->searchable(['entry.display_name', 'entry.tournamentTeam.name', 'entry.tenant.name'])
                    ->wrap(),
                TextColumn::make('amount')->label('Ditagihkan')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))->sortable(),
                TextColumn::make('paid_amount')->label('Diterima')->state(fn (CompetitionInvoice $record, CompetitionFinanceService $service): int => $service->invoiceSummary($record)['paid'])
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('outstanding')->label('Sisa')->state(fn (CompetitionInvoice $record, CompetitionFinanceService $service): int => $service->invoiceSummary($record)['outstanding'])
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(function (CompetitionInvoice $record, CompetitionFinanceService $service): string {
                        if ($record->cancelled_at !== null) {
                            return 'cancelled';
                        }

                        if ($record->payments->contains(
                            fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification && $payment->voided_at === null
                        )) {
                            return 'pending_verification';
                        }

                        return $service->invoiceSummary($record)['status'];
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'unpaid' => 'Belum dibayar', 'partially_paid' => 'Dibayar sebagian', 'paid' => 'Lunas',
                        'cancelled' => 'Dibatalkan', 'overdue' => 'Jatuh tempo', 'pending_verification' => 'Menunggu verifikasi', default => $state,
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'paid' => 'success', 'partially_paid', 'pending_verification' => 'warning', 'cancelled', 'overdue' => 'danger', default => 'gray',
                    }),
                TextColumn::make('due_at')->label('Jatuh tempo')->date('d M Y')->placeholder('—')->sortable(),
            ])
            ->filters([
                Filter::make('competition')->label('Kompetisi')->schema([
                    Select::make('competition_id')->label('Kompetisi')->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Competition::query()
                            ->whereRaw('LOWER(name) LIKE ?', ['%' . Str::lower($search) . '%'])
                            ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn (?string $value): ?string => $value ? Competition::query()->whereKey($value)->value('name') : null),
                ])->query(fn (Builder $query, array $data): Builder => $query->when(
                    $data['competition_id'] ?? null,
                    fn (Builder $query, string $competitionId): Builder => $query->whereHas(
                        'entry.category',
                        fn (Builder $categoryQuery): Builder => $categoryQuery->where('competition_id', $competitionId),
                    ),
                )),
                SelectFilter::make('status')->label('Status')->options([
                    'unpaid' => 'Belum dibayar', 'pending_verification' => 'Menunggu verifikasi', 'partially_paid' => 'Dibayar sebagian', 'paid' => 'Lunas',
                    'overdue' => 'Jatuh tempo', 'cancelled' => 'Dibatalkan',
                ])->query(function (Builder $query, array $data): Builder {
                    $status = $data['value'] ?? null;
                    $paid = "(SELECT COALESCE(SUM(competition_payments.amount), 0) FROM competition_payments WHERE competition_payments.competition_invoice_id = competition_invoices.id AND competition_payments.status = 'verified' AND competition_payments.voided_at IS NULL)";

                    return match ($status) {
                        'pending_verification' => $query->whereHas('payments', fn (Builder $paymentQuery): Builder => $paymentQuery->where('status', CompetitionPaymentStatus::PendingVerification)),
                        'unpaid' => $query->whereNull('cancelled_at')->whereRaw("{$paid} = 0")
                            ->where(fn (Builder $query): Builder => $query->whereNull('due_at')->orWhereDate('due_at', '>=', today()->toDateString())),
                        'partially_paid' => $query->whereNull('cancelled_at')->whereRaw("{$paid} > 0 AND {$paid} < competition_invoices.amount"),
                        'paid' => $query->whereNull('cancelled_at')->whereRaw("{$paid} >= competition_invoices.amount"),
                        'overdue' => $query->whereNull('cancelled_at')->whereDate('due_at', '<', today()->toDateString())
                            ->whereRaw("{$paid} < competition_invoices.amount"),
                        'cancelled' => $query->whereNotNull('cancelled_at'),
                        default => $query,
                    };
                }),
            ])
            ->recordActions([
                Action::make('viewPaymentProof')
                    ->label('Tinjau bukti')
                    ->icon('heroicon-o-eye')
                    ->color('warning')
                    ->modalHeading('Bukti pembayaran pendaftaran')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalWidth('3xl')
                    ->modalContent(fn (CompetitionInvoice $record): View => self::paymentProofView($record))
                    ->action(fn (): null => null)
                    ->visible(fn (CompetitionInvoice $record): bool => self::canViewPendingProof($record)),
                Action::make('verifyPaymentProof')
                    ->label('Setujui pembayaran')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Setujui bukti pembayaran?')
                    ->modalSubmitActionLabel('Setujui pembayaran')
                    ->modalWidth('3xl')
                    ->modalContent(fn (CompetitionInvoice $record): View => self::paymentProofView($record))
                    ->visible(fn (CompetitionInvoice $record): bool => self::canManagePendingProof($record))
                    ->action(function (CompetitionInvoice $record, CompetitionFinanceService $service, LivewireComponent $livewire): void {
                        $payment = self::pendingPayment($record);

                        if (! $payment instanceof CompetitionPayment) {
                            throw ValidationException::withMessages(['payment' => 'Bukti pembayaran tidak lagi menunggu verifikasi. Muat ulang halaman.']);
                        }

                        $service->verifyPaymentProof($payment, self::ltsActor());

                        Notification::make()->success()->title('Pembayaran diverifikasi')->send();
                        $livewire->dispatch('competition-payment-proof-reviewed');
                    }),
                Action::make('rejectPaymentProof')
                    ->label('Tolak bukti')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->modalHeading('Tolak bukti pembayaran')
                    ->modalSubmitActionLabel('Tolak bukti')
                    ->modalWidth('3xl')
                    ->modalContent(fn (CompetitionInvoice $record): View => self::paymentProofView($record))
                    ->schema([
                        Textarea::make('reason')->label('Alasan penolakan')->required()->minLength(3)->maxLength(10000),
                    ])
                    ->visible(fn (CompetitionInvoice $record): bool => self::canManagePendingProof($record))
                    ->action(function (CompetitionInvoice $record, array $data, CompetitionFinanceService $service, LivewireComponent $livewire): void {
                        $payment = self::pendingPayment($record);

                        if (! $payment instanceof CompetitionPayment) {
                            throw ValidationException::withMessages(['payment' => 'Bukti pembayaran tidak lagi menunggu verifikasi. Muat ulang halaman.']);
                        }

                        $service->rejectPaymentProof($payment, $data['reason'], self::ltsActor());

                        Notification::make()->warning()->title('Bukti pembayaran ditolak')->send();
                        $livewire->dispatch('competition-payment-proof-reviewed');
                    }),
                ViewAction::make(),
            ])
            ->defaultSort('issued_at', 'desc')
            ->emptyStateHeading('Belum ada tagihan pendaftaran')
            ->emptyStateDescription('Tagihan dibuat otomatis saat SSB mendaftarkan tim pada kategori berbiaya.');
    }

    private static function pendingPayment(CompetitionInvoice $invoice): ?CompetitionPayment
    {
        return $invoice->payments->first(
            fn (CompetitionPayment $payment): bool => $payment->status === CompetitionPaymentStatus::PendingVerification && $payment->voided_at === null
        );
    }

    private static function canViewPendingProof(CompetitionInvoice $invoice): bool
    {
        $user = auth('lts')->user();

        return self::pendingPayment($invoice) instanceof CompetitionPayment
            && $user instanceof LtsUser
            && $user->is_active
            && $user->hasAnyPermission('competition-finance.view', 'competition-finance.manage');
    }

    private static function canManagePendingProof(CompetitionInvoice $invoice): bool
    {
        $user = auth('lts')->user();

        return self::pendingPayment($invoice) instanceof CompetitionPayment
            && $user instanceof LtsUser
            && $user->is_active
            && $user->hasPermission('competition-finance.manage');
    }

    private static function paymentProofView(CompetitionInvoice $invoice): View
    {
        $payment = self::pendingPayment($invoice);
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

    private static function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser || ! $actor->is_active || ! $actor->hasPermission('competition-finance.manage')) {
            abort(403);
        }

        return $actor;
    }
}
