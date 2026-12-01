<?php

namespace App\Filament\Lts\Resources\Matches\CompetitionMatches;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\CreateCompetitionMatch;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\EditCompetitionMatch;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ListCompetitionMatches;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Pages\ViewCompetitionMatchOperations;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers\MatchEventsRelationManager;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\RelationManagers\MatchLineupsRelationManager;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Schemas\CompetitionMatchForm;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Schemas\CompetitionMatchOperationsInfolist;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\Tables\CompetitionMatchesTable;
use App\Models\CompetitionMatch;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CompetitionMatchResource extends LtsResource
{
    protected static ?string $slug = 'matches';

    protected static ?string $model = CompetitionMatch::class;

    protected static ?string $viewPermission = 'matches.view';

    protected static ?string $managePermission = 'matches.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Pertandingan';

    protected static ?string $modelLabel = 'pertandingan';

    protected static ?string $pluralModelLabel = 'pertandingan';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedTrophy;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return CompetitionMatchForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionMatchesTable::configure($table);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CompetitionMatchOperationsInfolist::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            MatchLineupsRelationManager::class,
            MatchEventsRelationManager::class,
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof CompetitionMatch && $record->status->value === 'draft' && parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionMatches::route('/'),
            'create' => CreateCompetitionMatch::route('/create'),
            'edit' => EditCompetitionMatch::route('/{record}/edit'),
            'operations' => ViewCompetitionMatchOperations::route('/{record}/operations'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'category.competition', 'group', 'round', 'homeEntry.tenant', 'homeEntry.tournamentTeam', 'awayEntry.tenant', 'awayEntry.tournamentTeam', 'homeSourceMatch.round',
            'awaySourceMatch.round', 'venue', 'result.confirmedBy',
        ])->orderByDesc('kickoff_at')->orderBy('competition_category_id')->orderBy('match_number');
    }
}
