<?php

namespace App\Filament\Lts\Resources\Competitions\Groups\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;

class CompetitionGroupInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('category.competition.name')->label('Kompetisi'),
                TextEntry::make('category.name')->label('Kelompok usia'),
                TextEntry::make('name')->label('Nama grup'),
                TextEntry::make('group_entries_count')->label('Jumlah peserta')->state(fn ($record): int => $record->groupEntries()->count()),
            ]);
    }
}
