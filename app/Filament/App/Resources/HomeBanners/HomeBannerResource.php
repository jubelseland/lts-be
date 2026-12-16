<?php

namespace App\Filament\App\Resources\HomeBanners;

use App\Filament\App\Resources\TenantResource;
use App\Models\HomeBanner;
use App\Support\RichEditorStorage;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use UnitEnum;

class HomeBannerResource extends TenantResource
{
    private const MAX_SORT_ORDER = 9999;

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
        'description_id' => 'textarea',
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
            Section::make('Materi banner')
                ->description('Gunakan gambar yang jelas dan tambahkan deskripsi jika banner membutuhkan keterangan.')
                ->schema([
                    static::makeFormComponent('image_path', [
                        'type' => 'image',
                        'label' => 'Gambar banner',
                        'directory' => 'home-banners',
                        'required' => true,
                    ])->columnSpanFull(),
                    RichEditorStorage::configure(
                        RichEditor::make('description_id')
                            ->label('Deskripsi')
                            ->placeholder('Tulis deskripsi singkat untuk banner...')
                            ->nullable()
                            ->columnSpanFull(),
                        'rich-editor/home-banners',
                    ),
                ])
                ->columnSpanFull(),
            Section::make('Pengaturan tampilan')
                ->schema([
                    Grid::make(2)
                        ->schema([
                            TextInput::make('sort_order')
                                ->label('Urutan tampil')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->maxValue(self::MAX_SORT_ORDER)
                                ->default(0)
                                ->helperText('Angka lebih kecil tampil lebih dahulu. Kosongkan untuk memakai 0.')
                                ->validationMessages([
                                    'integer' => 'Urutan tampil harus berupa angka bulat.',
                                    'min' => 'Urutan tampil tidak boleh kurang dari 0.',
                                    'max' => 'Urutan tampil maksimal ' . self::MAX_SORT_ORDER . '.',
                                ])
                                ->dehydrateStateUsing(fn (mixed $state): int => (int) $state),
                            Toggle::make('is_active')
                                ->label('Status aktif')
                                ->helperText('Nonaktifkan jika banner belum ingin ditampilkan di beranda.')
                                ->default(true)
                                ->inline(false),
                        ])
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            ImageColumn::make('image_path')
                ->label('Gambar banner')
                ->disk('s3')
                ->visibility('public'),
            TextColumn::make('description_id')
                ->label('Deskripsi')
                ->state(fn (HomeBanner $record): ?string => $record->description_id)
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
                ->badge()
                ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
        ])
            ->filters([
                SelectFilter::make('is_active')
                    ->label('Status')
                    ->options([
                        '1' => 'Aktif',
                        '0' => 'Nonaktif',
                    ]),
            ])
            ->defaultSort('sort_order')
            ->recordActions([
                EditAction::make()
                    ->visible(fn (HomeBanner $record): bool => static::canEdit($record))
                    ->mutateRecordDataUsing(fn (array $data, HomeBanner $record): array => [...$data, 'description_id' => $record->description_id]),
                DeleteAction::make()->visible(fn (HomeBanner $record): bool => static::canDelete($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activateBanners')
                        ->label('Aktifkan banner')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(fn (Collection $records): int => static::setBulkActiveState($records, true))
                        ->visible(fn (): bool => static::allows('home_banner.update')),
                    BulkAction::make('deactivateBanners')
                        ->label('Nonaktifkan banner')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->action(fn (Collection $records): int => static::setBulkActiveState($records, false))
                        ->visible(fn (): bool => static::allows('home_banner.update')),
                    DeleteBulkAction::make()
                        ->label('Hapus banner terpilih')
                        ->visible(fn (): bool => static::canDeleteAny()),
                ]),
            ]);
    }

    /** @param Collection<int, HomeBanner> $records */
    private static function setBulkActiveState(Collection $records, bool $isActive): int
    {
        $ids = $records->pluck('id')->filter()->values()->all();
        $updated = HomeBanner::query()
            ->where('tenant_id', auth()->user()?->tenant_id)
            ->whereKey($ids)
            ->update(['is_active' => $isActive]);

        return $updated;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageHomeBanners::route('/'),
        ];
    }
}
