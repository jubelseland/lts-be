<?php

namespace App\Filament\App\Resources\HomeBanners;

use App\Filament\App\Resources\TenantResource;
use App\Models\HomeBanner;
use App\Support\ImageStorage;
use App\Support\RichEditorStorage;
use BackedEnum;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class HomeBannerResource extends TenantResource
{
    protected static ?string $model = HomeBanner::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Manajemen Konten';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Banner Beranda';

    protected static ?string $modelLabel = 'Banner Beranda';

    protected static ?string $pluralModelLabel = 'Banner Beranda';

    protected static string $viewPermission = 'home_banner.view';

    protected static ?string $createPermission = 'home_banner.create';

    protected static ?string $updatePermission = 'home_banner.update';

    protected static ?string $deletePermission = 'home_banner.delete';

    protected static array $formFields = [
        'image_path' => [
            'type' => 'image',
            'label' => 'Banner',
            'directory' => 'home-banners',
            'required' => true,
        ],
        'description' => 'textarea',
        'sort_order' => 'number',
        'is_active' => 'boolean',
    ];

    protected static array $tableFields = ['image_path' => 'text', 'sort_order' => 'text', 'is_active' => 'badge'];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            static::makeFormComponent('image_path', [
                'type' => 'image',
                'label' => 'Gambar banner',
                'directory' => 'home-banners',
                'required' => true,
            ]),
            RichEditorStorage::configure(
                RichEditor::make('description')->label('Deskripsi')->nullable()->columnSpanFull(),
                'rich-editor/home-banners',
            ),
            TextInput::make('sort_order')
                ->label('Urutan tampil')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->default(0)
                ->helperText('Angka lebih kecil tampil lebih dahulu.'),
            Toggle::make('is_active')
                ->label('Status aktif')
                ->default(true),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            ImageColumn::make('image_path')
                ->label('Gambar banner')
                ->state(fn (HomeBanner $record): ?string => ImageStorage::publicUrl($record->image_path)),
            TextColumn::make('description')
                ->label('Deskripsi')
                ->html()
                ->limit(80)
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('sort_order')
                ->label('Urutan tampil')
                ->numeric()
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
            'index' => Pages\ManageHomeBanners::route('/'),
        ];
    }
}
