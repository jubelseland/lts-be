<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class MarketplaceProduct extends Model
{
    /** @use HasFactory<\Database\Factories\MarketplaceProductFactory> */
    use HasFactory;

    use HasTranslatedAttributes;
    use HasUuids;

    protected $fillable = ['tenant_id', 'marketplace_category_id', 'name', 'name_id', 'description', 'description_id', 'image_path', 'price', 'stock_quantity', 'is_active'];

    protected $casts = ['name' => 'array', 'description' => 'array', 'price' => 'decimal:2', 'stock_quantity' => 'integer', 'is_active' => 'boolean', 'is_favorite' => 'boolean'];

    /** @var array<int, string> */
    protected array $variantImagePathsPendingDeletion = [];

    protected ?string $oldImagePathPendingDeletion = null;

    protected static function booted(): void
    {
        static::updating(function (MarketplaceProduct $product): void {
            if ($product->isDirty('image_path')) {
                $product->oldImagePathPendingDeletion = $product->getRawOriginal('image_path');
            }
        });

        static::updated(function (MarketplaceProduct $product): void {
            ImageStorage::delete($product->oldImagePathPendingDeletion, 'marketplace-products');
        });

        static::deleting(function (MarketplaceProduct $product): void {
            $product->variantImagePathsPendingDeletion = $product->variants()
                ->whereNotNull('image_path')
                ->pluck('image_path')
                ->all();
        });

        static::deleted(function (MarketplaceProduct $product): void {
            ImageStorage::delete($product->getRawOriginal('image_path'), 'marketplace-products');

            foreach ($product->variantImagePathsPendingDeletion as $path) {
                ImageStorage::delete($path, 'marketplace-product-variants');
            }
        });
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

    /** @return HasMany<MarketplaceProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(MarketplaceProductVariant::class);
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
