<?php

namespace App\Filament\App\Resources\MarketplaceProducts;

use App\Filament\App\Resources\TenantResource;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\User;
use App\Services\MarketplaceProductService;
use App\Support\ImageStorage;
use App\Support\RichEditorStorage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use UnitEnum;

/** @extends TenantResource<MarketplaceProduct> */
class MarketplaceProductResource extends TenantResource
{
    protected static ?string $model = MarketplaceProduct::class;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string | UnitEnum | null $navigationGroup = 'Toko Merchandise';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Data Produk';

    protected static ?string $modelLabel = 'Data Produk';

    protected static ?string $pluralModelLabel = 'Produk';

    protected static string $viewPermission = 'marketplace.product.view';

    protected static ?string $createPermission = 'marketplace.product.manage';

    protected static ?string $updatePermission = 'marketplace.product.manage';

    protected static ?string $deletePermission = 'marketplace.product.manage';

    protected static array $formFields = [];

    protected static array $tableFields = [];

    protected static array $filters = [];

    public static function form(Schema $schema): Schema
    {
        return $schema->components(static::formComponents());
    }

    /** @return array<int, Component> */
    public static function formComponents(): array
    {
        return [
            Section::make('Informasi produk')
                ->description('Mulai dari identitas produk, kategori, dan informasi yang tampil di katalog.')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])
                        ->schema([
                            Select::make('marketplace_category_id')
                                ->label('Kategori')
                                ->options(fn (?MarketplaceProduct $record): array => self::categoryOptions(
                                    activeOnly: true,
                                    includeCategoryId: $record?->marketplace_category_id,
                                ))
                                ->searchable()
                                ->preload()
                                ->required()
                                ->columnSpan(1),
                            TextInput::make('sort_order')
                                ->label('Urutan katalog')
                                ->numeric()
                                ->integer()
                                ->minValue(0)
                                ->default(0)
                                ->required()
                                ->helperText('Angka lebih kecil tampil lebih dahulu.')
                                ->validationMessages([
                                    'required' => 'Urutan katalog wajib diisi.',
                                    'integer' => 'Urutan katalog harus berupa angka bulat.',
                                    'min' => 'Urutan katalog minimal 0.',
                                ])
                                ->columnSpan(1),
                            TextInput::make('name_id')
                                ->label('Nama produk')
                                ->placeholder('Contoh: Jersey Latihan Akademi')
                                ->trim()
                                ->required()
                                ->maxLength(200)
                                ->live(onBlur: true)
                                ->afterStateUpdated(function (Set $set, Get $get, ?string $state): void {
                                    if (blank($get('sku')) && filled($state)) {
                                        $set('sku', MarketplaceProduct::generateUniqueSku(
                                            $state,
                                            auth()->user()?->tenant_id,
                                        ));
                                    }
                                })
                                ->validationMessages([
                                    'required' => 'Nama produk wajib diisi.',
                                    'max' => 'Nama produk maksimal 200 karakter.',
                                ])
                                ->columnSpan(1),
                            TextInput::make('sku')
                                ->label('SKU produk utama')
                                ->placeholder('Otomatis dibuat setelah nama produk diisi, atau isi manual')
                                ->trim()
                                ->nullable()
                                ->required(fn (string $operation): bool => $operation === 'edit')
                                ->maxLength(100)
                                ->scopedUnique(
                                    MarketplaceProduct::class,
                                    'sku',
                                    ignoreRecord: true,
                                    modifyQueryUsing: fn (Builder $query): Builder => $query->where('tenant_id', auth()->user()?->tenant_id),
                                )
                                ->helperText('Dibuat otomatis setelah nama produk diisi. Anda juga dapat mengubahnya secara manual dengan format bebas.')
                                ->validationMessages([
                                    'required' => 'SKU produk utama wajib diisi.',
                                    'max' => 'SKU maksimal 100 karakter.',
                                    'unique' => 'SKU produk sudah digunakan.',
                                ])
                                ->columnSpan(1),
                            RichEditorStorage::configure(
                                RichEditor::make('description_id')
                                    ->label('Deskripsi detail produk')
                                    ->placeholder('Jelaskan bahan, ukuran, cara perawatan, dan informasi penting lainnya. Anda juga bisa menambahkan gambar ukuran atau detail produk.')
                                    ->nullable()
                                    ->columnSpanFull(),
                                'rich-editor/marketplace-products',
                            )
                                ->columnSpanFull(),
                        ])
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
            Section::make('Foto produk')
                ->description('Tambahkan foto dari berbagai sisi sesuai kebutuhan. Jumlah foto tidak dibatasi; foto pertama menjadi foto utama katalog.')
                ->schema([
                    static::galleryUpload(
                        'image_paths',
                        'Galeri foto produk',
                        'marketplace-products',
                        'Opsional. Urutkan foto dengan drag and drop; foto pertama dipakai sebagai thumbnail.',
                    )
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
            Section::make('Harga dan status')
                ->description('Atur harga dasar dan status tampil produk. Harga ukuran atau varian dapat menggantikannya.')
                ->schema([
                    Grid::make(['default' => 1, 'md' => 2])
                        ->schema([
                            self::moneyInput('price', 'Harga dasar')
                                ->required()
                                ->validationMessages([
                                    'required' => 'Harga dasar wajib diisi.',
                                    'numeric' => 'Harga dasar harus berupa angka.',
                                    'min' => 'Harga dasar minimal Rp0.',
                                ])
                                ->helperText('Dipakai jika harga ukuran atau varian tidak diisi.')
                                ->columnSpan(1),
                            Toggle::make('is_active')
                                ->label('Status aktif')
                                ->default(true)
                                ->columnSpan(1),
                        ])
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
            Section::make('Ukuran dan stok produk utama')
                ->description('Pilih ukuran yang tersedia. Gunakan All Size jika produk tidak membedakan ukuran.')
                ->schema(static::productSizeFormComponents())
                ->columnSpanFull(),
            Section::make('Varian produk')
                ->description('Tambahkan varian hanya bila produk punya pilihan berbeda, misalnya Home/Away atau warna tertentu. Foto, ukuran, dan stok tiap varian dapat diatur sendiri.')
                ->schema([
                    Repeater::make('variants')
                        ->label('Varian produk')
                        ->relationship()
                        ->defaultItems(0)
                        ->schema(fn (Get $get): array => self::variantFormComponents(
                            $get->string('../name_id', true),
                            auth()->user()?->tenant_id,
                        ))
                        ->mutateRelationshipDataBeforeFillUsing(function (array $data): array {
                            if (blank($data['image_paths'] ?? null) && filled($data['image_path'] ?? null)) {
                                $data['image_paths'] = [$data['image_path']];
                            }

                            return $data;
                        })
                        ->mutateRelationshipDataBeforeCreateUsing(function (array $data): array {
                            $user = auth()->user();
                            $tenantId = $user instanceof User ? $user->getAttribute('tenant_id') : null;

                            abort_unless(is_string($tenantId) && $tenantId !== '', 403);

                            return [...$data, 'tenant_id' => $tenantId];
                        })
                        ->columns(2)
                        ->columnSpanFull()
                        ->collapsible()
                        ->itemLabel(fn (array $state): string => self::variantItemLabel($state))
                        ->addActionLabel('Tambah varian')
                        ->visible(fn (string $operation): bool => $operation !== 'view'),
                ])
                ->columnSpanFull(),
        ];
    }

    /** @return array<string, string> */
    private static function categoryOptions(bool $activeOnly = true, ?string $includeCategoryId = null): array
    {
        $user = auth()->user();
        $tenantId = $user instanceof User ? $user->getAttribute('tenant_id') : null;

        return MarketplaceCategory::query()
            ->where('tenant_id', $tenantId)
            ->when($activeOnly, fn (Builder $query): Builder => $query->where(function (Builder $categoryQuery) use ($includeCategoryId): void {
                $categoryQuery->where('is_active', true);

                if (filled($includeCategoryId)) {
                    $categoryQuery->orWhereKey($includeCategoryId);
                }
            }))
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (MarketplaceCategory $category): array => [(string) $category->getKey() => $category->name_id ?? ''])
            ->all();
    }

    public static function dateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->label('Rentang tanggal dibuat')
            ->schema([
                DatePicker::make('date_from')->label('Dari tanggal')->native(false),
                DatePicker::make('date_until')->label('Sampai tanggal')->native(false)->afterOrEqual('date_from'),
            ])
            ->columns(2)
            ->query(fn (Builder $query, array $data): Builder => static::applyDateRangeFilter($query, $data))
            ->indicateUsing(fn (array $data): array => static::dateRangeIndicators($data));
    }

    /**
     * @param  Builder<MarketplaceProduct>  $query
     * @param  array<string, mixed>|string|null  $dateFrom
     * @return Builder<MarketplaceProduct>
     */
    public static function applyDateRangeFilter(Builder $query, array | string | null $dateFrom, ?string $dateUntil = null): Builder
    {
        if (is_array($dateFrom)) {
            $data = $dateFrom;
            $dateFrom = $data['date_from'] ?? $data['from'] ?? null;
            $dateUntil = $data['date_until'] ?? $data['until'] ?? null;
        }

        $bounds = static::tenantUtcDateBounds($dateFrom, $dateUntil);

        return $query
            ->when($bounds['from'] !== null, fn (Builder $productQuery): Builder => $productQuery->where('marketplace_products.created_at', '>=', $bounds['from']))
            ->when($bounds['until'] !== null, fn (Builder $productQuery): Builder => $productQuery->where('marketplace_products.created_at', '<=', $bounds['until']));
    }

    /**
     * @param  Builder<MarketplaceProduct>  $query
     * @return Builder<MarketplaceProduct>
     */
    public static function applyCategoryFilter(Builder $query, ?string $categoryId): Builder
    {
        return $query->when(filled($categoryId), fn (Builder $productQuery): Builder => $productQuery->where('marketplace_products.marketplace_category_id', $categoryId));
    }

    /**
     * @param  Builder<MarketplaceProduct>  $query
     * @return Builder<MarketplaceProduct>
     */
    public static function applyStatusFilter(Builder $query, ?string $status): Builder
    {
        return $query->when(
            in_array($status, ['active', 'inactive'], true),
            fn (Builder $productQuery): Builder => $productQuery->where('marketplace_products.is_active', $status === 'active'),
        );
    }

    /**
     * @param  Builder<MarketplaceProduct>  $query
     * @return Builder<MarketplaceProduct>
     */
    public static function applyStockAvailabilityFilter(Builder $query, ?string $availability): Builder
    {
        if (! in_array($availability, ['in_stock', 'out_of_stock'], true)) {
            return $query;
        }

        $hasStock = fn (Builder $stockQuery): Builder => $stockQuery
            ->where(function (Builder $stockQuery): void {
                $stockQuery
                    ->whereHas('sizes', fn (Builder $sizeQuery): Builder => $sizeQuery
                        ->where('is_active', true)
                        ->where('stock_quantity', '>', 0))
                    ->orWhere(function (Builder $variantStockQuery): void {
                        $variantStockQuery
                            ->whereDoesntHave('sizes', fn (Builder $sizeQuery): Builder => $sizeQuery->where('is_active', true))
                            ->whereHas('variants', fn (Builder $variantQuery): Builder => $variantQuery
                                ->where('is_active', true)
                                ->whereHas('sizes', fn (Builder $sizeQuery): Builder => $sizeQuery
                                    ->where('is_active', true)
                                    ->where('stock_quantity', '>', 0)));
                    })
                    ->orWhere(function (Builder $baseStockQuery): void {
                        $baseStockQuery
                            ->whereDoesntHave('sizes', fn (Builder $sizeQuery): Builder => $sizeQuery->where('is_active', true))
                            ->whereDoesntHave('variants', fn (Builder $variantQuery): Builder => $variantQuery->where('is_active', true))
                            ->where('stock_quantity', '>', 0);
                    });
            });

        if ($availability === 'in_stock') {
            return $hasStock($query);
        }

        return $query->whereNot($hasStock);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    public static function dateRangeIndicators(array $data): array
    {
        $from = $data['date_from'] ?? null;
        $until = $data['date_until'] ?? null;

        if (blank($from) && blank($until)) {
            return [];
        }

        return ['Dibuat: ' . ($from ?: 'awal') . ' s/d ' . ($until ?: 'akhir')];
    }

    public static function table(Table $table): Table
    {
        return parent::table($table)
            ->columns([
                ImageColumn::make('image_path')
                    ->label('Gambar')
                    ->disk('s3')
                    ->visibility('public')
                    ->square()
                    ->imageSize(48),
                TextColumn::make('name_id')
                    ->label('Nama produk')
                    ->state(fn (MarketplaceProduct $record): ?string => $record->name_id)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $searchQuery) use ($search): void {
                        $searchQuery
                            ->where('marketplace_products.name->id', 'like', "%{$search}%")
                            ->orWhere('marketplace_products.name->en', 'like', "%{$search}%")
                            ->orWhere('marketplace_products.sku', 'like', "%{$search}%")
                            ->orWhereHas('variants', fn (Builder $variantQuery): Builder => $variantQuery->where('sku', 'like', "%{$search}%"));
                    })),
                TextColumn::make('category.name_id')
                    ->label('Kategori')
                    ->state(fn (MarketplaceProduct $record): ?string => $record->category instanceof MarketplaceCategory ? $record->category->name_id : null)
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sort_order')
                    ->label('Urutan')
                    ->numeric()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('variant_skus')
                    ->label('SKU')
                    ->state(fn (MarketplaceProduct $record): string => $record->variants
                        ->pluck('sku')
                        ->filter()
                        ->map(static fn (string $sku): string => self::formatSkuForTable($sku))
                        ->implode(', ') ?: '-')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('stock_quantity')
                    ->label('Stok dasar')
                    ->state(fn (MarketplaceProduct $record): int => static::availableStockQuantity($record))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('variant_sizes_sum_stock_quantity')
                    ->label('Total stok varian')
                    ->state(fn (MarketplaceProduct $record): string => static::variantStockColumnState($record))
                    ->color(fn (MarketplaceProduct $record): ?string => static::variantStockColumnColor($record))
                    ->sortable(),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->badge()
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
                TextColumn::make('deletion_status')
                    ->label('Keterangan')
                    ->state(fn (MarketplaceProduct $record): ?string => $record->hasOrderItems()
                        ? 'Ada riwayat pembelian (' . number_format((int) $record->order_items_count, 0, ',', '.') . ')'
                        : null)
                    ->badge()
                    ->color('warning')
                    ->tooltip(fn (MarketplaceProduct $record): ?string => $record->hasOrderItems()
                        ? $record->deletionRestrictionMessage()
                        : null)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Kategori')
                    ->options(fn (): array => static::categoryOptions(false))
                    ->query(fn (Builder $query, array $data): Builder => static::applyCategoryFilter($query, $data['value'] ?? null)),
                SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => static::applyStatusFilter($query, $data['value'] ?? null)),
                SelectFilter::make('stock_availability')
                    ->label('Ketersediaan stok')
                    ->options([
                        'in_stock' => 'Masih tersedia',
                        'out_of_stock' => 'Stok habis',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => static::applyStockAvailabilityFilter($query, $data['value'] ?? null)),
                static::dateRangeFilter(),
            ])
            ->filtersFormColumns(1)
            ->filtersFormWidth(Width::Medium)
            ->recordActions([
                Action::make('editProduct')
                    ->label('Edit Produk')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->iconButton()
                    ->tooltip('Edit produk')
                    ->url(fn (MarketplaceProduct $record): string => static::getUrl('edit', ['record' => $record]))
                    ->visible(fn (MarketplaceProduct $record): bool => static::canEdit($record)),
                Action::make('addStock')
                    ->label('Tambah Stok')
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->iconButton()
                    ->tooltip('Tambah stok dasar atau stok varian')
                    ->badge(fn (MarketplaceProduct $record): ?string => static::stockActionBadgeForRecord($record))
                    ->badgeColor(fn (MarketplaceProduct $record): string => static::stockActionBadgeColorForRecord($record))
                    ->schema(fn (MarketplaceProduct $record): array => [
                        Select::make('stock_type')
                            ->label('Jenis stok')
                            ->options(static::stockTypeOptions($record))
                            ->default(array_key_first(static::stockTypeOptions($record)))
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                if ($state !== 'variant') {
                                    $set('variant_size_id', null);
                                }

                                if ($state !== 'base') {
                                    $set('product_size_id', null);
                                }
                            })
                            ->required(),
                        Select::make('product_size_id')
                            ->label('Ukuran dasar')
                            ->options(static::productSizeOptions($record))
                            ->default(static::defaultProductSizeId($record))
                            ->searchable()
                            ->preload()
                            ->visible(fn (Get $get): bool => $get('stock_type') === 'base'
                                && static::hasActiveProductSizes($record))
                            ->required(fn (Get $get): bool => $get('stock_type') === 'base'
                                && static::hasActiveProductSizes($record))
                            ->dehydrated(fn (Get $get): bool => $get('stock_type') === 'base'
                                && static::hasActiveProductSizes($record)),
                        Select::make('variant_size_id')
                            ->label('Varian dan ukuran')
                            ->options(static::variantSizeOptions($record))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->visible(fn (Get $get): bool => $get('stock_type') === 'variant')
                            ->required(fn (Get $get): bool => $get('stock_type') === 'variant')
                            ->dehydrated(fn (Get $get): bool => $get('stock_type') === 'variant'),
                        Placeholder::make('current_stock')
                            ->label('Stok saat ini')
                            ->content(function (Get $get) use ($record): string {
                                if ($get('stock_type') === 'variant') {
                                    return static::variantSizeStockLabel($record, $get('variant_size_id'));
                                }

                                if (static::hasActiveProductSizes($record)) {
                                    return static::productSizeStockLabel($record, $get('product_size_id'));
                                }

                                return number_format((int) $record->stock_quantity, 0, ',', '.') . ' pcs';
                            }),
                        TextInput::make('stock_quantity')
                            ->label('Jumlah stok tambahan')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                    ])
                    ->action(function (MarketplaceProduct $record, array $data): void {
                        $user = auth()->user();
                        abort_unless($user instanceof User && static::canUpdateStock($record), 403);

                        $quantity = (int) $data['stock_quantity'];

                        if (($data['stock_type'] ?? null) === 'base') {
                            if (static::hasActiveProductSizes($record)) {
                                $productSize = MarketplaceProductSize::query()
                                    ->where('tenant_id', $user->tenant_id)
                                    ->where('marketplace_product_id', $record->getKey())
                                    ->where('is_active', true)
                                    ->whereKey($data['product_size_id'] ?? null)
                                    ->first();

                                abort_unless($productSize instanceof MarketplaceProductSize, 404);
                                app(MarketplaceProductService::class)->addProductSizeStock($user, $productSize, $quantity);
                                Notification::make()->success()->title('Stok ukuran dasar berhasil ditambahkan')->send();

                                return;
                            }

                            app(MarketplaceProductService::class)->addStock($user, $record, $quantity);
                            Notification::make()->success()->title('Stok dasar berhasil ditambahkan')->send();

                            return;
                        }

                        abort_unless(($data['stock_type'] ?? null) === 'variant', 422, 'Jenis stok tidak valid.');
                        $variantSize = MarketplaceProductVariantSize::query()
                            ->where('tenant_id', $user->tenant_id)
                            ->whereKey($data['variant_size_id'] ?? null)
                            ->whereHas('variant', fn (Builder $query): Builder => $query->where('marketplace_product_id', $record->getKey()))
                            ->first();

                        abort_unless($variantSize instanceof MarketplaceProductVariantSize, 404);
                        app(MarketplaceProductService::class)->addVariantSizeStock($user, $variantSize, $quantity);
                        Notification::make()->success()->title('Stok varian berhasil ditambahkan')->send();
                    })
                    ->visible(fn (MarketplaceProduct $record): bool => static::canUpdateStock($record)),
                DeleteAction::make()
                    ->icon(Heroicon::OutlinedTrash)
                    ->iconButton()
                    ->tooltip(fn (MarketplaceProduct $record): string => $record->hasOrderItems()
                        ? $record->deletionRestrictionMessage()
                        : 'Hapus produk')
                    ->disabled(fn (MarketplaceProduct $record): bool => $record->hasOrderItems())
                    ->visible(fn (MarketplaceProduct $record): bool => static::canDelete($record))
                    ->before(function (MarketplaceProduct $record, DeleteAction $action): void {
                        if (! $record->hasOrderItems()) {
                            return;
                        }

                        Notification::make()
                            ->warning()
                            ->title('Produk tidak dapat dihapus')
                            ->body($record->deletionRestrictionMessage())
                            ->send();

                        $action->halt();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('activateProducts')
                        ->label('Aktifkan produk')
                        ->icon(Heroicon::OutlinedCheckCircle)
                        ->action(function (Collection $records): void {
                            $ids = $records->pluck('id')->filter()->values()->all();
                            MarketplaceProduct::query()
                                ->whereKey($ids)
                                ->where('tenant_id', auth()->user()?->tenant_id)
                                ->update(['is_active' => true]);
                            Notification::make()->success()->title(count($ids) . ' produk terpilih diaktifkan')->send();
                        })
                        ->visible(fn (): bool => static::canCreate()),
                    BulkAction::make('deactivateProducts')
                        ->label('Nonaktifkan produk')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->action(function (Collection $records): void {
                            $ids = $records->pluck('id')->filter()->values()->all();
                            MarketplaceProduct::query()
                                ->whereKey($ids)
                                ->where('tenant_id', auth()->user()?->tenant_id)
                                ->update(['is_active' => false]);
                            Notification::make()->success()->title(count($ids) . ' produk terpilih dinonaktifkan')->send();
                        })
                        ->visible(fn (): bool => static::canCreate()),
                    BulkAction::make('deleteProducts')
                        ->label('Hapus produk terpilih')
                        ->color('danger')
                        ->icon(Heroicon::OutlinedTrash)
                        ->requiresConfirmation()
                        ->action(function (Collection $records): void {
                            $blocked = $records->filter(fn (MarketplaceProduct $record): bool => $record->hasOrderItems());
                            $deleted = $records->reject(fn (MarketplaceProduct $record): bool => $record->hasOrderItems());
                            $deleted->each(fn (MarketplaceProduct $record): mixed => $record->delete());

                            if ($deleted->isNotEmpty()) {
                                Notification::make()
                                    ->success()
                                    ->title($deleted->count() . ' produk berhasil dihapus')
                                    ->body($blocked->isNotEmpty() ? $blocked->count() . ' produk dilewati karena memiliki histori pembelian.' : null)
                                    ->send();

                                return;
                            }

                            Notification::make()
                                ->warning()
                                ->title('Produk tidak dapat dihapus')
                                ->body('Semua produk terpilih memiliki histori pembelian.')
                                ->send();
                        })
                        ->visible(fn (): bool => static::canDeleteAnyProducts()),
                ]),
            ]);
    }

    /** @return array<int, Component> */
    public static function productSizeFormComponents(): array
    {
        return [
            CheckboxList::make('size_selection')
                ->label('Pilih ukuran')
                ->options(self::sizeOptions())
                ->columns(4)
                ->live()
                ->dehydrated(false)
                ->afterStateHydrated(function (CheckboxList $component, Get $get, ?MarketplaceProduct $record): void {
                    $selectedSizes = [];

                    foreach ($get('sizes') ?? [] as $existingSize) {
                        if (is_array($existingSize) && is_string($existingSize['size'] ?? null)) {
                            $selectedSizes[] = $existingSize['size'];
                        }
                    }

                    if ($selectedSizes === [] && $record instanceof MarketplaceProduct) {
                        $selectedSizes = $record->sizes()->pluck('size')->all();
                    }

                    $component->state(self::normalizeSelectedSizes($selectedSizes));
                })
                ->afterStateUpdated(function (Set $set, Get $get, ?array $state): void {
                    $selectedSizes = self::normalizeSelectedSizes($state ?? []);
                    $existingSizes = [];

                    foreach ($get('sizes') ?? [] as $existingSize) {
                        if (is_array($existingSize) && is_string($existingSize['size'] ?? null)) {
                            $existingSizes[$existingSize['size']] = $existingSize;
                        }
                    }

                    $set('size_selection', $selectedSizes);
                    $set('sizes', array_map(function (string $size) use ($existingSizes): array {
                        return [
                            'size' => $size,
                            'price' => $existingSizes[$size]['price'] ?? null,
                            'stock_quantity' => $existingSizes[$size]['stock_quantity'] ?? 0,
                            'is_active' => $existingSizes[$size]['is_active'] ?? true,
                        ];
                    }, $selectedSizes));
                })
                ->columnSpanFull(),
            Repeater::make('sizes')
                ->label('Harga dan stok per ukuran')
                ->relationship()
                ->mutateRelationshipDataBeforeCreateUsing(function (array $data): array {
                    $user = auth()->user();
                    $tenantId = $user instanceof User ? $user->getAttribute('tenant_id') : null;

                    abort_unless(is_string($tenantId) && $tenantId !== '', 403);

                    return [...$data, 'tenant_id' => $tenantId];
                })
                ->schema([
                    TextInput::make('size')
                        ->label('Ukuran')
                        ->readOnly()
                        ->dehydrated()
                        ->required(),
                    self::moneyInput('price', 'Harga ukuran')
                        ->helperText('Kosongkan untuk memakai harga dasar.'),
                    TextInput::make('stock_quantity')
                        ->label('Stok ukuran')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->default(0)
                        ->required(),
                    Toggle::make('is_active')
                        ->label('Ukuran aktif')
                        ->default(true),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->addable(false)
                ->minItems(fn (Get $get, ?MarketplaceProduct $record): int => (filled($get('variants')) || ($record instanceof MarketplaceProduct && $record->sizes()->doesntExist())) ? 0 : 1)
                ->required(fn (Get $get, ?MarketplaceProduct $record): bool => blank($get('variants')) && ! ($record instanceof MarketplaceProduct && $record->sizes()->doesntExist()))
                ->itemLabel(fn (array $state): string => $state['size'] ?? 'Ukuran baru'),
        ];
    }

    /** @return array<int, Component> */
    public static function variantFormComponents(?string $productName = null, ?string $tenantId = null): array
    {
        return [
            TextInput::make('name')
                ->label('Nama varian')
                ->placeholder('Contoh: Home Jersey')
                ->trim()
                ->required()
                ->maxLength(100)
                ->live(onBlur: true)
                ->afterStateUpdated(function (Set $set, Get $get, ?string $state) use ($productName, $tenantId): void {
                    if (blank($get('sku')) && filled($state)) {
                        $skuSource = filled($productName) ? "{$productName} {$state}" : $state;
                        $set('sku', MarketplaceProductVariant::generateUniqueSku($skuSource, $tenantId));
                    }
                })
                ->validationMessages([
                    'required' => 'Nama varian wajib diisi.',
                    'max' => 'Nama varian maksimal 100 karakter.',
                ])
                ->columnSpan(1),
            TextInput::make('sku')
                ->label('SKU')
                ->default(fn (): ?string => filled($productName)
                    ? MarketplaceProductVariant::generateUniqueSku($productName, $tenantId)
                    : null)
                ->trim()
                ->nullable()
                ->required(fn (string $operation): bool => $operation === 'edit')
                ->maxLength(100)
                ->unique(table: MarketplaceProductVariant::class, column: 'sku', ignoreRecord: true)
                ->placeholder('Otomatis dibuat setelah nama diisi, atau isi manual')
                ->helperText('Dibuat otomatis setelah nama diisi. Anda juga dapat mengubahnya secara manual dengan format bebas.')
                ->validationMessages([
                    'required' => 'SKU varian wajib diisi.',
                    'max' => 'SKU maksimal 100 karakter.',
                    'unique' => 'SKU varian sudah digunakan.',
                ])
                ->columnSpan(1),
            static::galleryUpload(
                'image_paths',
                'Galeri foto varian',
                'marketplace-product-variants',
                'Opsional. Tambahkan foto depan, belakang, samping, atau sudut lain sesuai kebutuhan.',
            )
                ->columnSpanFull(),
            CheckboxList::make('size_selection')
                ->label('Pilih ukuran')
                ->options(self::sizeOptions())
                ->columns(4)
                ->live()
                ->dehydrated(false)
                ->afterStateHydrated(function (CheckboxList $component, Get $get, ?MarketplaceProductVariant $record): void {
                    $selectedSizes = [];

                    foreach ($get('sizes') ?? [] as $existingSize) {
                        if (is_array($existingSize) && is_string($existingSize['size'] ?? null)) {
                            $selectedSizes[] = $existingSize['size'];
                        }
                    }

                    if ($selectedSizes === [] && $record instanceof MarketplaceProductVariant) {
                        $selectedSizes = $record->sizes()->pluck('size')->all();
                    }

                    $component->state(self::normalizeSelectedSizes($selectedSizes));
                })
                ->afterStateUpdated(function (Set $set, Get $get, ?array $state): void {
                    $selectedSizes = self::normalizeSelectedSizes($state ?? []);
                    $existingSizes = [];

                    foreach ($get('sizes') ?? [] as $existingSize) {
                        if (is_array($existingSize) && is_string($existingSize['size'] ?? null)) {
                            $existingSizes[$existingSize['size']] = $existingSize;
                        }
                    }

                    $set('size_selection', $selectedSizes);
                    $set('sizes', array_map(function (string $size) use ($existingSizes): array {
                        return [
                            'size' => $size,
                            'price' => $existingSizes[$size]['price'] ?? null,
                            'stock_quantity' => $existingSizes[$size]['stock_quantity'] ?? 0,
                            'is_active' => $existingSizes[$size]['is_active'] ?? true,
                        ];
                    }, $selectedSizes));
                })
                ->columnSpanFull(),
            Repeater::make('sizes')
                ->label('Harga dan stok per ukuran')
                ->relationship()
                ->mutateRelationshipDataBeforeCreateUsing(function (array $data): array {
                    $user = auth()->user();
                    $tenantId = $user instanceof User ? $user->getAttribute('tenant_id') : null;

                    abort_unless(is_string($tenantId) && $tenantId !== '', 403);

                    return [...$data, 'tenant_id' => $tenantId];
                })
                ->schema([
                    TextInput::make('size')
                        ->label('Ukuran')
                        ->readOnly()
                        ->dehydrated()
                        ->required(),
                    self::moneyInput('price', 'Harga ukuran')
                        ->helperText('Kosongkan untuk memakai harga dasar.'),
                    TextInput::make('stock_quantity')
                        ->label('Stok ukuran')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->default(0)
                        ->required(),
                    Toggle::make('is_active')
                        ->label('Ukuran aktif')
                        ->default(true),
                ])
                ->columns(2)
                ->columnSpanFull()
                ->addable(false)
                ->minItems(1)
                ->required()
                ->itemLabel(fn (array $state): string => $state['size'] ?? 'Ukuran baru'),
            Toggle::make('is_active')
                ->label('Varian aktif')
                ->default(true)
                ->columnSpan(1),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'category:id,name',
                'sizes:id,marketplace_product_id,size,price,stock_quantity,is_active',
                'variants:id,marketplace_product_id,name,sku,image_path,image_paths,is_active',
            ])
            ->withCount('orderItems')
            ->withSum([
                'variantSizes as variant_sizes_sum_stock_quantity' => fn (Builder $query): Builder => $query
                    ->where($query->getModel()->getTable() . '.is_active', true)
                    ->whereHas('variant', fn (Builder $variantQuery): Builder => $variantQuery
                        ->where($variantQuery->getModel()->getTable() . '.is_active', true)),
            ], 'stock_quantity')
            ->orderBy('marketplace_products.sort_order')
            ->orderByDesc('marketplace_products.created_at')
            ->orderByDesc('marketplace_products.id');
    }

    private static function galleryUpload(string $name, string $label, string $directory, string $helperText): FileUpload
    {
        return FileUpload::make($name)
            ->label($label)
            ->multiple()
            ->appendFiles()
            ->reorderable()
            ->openable()
            ->previewable()
            ->disk('s3')
            ->visibility('public')
            ->maxSize(ImageStorage::MAX_SIZE_KB)
            ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
            ->helperText($helperText . ' ' . ImageStorage::uploadHelperText())
            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::storeWithVisibility($file, $directory, 'public'))
            ->dehydrateStateUsing(fn (mixed $state): array => static::guardImagePaths($state, $directory));
    }

    /** @return array<int, string> */
    private static function guardImagePaths(mixed $state, string $directory): array
    {
        $paths = is_array($state) ? $state : (filled($state) ? [$state] : []);

        return array_values(array_filter(array_map(function (mixed $path) use ($directory): ?string {
            if (! is_string($path) || blank($path)) {
                return null;
            }

            ImageStorage::assertManagedPath($path, $directory);

            return $path;
        }, $paths)));
    }

    public static function primaryImagePath(mixed $imagePaths): ?string
    {
        if (! is_array($imagePaths)) {
            return filled($imagePaths) && is_string($imagePaths) ? $imagePaths : null;
        }

        $primaryPath = $imagePaths[0] ?? null;

        return is_string($primaryPath) && filled($primaryPath) ? $primaryPath : null;
    }

    public static function normalizeMoneyInputState(mixed $amount): ?string
    {
        if (! filled($amount)) {
            return null;
        }

        if (is_string($amount)) {
            $trimmed = trim($amount);

            if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $trimmed) === 1) {
                return str_replace('.', '', $trimmed);
            }

            if (is_numeric($trimmed)) {
                return (string) (int) round((float) $trimmed);
            }

            $stripped = str_replace('.', '', $trimmed);

            return is_numeric($stripped) ? (string) (int) round((float) $stripped) : $trimmed;
        }

        return is_numeric($amount) ? (string) (int) round((float) $amount) : null;
    }

    private static function moneyInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->prefix('Rp')
            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
            ->stripCharacters('.')
            ->formatStateUsing(function (mixed $state, ?Model $record) use ($name): mixed {
                $rawAmount = $record instanceof Model ? $record->getRawOriginal($name) : $state;

                return self::normalizeMoneyInputState($rawAmount);
            })
            ->dehydrateStateUsing(fn (mixed $state): mixed => is_string($state) ? str_replace('.', '', $state) : $state)
            ->numeric()
            ->minValue(0)
            ->validationMessages([
                'numeric' => "{$label} harus berupa angka.",
                'min' => "{$label} minimal Rp0.",
            ]);
    }

    private static function formatSkuForTable(string $sku): string
    {
        $normalizedSku = preg_replace('/[^A-Za-z0-9]/', '', $sku) ?? '';

        return strlen($normalizedSku) > 8
            ? substr($normalizedSku, 0, 8) . '...'
            : $normalizedSku;
    }

    /** @param array<string, mixed> $state */
    private static function variantItemLabel(array $state): string
    {
        $parts = array_filter([
            $state['name'] ?? null,
            $state['sku'] ?? null,
        ]);

        return filled($parts) ? implode(' - ', $parts) : 'Varian baru';
    }

    /** @return array<string, string> */
    public static function sizeOptions(): array
    {
        return [
            'XS' => 'XS',
            'S' => 'S',
            'M' => 'M',
            'L' => 'L',
            'XL' => 'XL',
            'XXL' => 'XXL',
            'XXXL' => 'XXXL',
            'ALL_SIZE' => 'All Size',
        ];
    }

    /** @param array<int, string> $sizes */
    private static function normalizeSelectedSizes(array $sizes): array
    {
        $sizes = array_values(array_unique(array_filter($sizes, static fn (mixed $size): bool => is_string($size) && $size !== '')));

        return in_array('ALL_SIZE', $sizes, true)
            ? ['ALL_SIZE']
            : $sizes;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMarketplaceProducts::route('/'),
            'create' => Pages\CreateMarketplaceProduct::route('/create'),
            'edit' => Pages\EditMarketplaceProduct::route('/{record}/edit'),
        ];
    }

    public static function getRelations(): array
    {
        return [RelationManagers\MarketplaceProductVariantsRelationManager::class];
    }

    /** @return array<string, string> */
    private static function variantSizeOptions(MarketplaceProduct $product): array
    {
        $options = [];

        foreach ($product->variants()->with('sizes')->get() as $variant) {
            foreach ($variant->sizes as $size) {
                $options[(string) $size->getKey()] = $variant->name . ' - ' . $size->size
                    . ' (Stok: ' . number_format((int) $size->stock_quantity, 0, ',', '.') . ')';
            }
        }

        return $options;
    }

    /** @return array<string, string> */
    private static function productSizeOptions(MarketplaceProduct $product): array
    {
        return $product->sizes
            ->where('is_active', true)
            ->mapWithKeys(fn (MarketplaceProductSize $size): array => [
                (string) $size->getKey() => $size->size . ' (Stok: ' . number_format((int) $size->stock_quantity, 0, ',', '.') . ')',
            ])
            ->all();
    }

    private static function defaultProductSizeId(MarketplaceProduct $product): ?string
    {
        $options = static::productSizeOptions($product);

        return count($options) === 1 ? (string) array_key_first($options) : null;
    }

    private static function hasActiveProductSizes(MarketplaceProduct $product): bool
    {
        return $product->sizes->where('is_active', true)->isNotEmpty();
    }

    private static function productSizeStockLabel(MarketplaceProduct $product, mixed $productSizeId): string
    {
        if (blank($productSizeId)) {
            return 'Pilih ukuran dasar terlebih dahulu';
        }

        $stock = $product->sizes
            ->firstWhere('id', $productSizeId)
            ?->stock_quantity;

        return $stock === null
            ? 'Stok ukuran dasar tidak ditemukan'
            : number_format((int) $stock, 0, ',', '.') . ' pcs';
    }

    private static function variantSizeStockLabel(MarketplaceProduct $product, mixed $variantSizeId): string
    {
        if (blank($variantSizeId)) {
            return 'Pilih varian dan ukuran terlebih dahulu';
        }

        $stock = $product->variantSizes()
            ->whereKey($variantSizeId)
            ->value('stock_quantity');

        return $stock === null
            ? 'Stok tidak ditemukan'
            : number_format((int) $stock, 0, ',', '.') . ' pcs';
    }

    private static function stockActionBadge(int $stock): string
    {
        return number_format($stock, 0, ',', '.');
    }

    private static function stockActionBadgeColor(int $stock): string
    {
        return $stock === 0 ? 'info' : 'gray';
    }

    private static function variantStockActionBadge(MarketplaceProduct $record): ?string
    {
        if ($record->variants->where('is_active', true)->isEmpty()) {
            return null;
        }

        return static::stockActionBadge((int) $record->variant_sizes_sum_stock_quantity);
    }

    private static function variantStockActionBadgeColor(MarketplaceProduct $record): string
    {
        if ($record->variants->where('is_active', true)->isEmpty()) {
            return 'gray';
        }

        return static::stockActionBadgeColor((int) $record->variant_sizes_sum_stock_quantity);
    }

    private static function variantStockColumnState(MarketplaceProduct $record): string
    {
        if ($record->variants->where('is_active', true)->isEmpty()) {
            return 'Tidak ada varian';
        }

        $stock = (int) $record->variant_sizes_sum_stock_quantity;

        return $stock === 0 ? 'Stok habis' : static::stockActionBadge($stock);
    }

    private static function variantStockColumnColor(MarketplaceProduct $record): ?string
    {
        if ($record->variants->where('is_active', true)->isEmpty()) {
            return 'gray';
        }

        return (int) $record->variant_sizes_sum_stock_quantity === 0 ? 'info' : null;
    }

    private static function availableStockQuantity(MarketplaceProduct $record): int
    {
        $activeSizes = $record->sizes->where('is_active', true);

        if ($activeSizes->isNotEmpty()) {
            return (int) $activeSizes->sum('stock_quantity');
        }

        if ($record->variants->where('is_active', true)->isNotEmpty()) {
            return (int) $record->variant_sizes_sum_stock_quantity;
        }

        return (int) $record->stock_quantity;
    }

    private static function canUpdateStock(MarketplaceProduct $record): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && (string) $record->tenant_id === (string) $user->tenant_id
            && ($user->hasRole('admin') || $user->hasPermission('marketplace.product.stock_update'));
    }

    private static function canUpdateBaseStock(MarketplaceProduct $record): bool
    {
        return static::canUpdateStock($record);
    }

    /** @return array<string, string> */
    private static function stockTypeOptions(MarketplaceProduct $record): array
    {
        $options = [];

        if (static::canUpdateBaseStock($record)) {
            $options['base'] = 'Stok dasar';
        }

        if ($record->variants->where('is_active', true)->isNotEmpty()) {
            $options['variant'] = 'Stok varian';
        }

        return $options;
    }

    private static function stockActionBadgeForRecord(MarketplaceProduct $record): ?string
    {
        return static::stockActionBadge(
            static::availableStockQuantity($record) + (int) $record->variant_sizes_sum_stock_quantity,
        );
    }

    private static function stockActionBadgeColorForRecord(MarketplaceProduct $record): string
    {
        return static::stockActionBadgeColor(
            static::availableStockQuantity($record) + (int) $record->variant_sizes_sum_stock_quantity,
        );
    }

    private static function canDeleteAnyProducts(): bool
    {
        return static::canCreate();
    }
}
