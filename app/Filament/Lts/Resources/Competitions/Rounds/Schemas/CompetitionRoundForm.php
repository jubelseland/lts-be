<?php

namespace App\Filament\Lts\Resources\Competitions\Rounds\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CompetitionRoundForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Nama babak')->required()->maxLength(120),
            ]);
    }
}
