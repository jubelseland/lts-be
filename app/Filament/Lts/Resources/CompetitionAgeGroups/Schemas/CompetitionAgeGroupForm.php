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
                    ->placeholder('Contoh: U12')
                    ->trim()
                    ->required()
                    ->maxLength(120)
                    ->unique(table: CompetitionAgeGroup::class, ignoreRecord: true)
                    ->validationMessages([
                        'required' => 'Nama kelompok usia wajib diisi.',
                        'max' => 'Nama kelompok usia maksimal 120 karakter.',
                        'unique' => 'Nama kelompok usia sudah digunakan.',
                    ]),
                TextInput::make('age')
                    ->label('Usia')
                    ->placeholder('Contoh: 12')
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->suffix('tahun')
                    ->required()
                    ->unique(table: CompetitionAgeGroup::class, ignoreRecord: true)
                    ->validationMessages([
                        'required' => 'Usia wajib diisi.',
                        'numeric' => 'Usia harus berupa angka.',
                        'integer' => 'Usia harus berupa bilangan bulat.',
                        'min' => 'Usia minimal 1 tahun.',
                        'unique' => 'Usia tersebut sudah terdaftar.',
                    ]),
                Toggle::make('is_active')
                    ->label('Status aktif')
                    ->default(true),
            ]);
    }
}
