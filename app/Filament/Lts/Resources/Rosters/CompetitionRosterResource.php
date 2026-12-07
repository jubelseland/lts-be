<?php

namespace App\Filament\Lts\Resources\Rosters;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Rosters\Pages\ListCompetitionRosters;
use App\Filament\Lts\Resources\Rosters\Schemas\CompetitionRosterForm;
use App\Filament\Lts\Resources\Rosters\Tables\CompetitionRostersTable;
use App\Models\CompetitionRoster;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CompetitionRosterResource extends LtsResource
{
    protected static ?string $slug = 'rosters';

    protected static ?string $model = CompetitionRoster::class;

    protected static ?string $viewPermission = 'rosters.view';

    protected static ?string $managePermission = 'rosters.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Master Data Kompetisi';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Roster Kompetisi';

    protected static ?string $modelLabel = 'roster kompetisi';

    protected static ?string $pluralModelLabel = 'roster kompetisi';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    public static function form(Schema $schema): Schema
    {
        return CompetitionRosterForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionRostersTable::configure($table);
    }

    public static function canViewAny(): bool
    {
        return static::allows('rosters.view', 'rosters.manage', 'rosters.verify');
    }

    public static function canView(Model $record): bool
    {
        return static::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionRosters::route('/'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'entry.category.competition', 'entry.category.ageGroup', 'entry.tenant', 'entry.tournamentTeam.squad.ageClass', 'student', 'reviewer', 'withdrawer',
        ]);
    }
}
