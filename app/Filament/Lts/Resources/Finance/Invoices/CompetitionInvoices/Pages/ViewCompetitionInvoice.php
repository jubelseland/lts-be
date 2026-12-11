<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Pages;

use App\Enums\CompetitionEntryStatus;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Models\CompetitionInvoice;
use App\Models\LtsUser;
use App\Services\CompetitionFinanceService;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewCompetitionInvoice extends ViewRecord
{
    protected static string $resource = CompetitionInvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('recordPayment')->label('Catat Pembayaran')->color('success')
                ->schema([
                    TextInput::make('amount')->label('Nominal')->numeric()->integer()->minValue(1)->prefix('Rp')->required(),
                    Select::make('method')->label('Metode')->options(CompetitionPaymentMethod::class)->required(),
                    DateTimePicker::make('paid_at')->label('Tanggal dan waktu pembayaran (WIB)')->timezone(TenantTimezone::DEFAULT)->default(now())->required(),
                    TextInput::make('reference')->label('Referensi')->maxLength(180),
                    Textarea::make('notes')->label('Catatan internal')->rows(2)->maxLength(10000),
                ])
                ->fillForm(fn (CompetitionInvoice $record, CompetitionFinanceService $service): array => [
                    'amount' => $service->invoiceSummary($record)['outstanding'],
                    'paid_at' => now(),
                ])
                ->visible(fn (CompetitionInvoice $record): bool => $record->cancelled_at === null
                    && $record->entry?->status === CompetitionEntryStatus::Approved
                    && ! $record->payments()->where('status', CompetitionPaymentStatus::PendingVerification)->exists()
                    && auth('lts')->user()?->hasPermission('competition-finance.manage') === true
                    && app(CompetitionFinanceService::class)->invoiceSummary($record)['outstanding'] > 0)
                ->action(function (CompetitionInvoice $record, array $data, CompetitionFinanceService $service): void {
                    $actor = $this->ltsActor();
                    $service->recordPayment($record, $data['amount'], $data['method'], CarbonImmutable::parse($data['paid_at']), $actor, $data['reference'] ?? null, $data['notes'] ?? null);
                    Notification::make()->title('Pembayaran dicatat')->success()->send();
                    $this->refreshFormData(['payments']);
                }),
            Action::make('cancelInvoice')->label('Batalkan Tagihan')->color('danger')->schema([
                Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(3)->maxLength(10000),
            ])->requiresConfirmation()->visible(fn (CompetitionInvoice $record): bool => $record->cancelled_at === null
                && auth('lts')->user()?->hasPermission('competition-finance.manage') === true
                && ! $record->payments()->whereIn('status', [CompetitionPaymentStatus::PendingVerification, CompetitionPaymentStatus::Verified])
                    ->whereNull('voided_at')->exists())
                ->action(function (CompetitionInvoice $record, array $data, CompetitionFinanceService $service): void {
                    $service->cancelInvoice($record, $data['reason'], $this->ltsActor());
                    Notification::make()->title('Tagihan dibatalkan')->warning()->send();
                    $this->refreshFormData(['cancelled_at', 'cancellation_reason']);
                }),
        ];
    }

    private function ltsActor(): LtsUser
    {
        $actor = auth('lts')->user();

        if (! $actor instanceof LtsUser) {
            throw ValidationException::withMessages(['actor' => 'Akun LTS aktif diperlukan untuk mencatat transaksi.']);
        }

        return $actor;
    }
}
