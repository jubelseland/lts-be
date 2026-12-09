<?php

namespace App\Filament\Lts\Resources\Regions;

use App\Filament\Lts\Resources\LtsResource;
use App\Filament\Lts\Resources\Regions\Pages\CreateLtsRegion;
use App\Filament\Lts\Resources\Regions\Pages\EditLtsRegion;
use App\Filament\Lts\Resources\Regions\Pages\ListLtsRegions;
use App\Models\LtsRegion;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class LtsRegionResource extends LtsResource
{
    protected static ?string $slug = 'regions';

    protected static ?string $model = LtsRegion::class;

    protected static ?string $viewPermission = 'regions.view';

    protected static ?string $managePermission = 'regions.manage';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedMap;

    protected static string | UnitEnum | null $navigationGroup = 'Wilayah LTS';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Wilayah LTS';

    protected static ?string $modelLabel = 'Wilayah LTS';

    protected static ?string $pluralModelLabel = 'Wilayah LTS';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Informasi Wilayah LTS')
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')->label('Nama wilayah')->required()->maxLength(150)->unique(ignoreRecord: true),
                    Textarea::make('description')->label('Deskripsi')->rows(3)->maxLength(2000),
                    Toggle::make('is_active')->label('Wilayah aktif')->default(true),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama wilayah')->searchable()->sortable()->wrap(),
                TextColumn::make('zones_count')->label('Jumlah zona')->sortable(),
                TextColumn::make('is_active')->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Diperbarui')->dateTime()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([EditAction::make()->visible(fn (LtsRegion $record): bool => static::canEdit($record))])
            ->emptyStateHeading('Belum ada Wilayah LTS')
            ->emptyStateDescription('Buat Wilayah LTS untuk mengelompokkan Zona LTS.')
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLtsRegions::route('/'),
            'create' => CreateLtsRegion::route('/create'),
            'edit' => EditLtsRegion::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('zones');
    }
}
