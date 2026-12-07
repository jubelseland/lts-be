<?php

namespace App\Filament\Lts\Resources\CompetitionAgeGroups;

use App\Filament\Lts\Resources\CompetitionAgeGroups\Pages\CreateCompetitionAgeGroup;
use App\Filament\Lts\Resources\CompetitionAgeGroups\Pages\EditCompetitionAgeGroup;
use App\Filament\Lts\Resources\CompetitionAgeGroups\Pages\ListCompetitionAgeGroups;
use App\Filament\Lts\Resources\CompetitionAgeGroups\Schemas\CompetitionAgeGroupForm;
use App\Filament\Lts\Resources\CompetitionAgeGroups\Tables\CompetitionAgeGroupsTable;
use App\Filament\Lts\Resources\LtsResource;
use App\Models\CompetitionAgeGroup;
use BackedEnum;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class CompetitionAgeGroupResource extends LtsResource
{
    protected static ?string $slug = 'age-groups';

    protected static ?string $model = CompetitionAgeGroup::class;

    protected static ?string $viewPermission = 'age-groups.view';

    protected static ?string $managePermission = 'age-groups.manage';

    protected static string | UnitEnum | null $navigationGroup = 'Master Data Kompetisi';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Kelompok Usia';

    protected static ?string $modelLabel = 'kelompok usia';

    protected static ?string $pluralModelLabel = 'kelompok usia';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    public static function form(Schema $schema): Schema
    {
        return CompetitionAgeGroupForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CompetitionAgeGroupsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompetitionAgeGroups::route('/'),
            'create' => CreateCompetitionAgeGroup::route('/create'),
            'edit' => EditCompetitionAgeGroup::route('/{record}/edit'),
        ];
    }
}
