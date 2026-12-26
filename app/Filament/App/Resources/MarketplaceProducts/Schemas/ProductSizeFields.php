<?php

namespace App\Filament\App\Resources\MarketplaceProducts\Schemas;

use App\Enums\MarketplaceSizeScheme;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\User;
use App\Support\QueryMemo;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Builds the size checkboxes and the per-size price/stock rows for a product or a variant.
 *
 * The available sizes follow the product category, so shoes list EU numbers, balls list
 * Size 3–5, and merchandise uses All Size. Sizes saved before a category rule existed stay
 * selectable as "ukuran lama" so older products keep working.
 */
final class ProductSizeFields
{
    /**
     * @param  Closure(Get): ?string  $categoryId
     * @param  Closure|bool  $sizesRequired  evaluated by Filament with `$get` and `$record`
     * @param  Closure|int  $minSizes  evaluated by Filament with `$get` and `$record`
     * @return array<int, Component>
     */
    public static function make(Closure $categoryId, Closure | bool $sizesRequired, Closure | int $minSizes): array
    {
        $scheme = fn (Get $get): ?MarketplaceSizeScheme => self::schemeForCategoryId($categoryId($get));

        return [
            CheckboxList::make('size_selection')
                ->label(fn (Get $get): string => 'Pilih ' . mb_strtolower(($scheme($get) ?? MarketplaceSizeScheme::Apparel)->heading()))
                ->helperText(fn (Get $get): string => $scheme($get)?->selectionHelperText()
                    ?? 'Pilih kategori produk terlebih dahulu agar pilihan ukuran sesuai.')
                ->options(fn (Get $get, ?Model $record): array => self::options($scheme($get), $record))
                ->columns(fn (Get $get): array => $scheme($get) === MarketplaceSizeScheme::Shoe
                    ? ['default' => 4, 'md' => 7]
                    : ['default' => 2, 'md' => 4])
                ->bulkToggleable(fn (Get $get): bool => $scheme($get) === MarketplaceSizeScheme::Shoe)
                ->default(fn (Get $get): array => $scheme($get)?->isSingleSize() ? [MarketplaceSizeScheme::ALL_SIZE] : [])
                ->live()
                ->dehydrated(false)
                ->afterStateHydrated(function (CheckboxList $component, Get $get, ?Model $record) use ($scheme): void {
                    $selectedSizes = self::sizesFromRows($get('sizes'));

                    if ($selectedSizes === [] && $record !== null) {
                        $selectedSizes = self::recordSizes($record);
                    }

                    if ($selectedSizes === [] && $record === null) {
                        $selectedSizes = self::stringList($component->getState());
                    }

                    $component->state(self::sortSizes($selectedSizes, $scheme($get) ?? MarketplaceSizeScheme::Apparel));
                })
                ->afterStateUpdated(function (Set $set, Get $get, ?array $state, ?Model $record) use ($scheme): void {
                    self::applySelection(
                        $set,
                        $get,
                        '',
                        self::stringList($state ?? []),
                        $scheme($get) ?? MarketplaceSizeScheme::Apparel,
                        $record,
                    );
                })
                ->columnSpanFull(),
            Repeater::make('sizes')
                ->label('Harga dan stok per ukuran')
                ->relationship()
                ->default(fn (Get $get): array => $scheme($get)?->isSingleSize()
                    ? [self::newRow(MarketplaceSizeScheme::ALL_SIZE)]
                    : [])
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
                    MarketplaceProductResource::moneyInput('price', 'Harga ukuran')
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
                ->deletable(false)
                ->minItems($minSizes)
                ->required($sizesRequired)
                ->itemLabel(fn (array $state, Get $get): string => filled($state['size'] ?? null)
                    ? ($scheme($get) ?? MarketplaceSizeScheme::Apparel)->label((string) $state['size'])
                    : 'Ukuran baru'),
        ];
    }

    /**
     * Applies a new size selection to the checkbox and the matching price/stock rows.
     *
     * Rows that already exist keep their repeater key, so saving updates them instead of
     * deleting and recreating them. Sizes that already appear in orders cannot be removed.
     *
     * @param  list<string>  $selectedSizes
     */
    public static function applySelection(Set $set, Get $get, string $pathPrefix, array $selectedSizes, MarketplaceSizeScheme $scheme, ?Model $record): void
    {
        $resolution = self::resolveSelection($selectedSizes, self::lockedSizes($record), $scheme);

        $set($pathPrefix . 'size_selection', $resolution['sizes']);
        $set($pathPrefix . 'sizes', self::rowsForSelection(
            is_array($get($pathPrefix . 'sizes')) ? $get($pathPrefix . 'sizes') : [],
            $resolution['sizes'],
        ));

        if ($resolution['restored'] !== []) {
            Notification::make()
                ->warning()
                ->title('Ukuran sudah pernah dipesan')
                ->body('Ukuran ' . self::labelList($resolution['restored'], $scheme) . ' tidak bisa dihapus karena tercatat di pesanan. Matikan "Ukuran aktif" jika tidak ingin dijual lagi.')
                ->send();
        }

        if ($resolution['rejectedAllSize']) {
            Notification::make()
                ->warning()
                ->title('All Size tidak bisa dipilih')
                ->body('All Size tidak bisa digabung dengan ukuran yang sudah pernah dipesan.')
                ->send();
        }
    }

    /**
     * Keeps only sizes that fit the newly chosen category, for the product and every variant.
     *
     * @param  array<array-key, mixed>  $variants
     */
    public static function applyCategoryChange(Set $set, Get $get, ?string $categoryId, ?Model $record, array $variants): void
    {
        $scheme = self::schemeForCategoryId($categoryId);

        if (! $scheme instanceof MarketplaceSizeScheme) {
            return;
        }

        $removedSizes = [];
        $product = $record instanceof MarketplaceProduct ? $record : null;
        $mainSizes = self::sizesForScheme(self::stringList($get('size_selection')), self::lockedSizes($product), $scheme, $removedSizes);

        if ($mainSizes === [] && $scheme->isSingleSize() && $variants === []) {
            $mainSizes = [MarketplaceSizeScheme::ALL_SIZE];
        }

        self::applySelection($set, $get, '', $mainSizes, $scheme, $product);

        foreach ($variants as $key => $variant) {
            if (! is_array($variant)) {
                continue;
            }

            $variantRecord = self::variantFromRepeaterKey((string) $key, $product);
            $variantSizes = self::sizesForScheme(self::stringList($variant['size_selection'] ?? []), self::lockedSizes($variantRecord), $scheme, $removedSizes);

            if ($variantSizes === [] && $scheme->isSingleSize()) {
                $variantSizes = [MarketplaceSizeScheme::ALL_SIZE];
            }

            self::applySelection($set, $get, "variants.{$key}.", $variantSizes, $scheme, $variantRecord);
        }

        $removedSizes = array_values(array_unique($removedSizes));

        if ($removedSizes !== []) {
            Notification::make()
                ->info()
                ->title('Pilihan ukuran disesuaikan')
                ->body('Ukuran ' . implode(', ', array_map(MarketplaceSizeScheme::displayLabel(...), $removedSizes)) . ' dilepas karena tidak tersedia untuk kategori ini.')
                ->send();
        }
    }

    /**
     * @param  list<string>  $selectedSizes
     * @param  list<string>  $lockedSizes
     * @return array{sizes: list<string>, restored: list<string>, rejectedAllSize: bool}
     */
    public static function resolveSelection(array $selectedSizes, array $lockedSizes, MarketplaceSizeScheme $scheme): array
    {
        $selectedSizes = array_values(array_unique($selectedSizes));
        $restored = array_values(array_diff($lockedSizes, $selectedSizes));
        $sizes = [...$selectedSizes, ...$restored];
        $rejectedAllSize = false;

        if (in_array(MarketplaceSizeScheme::ALL_SIZE, $sizes, true) && count($sizes) > 1) {
            $lockedSpecificSizes = array_diff($lockedSizes, [MarketplaceSizeScheme::ALL_SIZE]);

            if ($lockedSpecificSizes === []) {
                $sizes = [MarketplaceSizeScheme::ALL_SIZE];
            } else {
                $sizes = array_values(array_diff($sizes, [MarketplaceSizeScheme::ALL_SIZE]));
                $rejectedAllSize = true;
            }
        }

        return [
            'sizes' => self::sortSizes($sizes, $scheme),
            'restored' => $restored,
            'rejectedAllSize' => $rejectedAllSize,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $currentRows
     * @param  list<string>  $sizes
     * @return array<string, array<string, mixed>>
     */
    public static function rowsForSelection(array $currentRows, array $sizes): array
    {
        $rowsBySize = [];

        foreach ($currentRows as $key => $row) {
            if (is_array($row) && (is_string($row['size'] ?? null) || is_int($row['size'] ?? null))) {
                $rowsBySize[(string) $row['size']] = [(string) $key, $row];
            }
        }

        $rows = [];

        foreach ($sizes as $size) {
            if (isset($rowsBySize[$size])) {
                [$key, $row] = $rowsBySize[$size];
                $rows[$key] = $row;

                continue;
            }

            $rows[(string) Str::uuid()] = self::newRow($size);
        }

        return $rows;
    }

    /** @return array<string, string> */
    public static function options(?MarketplaceSizeScheme $scheme, ?Model $record): array
    {
        $options = $scheme?->options() ?? [];
        $scheme ??= MarketplaceSizeScheme::Apparel;

        foreach (self::recordSizes($record) as $size) {
            if (! array_key_exists($size, $options)) {
                $options[$size] = $scheme->label($size) . ' (ukuran lama)';
            }
        }

        return $options;
    }

    public static function schemeForCategoryId(?string $categoryId): ?MarketplaceSizeScheme
    {
        if (blank($categoryId)) {
            return null;
        }

        $code = app(QueryMemo::class)->remember(
            'marketplace_categories',
            "size-scheme:{$categoryId}",
            fn (): mixed => MarketplaceCategory::query()->whereKey($categoryId)->value('code'),
        );

        return is_string($code) ? MarketplaceSizeScheme::forCategoryCode($code) : null;
    }

    /** @return list<string> */
    public static function lockedSizes(?Model $record): array
    {
        return array_values(match (true) {
            $record instanceof MarketplaceProduct => MarketplaceProductSize::query()
                ->where('marketplace_product_id', $record->getKey())
                ->whereHas('orderItems')
                ->pluck('size')
                ->map(static fn (mixed $size): string => (string) $size)
                ->all(),
            $record instanceof MarketplaceProductVariant => MarketplaceProductVariantSize::query()
                ->where('marketplace_product_variant_id', $record->getKey())
                ->whereHas('orderItems')
                ->pluck('size')
                ->map(static fn (mixed $size): string => (string) $size)
                ->all(),
            default => [],
        });
    }

    /** @return array<string, mixed> */
    private static function newRow(string $size): array
    {
        return ['size' => $size, 'price' => null, 'stock_quantity' => 0, 'is_active' => true];
    }

    /**
     * @param  list<string>  $selectedSizes
     * @param  list<string>  $lockedSizes
     * @param  list<string>  $removedSizes
     * @return list<string>
     */
    private static function sizesForScheme(array $selectedSizes, array $lockedSizes, MarketplaceSizeScheme $scheme, array &$removedSizes): array
    {
        $kept = [];

        foreach ($selectedSizes as $size) {
            if ($scheme->allows($size) || in_array($size, $lockedSizes, true)) {
                $kept[] = $size;

                continue;
            }

            $removedSizes[] = $size;
        }

        return $kept;
    }

    /** @return list<string> */
    private static function recordSizes(?Model $record): array
    {
        return array_values(match (true) {
            $record instanceof MarketplaceProduct && $record->exists => app(QueryMemo::class)->remember(
                'marketplace_product_sizes',
                'product:' . $record->getKey(),
                fn (): array => MarketplaceProductSize::query()
                    ->where('marketplace_product_id', $record->getKey())
                    ->pluck('size')
                    ->map(static fn (mixed $size): string => (string) $size)
                    ->all(),
            ),
            $record instanceof MarketplaceProductVariant && $record->exists => app(QueryMemo::class)->remember(
                'marketplace_product_variant_sizes',
                'variant:' . $record->getKey(),
                fn (): array => MarketplaceProductVariantSize::query()
                    ->where('marketplace_product_variant_id', $record->getKey())
                    ->pluck('size')
                    ->map(static fn (mixed $size): string => (string) $size)
                    ->all(),
            ),
            default => [],
        });
    }

    private static function variantFromRepeaterKey(string $key, ?MarketplaceProduct $product): ?MarketplaceProductVariant
    {
        if (! $product instanceof MarketplaceProduct || ! str_starts_with($key, 'record-')) {
            return null;
        }

        return MarketplaceProductVariant::query()
            ->where('marketplace_product_id', $product->getKey())
            ->whereKey(Str::after($key, 'record-'))
            ->first();
    }

    /** @return list<string> */
    private static function sizesFromRows(mixed $rows): array
    {
        $sizes = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && (is_string($row['size'] ?? null) || is_int($row['size'] ?? null))) {
                $sizes[] = (string) $row['size'];
            }
        }

        return $sizes;
    }

    /**
     * Filament casts numeric checkbox values such as shoe size "40" to integers, so sizes are normalized back to strings.
     *
     * @return list<string>
     */
    private static function stringList(mixed $values): array
    {
        $sizes = [];

        foreach (is_array($values) ? $values : [] as $size) {
            if ((is_string($size) || is_int($size)) && (string) $size !== '') {
                $sizes[] = (string) $size;
            }
        }

        return $sizes;
    }

    /**
     * @param  list<string>  $sizes
     * @return list<string>
     */
    private static function sortSizes(array $sizes, MarketplaceSizeScheme $scheme): array
    {
        $sizes = array_values(array_unique($sizes));
        usort($sizes, static fn (string $left, string $right): int => $scheme->sortOrder($left) <=> $scheme->sortOrder($right));

        return $sizes;
    }

    /** @param list<string> $sizes */
    private static function labelList(array $sizes, MarketplaceSizeScheme $scheme): string
    {
        return implode(', ', array_map($scheme->label(...), $sizes));
    }
}
