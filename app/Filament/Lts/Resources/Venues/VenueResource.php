<?php

namespace App\Filament\Lts\Resources\Venues;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Venues\Pages\CreateVenue;
use App\Filament\Lts\Resources\Venues\Pages\EditVenue;
use App\Filament\Lts\Resources\Venues\Pages\ListVenues;
use App\Filament\Lts\Resources\Venues\Schemas\VenueForm;
use App\Filament\Lts\Resources\Venues\Tables\VenuesTable;
use App\Models\Venue;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class VenueResource extends LtsResource
{
    protected static ?string $slug = 'venues';

    protected static ?string $model = Venue::class;

    protected static ?string $viewPermission = 'venues.view';

    protected static ?string $managePermission = 'venues.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Wilayah LTS';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Venue';

    protected static ?string $modelLabel = 'venue';

    protected static ?string $pluralModelLabel = 'venue';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return VenueForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VenuesTable::configure($table);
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
            'index' => ListVenues::route('/'),
            'create' => CreateVenue::route('/create'),
            'edit' => EditVenue::route('/{record}/edit'),
        ];
    }
}
