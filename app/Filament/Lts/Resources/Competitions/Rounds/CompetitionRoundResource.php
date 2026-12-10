<?php

namespace App\Filament\Lts\Resources\Competitions\Rounds;

use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Competitions\Rounds\Pages\EditCompetitionRound;
use App\Filament\Lts\Resources\Competitions\Rounds\Pages\ListCompetitionRounds;
use App\Filament\Lts\Resources\Competitions\Rounds\Pages\ViewCompetitionRound;
use App\Filament\Lts\Resources\Competitions\Rounds\Schemas\CompetitionRoundForm;
use App\Filament\Lts\Resources\Competitions\Rounds\Schemas\CompetitionRoundInfolist;
use App\Filament\Lts\Resources\Competitions\Rounds\Tables\CompetitionRoundsTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionRound;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CompetitionRoundResource extends LtsResource
{
    protected static ?string $slug = 'rounds';

    protected static ?string $model = CompetitionRound::class;

    protected static ?string $viewPermission = 'competitions.view';

    protected static ?string $managePermission = 'competitions.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Babak';

    protected static ?string $modelLabel = 'babak';

    protected static ?string $pluralModelLabel = 'babak';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return CompetitionRoundForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CompetitionRoundInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionRoundsTable::configure($table);
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record)
            && $record instanceof CompetitionRound
            && in_array($record->category()->with('competition')->firstOrFail()->competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category.competition']);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionRounds::route('/'),
            'view' => ViewCompetitionRound::route('/{record}'),
            'edit' => EditCompetitionRound::route('/{record}/edit'),
        ];
    }
}
