<?php

namespace App\Filament\Lts\Resources\CompetitionAgeGroups\Schemas;

use App\Models\CompetitionAgeGroup;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class CompetitionAgeGroupForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nama kelompok usia')
                    ->required()
                    ->maxLength(120)
                    ->unique(table: CompetitionAgeGroup::class, ignoreRecord: true),
                TextInput::make('age')
                    ->label('Usia')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->suffix('tahun')
                    ->required()
                    ->unique(table: CompetitionAgeGroup::class, ignoreRecord: true),
                Toggle::make('is_active')
                    ->label('Status aktif')
                    ->default(true),
            ]);
    }
}
