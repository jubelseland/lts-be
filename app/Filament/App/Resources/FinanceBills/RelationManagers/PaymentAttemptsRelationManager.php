<?php

namespace App\Filament\App\Resources\FinanceBills\RelationManagers;

use App\Actions\Finance\SettleFinancePayment;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\User;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PaymentAttemptsRelationManager extends RelationManager
{
    protected static string $relationship = 'paymentAttempts';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = auth()->user();

        return $ownerRecord instanceof FinanceBill
            && $user instanceof User
            && (string) $ownerRecord->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('finance_payment.view'));
    }

    public function form(Schema $schema): Schema
    {
        return $schema;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('external_reference')->label('Referensi'),
                TextColumn::make('paymentMethod.name')->label('Metode pembayaran')->badge(),
                TextColumn::make('amount')->label('Nominal')->numeric(),
                TextColumn::make('status')
                    ->label('Status')
                    ->formatStateUsing(fn (?string $state): ?string => StudentValueLabel::status($state))
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'paid' => 'success',
                        'pending' => 'warning',
                        'failed', 'cancelled' => 'danger',
                        'expired' => 'gray',
                        default => 'gray',
                    }),
                TextColumn::make('expires_at')->label('Kadaluarsa')->dateTime()->timezone(fn (): string => TenantTimezone::forUser(auth()->user())),
            ])
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('created_at')
                ->orderByDesc('id'))
            ->recordActions([
                Action::make('settle')
                    ->label(fn (FinancePaymentAttempt $record): string => match (true) {
                        $record->provider === 'btn_snap' => 'Menunggu verifikasi BTN',
                        $record->isPlatformQris() => 'Diverifikasi oleh Platform',
                        default => 'Setel pembayaran',
                    })
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip(fn (FinancePaymentAttempt $record): string => match (true) {
                        $record->provider === 'btn_snap' => 'Status BTN akan berubah menjadi lunas setelah pembayaran dikonfirmasi oleh bank.',
                        $record->isPlatformQris() => 'Bukti QRIS diverifikasi oleh Platform.',
                        default => 'Setel pembayaran',
                    })
                    ->requiresConfirmation()
                    ->visible(fn (FinancePaymentAttempt $record): bool => $record->status !== 'paid' && static::canSettle())
                    ->disabled(fn (FinancePaymentAttempt $record): bool => $record->provider === 'btn_snap' || $record->isPlatformQris())
                    ->action(function (FinancePaymentAttempt $record): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User, 403);

                        app(SettleFinancePayment::class)($user, (string) $record->id);
                    }),
            ])
            ->poll('10s');
    }

    private static function canSettle(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->hasRole('admin') || $user->hasPermission('finance_payment.record'));
    }
}
