<?php

namespace App\Filament\Lts\Resources\Players\Transfers\PlayerTransfers\Schemas;

use App\Models\Club;
use App\Models\Player;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class PlayerTransferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Permintaan Transfer')
                ->description('Transfer ini memindahkan satu keanggotaan klub secara permanen setelah disetujui.')
                ->schema([
                    Select::make('player_id')
                        ->label('Pemain')
                        ->searchable()
                        ->required()
                        ->live()
                        ->getSearchResultsUsing(fn (string $search): array => Player::query()
                            ->where('is_active', true)
                            ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($search) . '%'])
                            ->orderBy('name')->limit(50)->pluck('name', 'id')->all())
                        ->getOptionLabelUsing(fn ($value): ?string => Player::query()->where('is_active', true)->whereKey($value)->value('name')),
                    TextEntry::make('source_membership_context')
                        ->label('Klub asal saat ini')
                        ->state(function (Get $get): string {
                            $player = filled($get('player_id'))
                                ? Player::query()->with('currentMembership.club')->whereKey($get('player_id'))->first()
                                : null;

                            if ($player === null) {
                                return 'Pilih pemain untuk melihat keanggotaan klub yang akan menjadi asal transfer.';
                            }

                            $membership = $player->currentMembership;

                            if ($membership === null) {
                                return 'Pemain belum memiliki keanggotaan klub terbuka.';
                            }

                            $startedAt = CarbonImmutable::parse((string) $membership->started_at);
                            $startedAt->locale('id');

                            return $membership->club->name . ' · mulai ' . $startedAt->translatedFormat('d M Y');
                        }),
                    Select::make('to_club_id')
                        ->label('Klub tujuan')
                        ->searchable()
                        ->required()
                        ->disabled(fn (Get $get): bool => blank($get('player_id')))
                        ->getSearchResultsUsing(function (Get $get, string $search): array {
                            $player = Player::query()->with('currentMembership')->whereKey($get('player_id'))->first();
                            $sourceClubId = $player?->currentMembership?->club_id;

                            return Club::query()->where('is_active', true)
                                ->when($sourceClubId !== null, fn ($query) => $query->whereKeyNot($sourceClubId))
                                ->whereRaw('LOWER(name) LIKE ?', ['%' . mb_strtolower($search) . '%'])
                                ->orderBy('name')->limit(50)->pluck('name', 'id')->all();
                        })
                        ->getOptionLabelUsing(fn ($value): ?string => Club::query()->where('is_active', true)->whereKey($value)->value('name')),
                    DatePicker::make('effective_date')
                        ->label('Tanggal efektif')
                        ->required()
                        ->native(false)
                        ->helperText('Keanggotaan klub asal berakhir sehari sebelumnya; klub tujuan mulai pada tanggal ini.'),
                    Textarea::make('reason')
                        ->label('Alasan / catatan permintaan')
                        ->rows(3)
                        ->maxLength(5000)
                        ->columnSpanFull(),
                ])->columns(2),
        ]);
    }
}
