<?php

namespace App\Filament\Lts\Resources\Venues\Schemas;

use App\Filament\Lts\Forms\AdministrativeAddressFields;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class VenueForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas venue')
                    ->description('Nama dan status venue yang dapat digunakan untuk jadwal pertandingan.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Nama venue')
                            ->placeholder('Contoh: Stadion Pakansari')
                            ->required()
                            ->maxLength(180),
                        Toggle::make('is_active')->label('Venue aktif')->default(true),
                        Textarea::make('notes')
                            ->label('Catatan')
                            ->placeholder('Tambahkan informasi akses, fasilitas, atau catatan untuk panitia.')
                            ->rows(3)
                            ->maxLength(2000)
                            ->columnSpanFull(),
                    ]),
                Section::make('Alamat dan lokasi')
                    ->description('Alamat jalan dan wilayah bersifat opsional. Pilih wilayah secara berurutan sampai tingkat yang diketahui; koordinat juga opsional.')
                    ->columns(['default' => 1, 'md' => 2])
                    ->columnSpanFull()
                    ->extraAttributes(['class' => 'lts-venue-address'])
                    ->schema([
                        ...AdministrativeAddressFields::make(required: false, requireCompleteHierarchy: false),
                        TextInput::make('latitude')
                            ->label('Latitude')
                            ->placeholder('Contoh: -6.4850')
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90)
                            ->step(0.0000001),
                        TextInput::make('longitude')
                            ->label('Longitude')
                            ->placeholder('Contoh: 106.8950')
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->step(0.0000001),
                    ]),
            ]);
    }
}
