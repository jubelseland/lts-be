<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\RelationManagers;

use App\Enums\CompetitionPaymentStatus;
use App\Models\CompetitionPayment;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Riwayat Pembayaran';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('paid_at')->label('Tanggal')->dateTime('d M Y H:i')->timezone(TenantTimezone::DEFAULT)->sortable(),
            TextColumn::make('amount')->label('Nominal')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))->sortable(),
            TextColumn::make('gross_amount')->label('Total dibayar SSB')
                ->state(fn (CompetitionPayment $record): string => RupiahFormatter::format($record->grossAmount()))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('mdr_amount')->label('MDR QRIS')
                ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('platform_fee_amount')->label('Fee platform')
                ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('net_amount')->label('Diterima bersih')
                ->state(fn (CompetitionPayment $record): string => RupiahFormatter::format($record->netReceivedAmount()))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('method')->label('Metode')->badge(),
            TextColumn::make('reference')->label('Referensi')->placeholder('—'),
            TextColumn::make('status')->label('Verifikasi')->badge()
                ->formatStateUsing(fn (CompetitionPaymentStatus $state): string => $state->getLabel())
                ->color(fn (CompetitionPaymentStatus $state): string => $state->getColor()),
            TextColumn::make('voided_at')->label('Status')->state(fn (CompetitionPayment $record): string => $record->voided_at ? 'Dibatalkan' : 'Aktif')
                ->badge()->color(fn (CompetitionPayment $record): string => $record->voided_at ? 'gray' : 'success'),
            TextColumn::make('void_reason')->label('Alasan pembatalan')->placeholder('—')->wrap(),
        ])->recordActions([
            Action::make('downloadProof')->label('Unduh bukti')->icon('heroicon-o-arrow-down-tray')
                ->url(fn (CompetitionPayment $record): string => route('lts.competition-payment-proofs.download', ['payment' => $record]))
                ->visible(fn (CompetitionPayment $record): bool => filled($record->proof_path)
                    && (auth('lts')->user()?->hasAnyPermission('entries.view', 'competition-finance.view', 'competition-finance.manage') ?? false)),
            Action::make('voidPayment')->label('Batalkan pembayaran')->color('danger')->schema([
                Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(3)->maxLength(10000),
            ])->requiresConfirmation()->visible(fn (CompetitionPayment $record): bool => $record->status === CompetitionPaymentStatus::Verified
                && $record->voided_at === null
                && auth('lts')->user()?->hasPermission('competition-finance.manage') === true)
                ->action(function (CompetitionPayment $record, array $data, CompetitionFinanceService $service): void {
                    $actor = auth('lts')->user();

                    if (! $actor instanceof LtsUser) {
                        throw ValidationException::withMessages(['actor' => 'Akun LTS aktif diperlukan untuk membatalkan pembayaran.']);
                    }

                    $service->voidPayment($record, $data['reason'], $actor);
                    Notification::make()->title('Pembayaran dibatalkan')->warning()->send();
                }),
        ])->defaultSort('paid_at', 'desc')
            ->emptyStateHeading('Belum ada pembayaran')
            ->emptyStateDescription('Pembayaran parsial dan pelunasan akan tercatat di sini.');
    }
}
