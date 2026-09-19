<?php

namespace App\Filament\App\Resources\FinanceBills\RelationManagers;

use App\Actions\Finance\SettleFinancePayment;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\User;
use App\Support\TenantTimezone;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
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
                TextColumn::make('channel')->label('Kanal')->badge(),
                TextColumn::make('amount')->label('Nominal')->numeric(),
                TextColumn::make('status')->label('Status')->badge(),
                TextColumn::make('expires_at')->label('Kadaluarsa')->dateTime()->timezone(fn (): string => TenantTimezone::forUser(auth()->user())),
            ])
            ->recordActions([
                Action::make('settle')
                    ->label('Settle')
                    ->color('success')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->iconButton()
                    ->tooltip('Setel pembayaran')
                    ->requiresConfirmation()
                    ->visible(fn (FinancePaymentAttempt $record): bool => $record->status !== 'paid' && static::canSettle())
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
