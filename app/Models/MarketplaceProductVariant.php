<?php

namespace App\Models;

use App\Support\ImageStorage;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class MarketplaceProductVariant extends Model
{
    /** @use HasFactory<\Database\Factories\MarketplaceProductVariantFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['tenant_id', 'marketplace_product_id', 'name', 'sku', 'image_path', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected ?string $oldImagePathPendingDeletion = null;

    protected static function booted(): void
    {
        static::creating(function (MarketplaceProductVariant $variant): void {
            if (! filled($variant->sku)) {
                $product = $variant->relationLoaded('product')
                    ? $variant->product
                    : MarketplaceProduct::query()->find($variant->marketplace_product_id);

                $variant->sku = static::generateUniqueSku($product?->name_id);
            }
        });

        static::updating(function (MarketplaceProductVariant $variant): void {
            if ($variant->isDirty('image_path')) {
                $variant->oldImagePathPendingDeletion = $variant->getRawOriginal('image_path');
            }
        });

        static::updated(function (MarketplaceProductVariant $variant): void {
            ImageStorage::delete($variant->oldImagePathPendingDeletion, 'marketplace-product-variants');
        });

        static::deleted(function (MarketplaceProductVariant $variant): void {
            ImageStorage::delete($variant->getRawOriginal('image_path'), 'marketplace-product-variants');
        });
    }

    public static function generateUniqueSku(?string $productName = null): string
    {
        $productPrefix = Str::upper(Str::slug($productName ?? 'PRODUCT'));
        $productPrefix = Str::limit($productPrefix !== '' ? $productPrefix : 'PRODUCT', 80, '');

        do {
            $sku = 'SKU-' . $productPrefix . '-' . Str::upper(Str::random(12));
        } while (static::query()->where('sku', $sku)->exists());

        return $sku;
    }

    /** @return BelongsTo<Tenant, $this> */
    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<MarketplaceProduct, $this> */
    /** @return BelongsTo<MarketplaceProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProduct::class, 'marketplace_product_id');
    }

    /** @return HasMany<MarketplaceOrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(MarketplaceOrderItem::class, 'marketplace_product_variant_id');
    }

    /** @return HasMany<MarketplaceProductVariantSize, $this> */
    public function sizes(): HasMany
    {
        return $this->hasMany(MarketplaceProductVariantSize::class, 'marketplace_product_variant_id');
    }
}
