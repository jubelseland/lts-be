<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use LogicException;

class MarketplaceProductVariantSize extends Model
{
    /** @use HasFactory<\Database\Factories\MarketplaceProductVariantSizeFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['tenant_id', 'marketplace_product_variant_id', 'size', 'price', 'stock_quantity', 'is_active'];

    protected $casts = ['price' => 'decimal:2', 'stock_quantity' => 'integer', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (MarketplaceProductVariantSize $size): void {
            $siblings = static::query()
                ->where('marketplace_product_variant_id', $size->marketplace_product_variant_id)
                ->when($size->exists, fn ($query): mixed => $query->whereKeyNot($size->getKey()));

            if ($size->size === 'ALL_SIZE' && $siblings->exists()) {
                throw ValidationException::withMessages(['size' => 'All Size tidak dapat digabung dengan ukuran lainnya.']);
            }

            if ($size->size !== 'ALL_SIZE' && $siblings->where('size', 'ALL_SIZE')->exists()) {
                throw ValidationException::withMessages(['size' => 'Ukuran lain tidak dapat digabung dengan All Size.']);
            }
        });

        static::deleting(function (MarketplaceProductVariantSize $size): void {
            if ($size->hasOrderItems()) {
                throw new LogicException($size->deletionRestrictionMessage());
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<MarketplaceProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProductVariant::class, 'marketplace_product_variant_id');
    }

    /** @return HasMany<MarketplaceOrderItem, $this> */
    public function orderItems(): HasMany
    {
        return $this->hasMany(MarketplaceOrderItem::class, 'marketplace_product_variant_size_id');
    }

    public function hasOrderItems(): bool
    {
        return $this->orderItems()->exists();
    }

    public function deletionRestrictionMessage(): string
    {
        return 'Ukuran varian tidak dapat dihapus karena sudah digunakan pada histori pesanan.';
    }

    public function getPriceAttribute(mixed $value): mixed
    {
        if ($value !== null) {
            return $value;
        }

        $product = $this->variant?->product;

        return $product?->getRawOriginal('price');
    }
}
