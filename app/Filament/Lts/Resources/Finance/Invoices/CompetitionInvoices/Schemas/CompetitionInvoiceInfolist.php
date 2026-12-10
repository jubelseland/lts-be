<?php

namespace App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\Schemas;

use App\Models\CompetitionInvoice;
use App\Services\CompetitionFinanceService;
use App\Support\RupiahFormatter;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class CompetitionInvoiceInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('invoice_number')->label('Nomor tagihan')->copyable(),
                TextEntry::make('entry.category.competition.name')->label('Kompetisi'),
                TextEntry::make('entry.category.name')->label('Kelompok usia'),
                TextEntry::make('entry.participant_label')->label('Tim - SSB')->state(fn (CompetitionInvoice $record): string => $record->entry->participantLabel()),
                TextEntry::make('amount')->label('Ditagihkan')->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextEntry::make('paid_total')->label('Diterima')->state(fn (CompetitionInvoice $record, CompetitionFinanceService $service): int => $service->invoiceSummary($record)['paid'])
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextEntry::make('outstanding')->label('Sisa')->state(fn (CompetitionInvoice $record, CompetitionFinanceService $service): int => $service->invoiceSummary($record)['outstanding'])
                    ->formatStateUsing(fn (int $state): string => RupiahFormatter::format($state)),
                TextEntry::make('status')->label('Status')->state(fn (CompetitionInvoice $record, CompetitionFinanceService $service): string => $service->invoiceSummary($record)['status'])
                    ->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                        'unpaid' => 'Belum dibayar', 'partially_paid' => 'Dibayar sebagian', 'paid' => 'Lunas',
                        'cancelled' => 'Dibatalkan', 'overdue' => 'Jatuh tempo', default => $state,
                    }),
                TextEntry::make('issued_at')->label('Diterbitkan')->dateTime('d M Y H:i'),
                TextEntry::make('due_at')->label('Jatuh tempo')->date('d M Y')->placeholder('—'),
                TextEntry::make('cancellation_reason')->label('Alasan pembatalan')->placeholder('—')->columnSpanFull(),
                TextEntry::make('notes')->label('Catatan internal')->placeholder('—')->columnSpanFull(),
            ]);
    }
}
