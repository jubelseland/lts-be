<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceProductVariantSize extends Model
{
    /** @use HasFactory<\Database\Factories\MarketplaceProductVariantSizeFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = ['tenant_id', 'marketplace_product_variant_id', 'size', 'price', 'stock_quantity', 'is_active'];

    protected $casts = ['price' => 'decimal:2', 'stock_quantity' => 'integer', 'is_active' => 'boolean'];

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

    public function getPriceAttribute(mixed $value): mixed
    {
        if ($value !== null) {
            return $value;
        }

        $product = $this->variant?->product;

        return $product?->getRawOriginal('price');
    }
}
