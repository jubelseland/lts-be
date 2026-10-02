<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceCartItem extends Model
{
    use HasFactory;
    use HasUuids;

    protected $fillable = ['marketplace_cart_id', 'marketplace_product_id', 'marketplace_product_variant_id', 'marketplace_product_variant_size_id', 'marketplace_product_size_id', 'quantity'];

    protected $casts = ['quantity' => 'integer'];

    /** @return BelongsTo<MarketplaceCart, $this> */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(MarketplaceCart::class, 'marketplace_cart_id');
    }

    /** @return BelongsTo<MarketplaceProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProduct::class, 'marketplace_product_id');
    }

    /** @return BelongsTo<MarketplaceProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProductVariant::class, 'marketplace_product_variant_id');
    }

    /** @return BelongsTo<MarketplaceProductVariantSize, $this> */
    public function variantSize(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProductVariantSize::class, 'marketplace_product_variant_size_id');
    }

    /** @return BelongsTo<MarketplaceProductSize, $this> */
    public function productSize(): BelongsTo
    {
        return $this->belongsTo(MarketplaceProductSize::class, 'marketplace_product_size_id');
    }
}
