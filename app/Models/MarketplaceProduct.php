<?php

namespace App\Models;

use App\Enums\MarketplaceSizeScheme;
use App\Models\Concerns\HasTranslatedAttributes;
use App\Models\Concerns\ManagesRichEditorAttachments;
use App\Support\ImageStorage;
use App\Support\TenantCodePrefix;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;
use LogicException;

class MarketplaceProduct extends Model
{
    /** @use HasFactory<\Database\Factories\MarketplaceProductFactory> */
    use HasFactory;

    use HasTranslatedAttributes;
    use HasUuids;
    use ManagesRichEditorAttachments;

    protected $fillable = ['tenant_id', 'marketplace_category_id', 'sort_order', 'name', 'name_id', 'description', 'description_id', 'image_path', 'image_paths', 'sku', 'price', 'stock_quantity', 'is_active'];

    protected $casts = ['name' => 'array', 'description' => 'array', 'image_paths' => 'array', 'sort_order' => 'integer', 'price' => 'decimal:2', 'stock_quantity' => 'integer', 'is_active' => 'boolean', 'is_favorite' => 'boolean'];

    /** @var array<int, string> */
    protected array $oldImagePathsPendingDeletion = [];

    /** @var array<int, string> */
    protected array $variantImagePathsPendingDeletion = [];

    protected static function booted(): void
    {
        static::creating(function (MarketplaceProduct $product): void {
            if (! filled($product->sku)) {
                $product->sku = static::generateUniqueSku($product->name_id, (string) $product->tenant_id);
            }
        });

        static::saving(function (MarketplaceProduct $product): void {
            if ($product->isDirty('image_paths')) {
                $product->image_path = $product->image_paths[0] ?? null;
            } elseif ($product->isDirty('image_path')) {
                $product->image_paths = filled($product->image_path) ? [$product->image_path] : [];
            }
        });

        static::updating(function (MarketplaceProduct $product): void {
            if ($product->isDirty('image_paths') || $product->isDirty('image_path')) {
                $product->oldImagePathsPendingDeletion = array_values(array_unique([
                    ...self::imagePathsFromRawValue($product->getRawOriginal('image_paths')),
                    ...array_filter([(string) $product->getRawOriginal('image_path')]),
                ]));
            }
        });

        static::updated(function (MarketplaceProduct $product): void {
            foreach (array_diff($product->oldImagePathsPendingDeletion, $product->currentImagePaths()) as $path) {
                ImageStorage::delete($path, 'marketplace-products');
            }
        });

        static::deleting(function (MarketplaceProduct $product): void {
            if ($product->hasOrderItems()) {
                throw new LogicException($product->deletionRestrictionMessage());
            }

            $product->variantImagePathsPendingDeletion = $product->variants()
                ->get()
                ->flatMap(fn (MarketplaceProductVariant $variant): array => $variant->currentImagePaths())
                ->all();
        });

        static::deleted(function (MarketplaceProduct $product): void {
            foreach (array_unique($product->currentImagePaths()) as $path) {
                ImageStorage::delete($path, 'marketplace-products');
            }

            foreach (array_unique($product->variantImagePathsPendingDeletion) as $path) {
                ImageStorage::delete($path, 'marketplace-product-variants');
            }
        });
    }

    /** @return list<string> */
    protected static function richEditorAttachmentAttributes(): array
    {
        return ['description'];
    }

    /** @return array<string, string> */
    protected static function translatedAttributeFormats(): array
    {
        return ['description' => 'html'];
    }

    public static function generateUniqueSku(?string $productName = null, ?string $tenantId = null): string
    {
        $productPrefix = Str::upper(Str::slug($productName ?? 'PRODUCT'));
        $productPrefix = Str::limit($productPrefix !== '' ? $productPrefix : 'PRODUCT', 80, '');
        $tenantPrefix = app(TenantCodePrefix::class)->forTenant($tenantId);

        do {
            $sku = 'SKU-' . $productPrefix . '-' . $tenantPrefix . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $query = static::query()->where('sku', $sku);

            if ($tenantId !== null) {
                $query->where('tenant_id', $tenantId);
            }
        } while ($query->exists());

        return $sku;
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setNameAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('name', $value);
    }

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setDescriptionAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('description', $value);
    }

    public function getNameIdAttribute(): ?string
    {
        return $this->translated('name');
    }

    public function setNameIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('name', $value);
    }

    public function getDescriptionIdAttribute(): ?string
    {
        return $this->translated('description');
    }

    public function setDescriptionIdAttribute(?string $value): void
    {
        $this->setTranslatedAttribute('description', $value);
    }

    /** @return array<int, string> */
    public function currentImagePaths(): array
    {
        return array_values(array_unique([
            ...($this->image_paths ?? []),
            ...array_filter([(string) $this->getAttribute('image_path')]),
        ]));
    }

    /** @return array<int, string> */
    private static function imagePathsFromRawValue(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value)
            ? array_values(array_filter($value, static fn (mixed $path): bool => is_string($path) && filled($path)))
            : [];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<MarketplaceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MarketplaceCategory::class, 'marketplace_category_id');
    }

    /** @return HasMany<MarketplaceOrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(MarketplaceOrderItem::class);
    }

    public function hasOrderItems(): bool
    {
        return (int) ($this->getAttribute('order_items_count') ?? $this->orderItems()->count()) > 0;
    }

    public function deletionRestrictionMessage(): string
    {
        $count = (int) ($this->getAttribute('order_items_count') ?? $this->orderItems()->count());

        return "Produk tidak dapat dihapus karena sudah tercatat pada {$count} item pembelian. Nonaktifkan produk jika tidak ingin ditampilkan di toko.";
    }

    /** @return HasMany<MarketplaceProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(MarketplaceProductVariant::class);
    }

    /** @return HasMany<MarketplaceProductSize, $this> */
    public function sizes(): HasMany
    {
        return $this->hasMany(MarketplaceProductSize::class, 'marketplace_product_id')
            ->orderBy('sort_order')
            ->orderBy('size');
    }

    public function sizeScheme(): MarketplaceSizeScheme
    {
        $category = $this->category;

        return $category instanceof MarketplaceCategory
            ? $category->sizeScheme()
            : MarketplaceSizeScheme::Apparel;
    }

    /** @return HasManyThrough<MarketplaceProductVariantSize, MarketplaceProductVariant, $this> */
    public function variantSizes(): HasManyThrough
    {
        return $this->hasManyThrough(
            MarketplaceProductVariantSize::class,
            MarketplaceProductVariant::class,
            'marketplace_product_id',
            'marketplace_product_variant_id',
            'id',
            'id',
        );
    }

    /** @return HasMany<MarketplaceFavorite, $this> */
    public function favorites(): HasMany
    {
        return $this->hasMany(MarketplaceFavorite::class, 'marketplace_product_id');
    }
}
