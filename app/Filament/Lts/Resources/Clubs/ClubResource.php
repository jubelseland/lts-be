<?php

namespace App\Filament\Lts\Resources\Clubs;

use App\Filament\Lts\Resources\Clubs\Pages\CreateClub;
use App\Filament\Lts\Resources\Clubs\Pages\EditClub;
use App\Filament\Lts\Resources\Clubs\Pages\ListClubs;
use App\Filament\Lts\Resources\Clubs\RelationManagers\OfficialsRelationManager;
use App\Filament\Lts\Resources\Clubs\Schemas\ClubForm;
use App\Filament\Lts\Resources\Clubs\Tables\ClubsTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\Club;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ClubResource extends LtsResource
{
    protected static ?string $slug = 'clubs';

    protected static ?string $model = Club::class;

    protected static ?string $viewPermission = 'clubs.view';

    protected static ?string $managePermission = 'clubs.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Klub & Pemain';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Klub';

    protected static ?string $modelLabel = 'klub';

    protected static ?string $pluralModelLabel = 'klub';

    public static function form(Schema $schema): Schema
    {
        return ClubForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClubsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            OfficialsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClubs::route('/'),
            'create' => CreateClub::route('/create'),
            'edit' => EditClub::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('zone.region');
    }
}
