<?php

namespace App\Filament\Lts\Resources\Competitions\Rounds\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class CompetitionRoundInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('category.competition.name')->label('Kompetisi'),
                TextEntry::make('category.name')->label('Kelompok usia'),
                TextEntry::make('name')->label('Babak'),
                TextEntry::make('kind')->label('Jenis')->badge(),
                TextEntry::make('sort_order')->label('Urutan'),
            ]);
    }
}
