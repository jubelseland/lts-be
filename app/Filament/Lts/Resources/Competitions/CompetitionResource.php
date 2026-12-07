<?php

namespace App\Filament\Lts\Resources\Competitions;

use App\Filament\Lts\Resources\Competitions\Pages\CreateCompetition;
use App\Filament\Lts\Resources\Competitions\Pages\EditCompetition;
use App\Filament\Lts\Resources\Competitions\Pages\ListCompetitions;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CategoriesRelationManager;
use App\Filament\Lts\Resources\Competitions\RelationManagers\CompetitionEntriesRelationManager;
use App\Filament\Lts\Resources\Competitions\Schemas\CompetitionForm;
use App\Filament\Lts\Resources\Competitions\Tables\CompetitionsTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\Competition;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CompetitionResource extends LtsResource
{
    protected static ?string $slug = 'competitions';

    protected static ?string $model = Competition::class;

    protected static ?string $viewPermission = 'competitions.view';

    protected static ?string $managePermission = 'competitions.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Master Data Kompetisi';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Kompetisi';

    protected static ?string $modelLabel = 'kompetisi';

    protected static ?string $pluralModelLabel = 'kompetisi';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return CompetitionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            CategoriesRelationManager::class,
            CompetitionEntriesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitions::route('/'),
            'create' => CreateCompetition::route('/create'),
            'edit' => EditCompetition::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['region', 'zone']);
    }
}
