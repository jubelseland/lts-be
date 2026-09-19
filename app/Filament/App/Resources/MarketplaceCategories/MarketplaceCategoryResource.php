<?php

namespace App\Filament\App\Resources\MarketplaceCategories;

use App\Enums\MarketplaceCategoryType;
use App\Filament\App\Resources\TenantResource;
use App\Models\MarketplaceCategory;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use UnitEnum;

/** @extends TenantResource<MarketplaceCategory> */
class MarketplaceCategoryResource extends TenantResource
{
    protected static ?string $model = MarketplaceCategory::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Toko Merchandise';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Kategori Produk';

    protected static ?string $modelLabel = 'Kategori Produk';

    protected static ?string $pluralModelLabel = 'Kategori Produk';

    protected static string $viewPermission = 'marketplace.category.view';

    protected static ?string $createPermission = 'marketplace.category.manage';

    protected static ?string $updatePermission = 'marketplace.category.manage';

    protected static ?string $deletePermission = 'marketplace.category.manage';

    protected static array $formFields = ['code' => 'select', 'is_active' => 'boolean'];

    protected static array $tableFields = ['name_id' => 'text', 'icon' => 'text', 'sort_order' => 'text', 'is_active' => 'badge'];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Hidden::make('name'),
            Hidden::make('icon'),
            Section::make('Informasi Kategori')
                ->description('Pilih kategori produk. Nama dan icon Font Awesome akan tersimpan otomatis.')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])
                        ->schema([
                            ToggleButtons::make('code')
                                ->label('Kategori Produk')
                                ->options(fn (): array => MarketplaceCategoryType::options())
                                ->icons(self::categoryIcons())
                                ->extraAttributes(['class' => 'ssb-marketplace-category-picker'])
                                ->disableOptionWhen(fn (string $value, ?MarketplaceCategory $record = null): bool => self::categoryIsUsed($value, $record))
                                ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                                ->live()
                                ->afterStateUpdated(function (Set $set, ?string $state): void {
                                    $type = MarketplaceCategoryType::tryFrom((string) $state);

                                    $set('name', $type?->name());
                                    $set('icon', $type?->icon());
                                })
                                ->required()
                                ->columnSpanFull(),
                            Toggle::make('is_active')
                                ->label('Status aktif')
                                ->default(true)
                                ->columnSpan(1),
                        ])
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
        ];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)->columns([
            TextColumn::make('name_id')
                ->label('Nama kategori')
                ->state(fn (MarketplaceCategory $record): ?string => $record->name_id),
            TextColumn::make('icon')
                ->label('Icon')
                ->state(fn (MarketplaceCategory $record): string => self::iconFor($record))
                ->formatStateUsing(fn (string $state): HtmlString => new HtmlString(
                    '<span class="ssb-marketplace-category-icon">'
                        . '<span class="fi-icon fi-size-md">'
                        . '<i class="' . e($state) . '" aria-hidden="true"></i>'
                        . '</span>'
                        . '<code>' . e($state) . '</code>'
                        . '</span>',
                ))
                ->html()
                ->copyable(),
            TextColumn::make('sort_order')
                ->label('Urutan tampil')
                ->numeric()
                ->sortable(),
            TextColumn::make('is_active')
                ->label('Status')
                ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                ->badge(),
            TextColumn::make('deletion_status')
                ->label('Keterangan')
                ->state(fn (MarketplaceCategory $record): ?string => $record->hasProducts() ? 'Digunakan produk' : null)
                ->badge()
                ->color('warning')
                ->tooltip(fn (MarketplaceCategory $record): ?string => $record->hasProducts()
                    ? $record->deletionRestrictionMessage()
                    : null),
        ])->recordActions([
            EditAction::make()
                ->modalWidth('3xl')
                ->visible(fn (MarketplaceCategory $record): bool => static::canEdit($record)),
            DeleteAction::make()
                ->icon(Heroicon::OutlinedTrash)
                ->iconButton()
                ->tooltip(fn (MarketplaceCategory $record): string => $record->hasProducts()
                    ? $record->deletionRestrictionMessage()
                    : 'Hapus kategori')
                ->disabled(fn (MarketplaceCategory $record): bool => $record->hasProducts())
                ->visible(fn (MarketplaceCategory $record): bool => static::canDelete($record))
                ->before(function (MarketplaceCategory $record, DeleteAction $action): void {
                    if (! $record->hasProducts()) {
                        return;
                    }

                    Notification::make()
                        ->warning()
                        ->title('Kategori tidak dapat dihapus')
                        ->body($record->deletionRestrictionMessage())
                        ->send();

                    $action->halt();
                }),
        ]);
    }

    private static function iconFor(MarketplaceCategory $record): string
    {
        return MarketplaceCategoryType::tryFrom((string) $record->code)?->icon()
            ?? (string) $record->icon;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMarketplaceCategories::route('/'),
        ];
    }

    private static function categoryIsUsed(string $code, ?MarketplaceCategory $record = null): bool
    {
        $user = auth()->user();

        $tenantId = $user instanceof User ? $user->getAttribute('tenant_id') : null;

        if (! is_string($tenantId) || $tenantId === '') {
            return false;
        }

        $query = MarketplaceCategory::query()
            ->where('tenant_id', $tenantId)
            ->where('code', $code);

        if ($record instanceof MarketplaceCategory) {
            $query->where('id', '!=', $record->getKey());
        }

        return $query->exists();
    }

    /** @return array<string, HtmlString> */
    private static function categoryIcons(): array
    {
        $icons = [];

        foreach (MarketplaceCategoryType::cases() as $category) {
            $icons[$category->value] = new HtmlString(
                '<i class="' . e($category->icon()) . '" aria-hidden="true"></i>',
            );
        }

        return $icons;
    }
}
