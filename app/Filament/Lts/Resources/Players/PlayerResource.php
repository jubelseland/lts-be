<?php

namespace App\Filament\Lts\Resources\Players;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Players\Pages\CreatePlayer;
use App\Filament\Lts\Resources\Players\Pages\EditPlayer;
use App\Filament\Lts\Resources\Players\Pages\ListPlayers;
use App\Filament\Lts\Resources\Players\RelationManagers\DocumentsRelationManager;
use App\Filament\Lts\Resources\Players\RelationManagers\MembershipsRelationManager;
use App\Filament\Lts\Resources\Players\Schemas\PlayerForm;
use App\Filament\Lts\Resources\Players\Tables\PlayersTable;
use App\Models\Player;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class PlayerResource extends LtsResource
{
    protected static ?string $slug = 'players';

    protected static ?string $model = Player::class;

    protected static ?string $viewPermission = 'players.view';

    protected static ?string $managePermission = 'players.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string | UnitEnum | null $navigationGroup = 'Klub & Pemain';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Pemain';

    protected static ?string $modelLabel = 'pemain';

    protected static ?string $pluralModelLabel = 'pemain';

    public static function form(Schema $schema): Schema
    {
        return PlayerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PlayersTable::configure($table);
    }

    public static function getRelations(): array
    {
        $relations = [
            MembershipsRelationManager::class,
        ];

        if (auth('lts')->user()?->hasAnyPermission('players.verify', 'rosters.verify')) {
            $relations[] = DocumentsRelationManager::class;
        }

        return $relations;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlayers::route('/'),
            'create' => CreatePlayer::route('/create'),
            'edit' => EditPlayer::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('currentMembership.club');
    }
}
