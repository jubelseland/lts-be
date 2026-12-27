<?php

namespace App\Models;

use App\Support\ImageStorage;
use App\Support\TenantCodePrefix;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

class MarketplaceProductVariant extends Model
{
    /** @use HasFactory<\Database\Factories\MarketplaceProductVariantFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['tenant_id', 'marketplace_product_id', 'name', 'sku', 'image_path', 'image_paths', 'is_active'];

    protected $casts = ['image_paths' => 'array', 'is_active' => 'boolean'];

    /** @var array<int, string> */
    protected array $oldImagePathsPendingDeletion = [];

    protected static function booted(): void
    {
        static::creating(function (MarketplaceProductVariant $variant): void {
            if (! filled($variant->sku)) {
                $product = $variant->relationLoaded('product')
                    ? $variant->product
                    : MarketplaceProduct::query()->find($variant->marketplace_product_id);

                $variant->sku = static::generateUniqueSku($product?->name_id, (string) $product?->tenant_id);
            }
        });

        static::saving(function (MarketplaceProductVariant $variant): void {
            if ($variant->isDirty('image_paths')) {
                $variant->image_path = $variant->image_paths[0] ?? null;
            } elseif ($variant->isDirty('image_path')) {
                $variant->image_paths = filled($variant->image_path) ? [$variant->image_path] : [];
            }
        });

        static::updating(function (MarketplaceProductVariant $variant): void {
            if ($variant->isDirty('image_paths') || $variant->isDirty('image_path')) {
                $rawPaths = $variant->getRawOriginal('image_paths');
                $rawPaths = is_string($rawPaths) ? json_decode($rawPaths, true) : $rawPaths;
                $variant->oldImagePathsPendingDeletion = array_values(array_unique([
                    ...(is_array($rawPaths) ? array_filter($rawPaths, 'is_string') : []),
                    ...array_filter([(string) $variant->getRawOriginal('image_path')]),
                ]));
            }
        });

        static::updated(function (MarketplaceProductVariant $variant): void {
            foreach (array_diff($variant->oldImagePathsPendingDeletion, $variant->currentImagePaths()) as $path) {
                ImageStorage::delete($path, 'marketplace-product-variants');
            }
        });

        static::deleted(function (MarketplaceProductVariant $variant): void {
            foreach ($variant->currentImagePaths() as $path) {
                ImageStorage::delete($path, 'marketplace-product-variants');
            }
        });

        static::deleting(function (MarketplaceProductVariant $variant): void {
            if ($variant->hasOrderItems()) {
                throw new LogicException($variant->deletionRestrictionMessage());
            }
        });
    }

    public static function generateUniqueSku(?string $productName = null, ?string $tenantId = null): string
    {
        $productPrefix = Str::upper(Str::slug($productName ?? 'PRODUCT'));
        $productPrefix = Str::limit($productPrefix !== '' ? $productPrefix : 'PRODUCT', 80, '');
        $tenantPrefix = app(TenantCodePrefix::class)->forTenant($tenantId);

        do {
            $sku = 'SKU-' . $productPrefix . '-' . $tenantPrefix . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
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

    public function hasOrderItems(): bool
    {
        return $this->orderItems()->exists();
    }

    public function deletionRestrictionMessage(): string
    {
        return 'Varian tidak dapat dihapus karena sudah digunakan pada histori pesanan.';
    }

    /** @return array<int, string> */
    public function currentImagePaths(): array
    {
        return array_values(array_unique([
            ...($this->image_paths ?? []),
            ...array_filter([(string) $this->getAttribute('image_path')]),
        ]));
    }

    /** @return HasMany<MarketplaceProductVariantSize, $this> */
    public function sizes(): HasMany
    {
        return $this->hasMany(MarketplaceProductVariantSize::class, 'marketplace_product_variant_id')
            ->orderBy('sort_order')
            ->orderBy('size');
    }
}
