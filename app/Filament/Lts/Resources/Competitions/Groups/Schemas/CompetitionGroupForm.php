<?php

namespace App\Filament\Lts\Resources\Competitions\Groups\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CompetitionGroupForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')->label('Nama grup')->required()->maxLength(120),
            ]);
    }
}
