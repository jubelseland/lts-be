<?php

namespace App\Filament\Lts\Resources\Competitions\Groups;

use App\Enums\CompetitionStatus;
use App\Filament\Lts\Resources\Competitions\Groups\Pages\EditCompetitionGroup;
use App\Filament\Lts\Resources\Competitions\Groups\Pages\ListCompetitionGroups;
use App\Filament\Lts\Resources\Competitions\Groups\Pages\ViewCompetitionGroup;
use App\Filament\Lts\Resources\Competitions\Groups\RelationManagers\GroupEntriesRelationManager;
use App\Filament\Lts\Resources\Competitions\Groups\Schemas\CompetitionGroupForm;
use App\Filament\Lts\Resources\Competitions\Groups\Schemas\CompetitionGroupInfolist;
use App\Filament\Lts\Resources\Competitions\Groups\Tables\CompetitionGroupsTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionGroup;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CompetitionGroupResource extends LtsResource
{
    protected static ?string $slug = 'groups';

    protected static ?string $model = CompetitionGroup::class;

    protected static ?string $viewPermission = 'competitions.view';

    protected static ?string $managePermission = 'competitions.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Kompetisi';

    protected static ?int $navigationSort = 5;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Grup';

    protected static ?string $modelLabel = 'grup';

    protected static ?string $pluralModelLabel = 'grup';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return CompetitionGroupForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CompetitionGroupInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionGroupsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            GroupEntriesRelationManager::class,
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return parent::canEdit($record)
            && $record instanceof CompetitionGroup
            && in_array($record->category()->with('competition')->firstOrFail()->competition->status, [CompetitionStatus::Draft, CompetitionStatus::Registration], true);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record) && $record instanceof CompetitionGroup && ! $record->groupEntries()->exists();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category.competition'])->withCount('groupEntries');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionGroups::route('/'),
            'view' => ViewCompetitionGroup::route('/{record}'),
            'edit' => EditCompetitionGroup::route('/{record}/edit'),
        ];
    }
}
