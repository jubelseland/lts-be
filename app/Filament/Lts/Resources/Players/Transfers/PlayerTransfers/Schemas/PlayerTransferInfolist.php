<?php

namespace App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Schemas;

use App\Enums\PlayerTransferStatus;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PlayerTransferInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Riwayat Transfer')
                ->schema([
                    TextEntry::make('player.name')->label('Pemain')->wrap(),
                    TextEntry::make('status')->label('Status')->badge()
                        ->color(fn (PlayerTransferStatus $state): string => $state->getColor())
                        ->formatStateUsing(fn (PlayerTransferStatus $state): string => $state->getLabel()),
                    TextEntry::make('fromMembership.club.name')->label('Klub asal')->wrap(),
                    TextEntry::make('fromMembership.started_at')->label('Mulai di klub asal')->date('d M Y'),
                    TextEntry::make('fromMembership.ended_at')->label('Akhir di klub asal')->date('d M Y')->placeholder('Masih terbuka'),
                    TextEntry::make('toClub.name')->label('Klub tujuan')->wrap(),
                    TextEntry::make('effective_date')->label('Tanggal efektif')->date('d M Y'),
                    TextEntry::make('reason')->label('Alasan / catatan')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('requester.name')->label('Diminta oleh')->placeholder('—'),
                    TextEntry::make('created_at')->label('Waktu permintaan')->dateTime('d M Y H:i'),
                    TextEntry::make('reviewer.name')->label('Diputuskan oleh')->placeholder('—'),
                    TextEntry::make('reviewed_at')->label('Waktu keputusan')->dateTime('d M Y H:i')->placeholder('—'),
                    TextEntry::make('rejection_reason')->label('Alasan penolakan')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('canceller.name')->label('Dibatalkan oleh')->placeholder('—'),
                    TextEntry::make('cancelled_at')->label('Waktu pembatalan')->dateTime('d M Y H:i')->placeholder('—'),
                    TextEntry::make('cancellation_reason')->label('Alasan pembatalan')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('resultingMembership.club.name')->label('Klub pada keanggotaan hasil')->placeholder('Belum terbentuk')->wrap(),
                    TextEntry::make('resultingMembership.started_at')->label('Mulai keanggotaan hasil')->date('d M Y')->placeholder('—'),
                ])->columns(2),
        ]);
    }
}
