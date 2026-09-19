<?php

namespace App\Filament\App\Resources\AchievementTypes;

use App\Filament\App\Resources\TenantResource;
use App\Models\AchievementType;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class AchievementTypeResource extends TenantResource
{
    protected static ?string $model = AchievementType::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Rapor & Prestasi';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Jenis Prestasi';

    protected static ?string $modelLabel = 'Jenis Prestasi';

    protected static ?string $pluralModelLabel = 'Jenis Prestasi';

    protected static string $viewPermission = 'achievement_type.view';

    protected static ?string $createPermission = 'achievement_type.manage';

    protected static ?string $updatePermission = 'achievement_type.manage';

    protected static ?string $deletePermission = 'achievement_type.manage';

    protected static array $formFields = ['name' => 'text', 'is_active' => 'boolean'];

    protected static array $tableFields = ['name' => 'text', 'is_active' => 'badge'];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            TextInput::make('name')
                ->label('Nama jenis prestasi')
                ->required()
                ->maxLength(150),
            Toggle::make('is_active')
                ->label('Status aktif')
                ->default(true),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name')
                ->label('Nama jenis prestasi')
                ->searchable()
                ->sortable(),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge(),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAchievementTypes::route('/'),
        ];
    }
}
