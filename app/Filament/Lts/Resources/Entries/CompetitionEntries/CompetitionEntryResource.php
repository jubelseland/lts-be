<?php

namespace App\Filament\Lts\Resources\Entries\CompetitionEntries;

use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\EditCompetitionEntry;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Schemas\CompetitionEntryForm;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Tables\CompetitionEntriesTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionEntry;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CompetitionEntryResource extends LtsResource
{
    protected static ?string $slug = 'entries';

    protected static ?string $model = CompetitionEntry::class;

    protected static ?string $viewPermission = 'entries.view';

    protected static ?string $managePermission = 'entries.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Keuangan Kompetisi';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Pendaftaran & Tagihan';

    protected static ?string $modelLabel = 'pendaftaran';

    protected static ?string $pluralModelLabel = 'Pendaftaran & Tagihan';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function form(Schema $schema): Schema
    {
        return CompetitionEntryForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionEntriesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionEntries::route('/'),
            'edit' => EditCompetitionEntry::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'category.competition', 'category.ageGroup', 'tenant', 'tournamentTeam.squad.ageClass', 'reviewer', 'invoice.payments',
        ]);
    }
}
