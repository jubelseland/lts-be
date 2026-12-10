<?php

namespace App\Models;

use App\Models\Concerns\HasTranslatedAttributes;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MarketplaceOrderItem extends Model
{
    use HasFactory;
    use HasTranslatedAttributes;
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['tenant_id', 'marketplace_order_id', 'marketplace_product_id', 'marketplace_product_variant_id', 'marketplace_product_variant_size_id', 'marketplace_product_size_id', 'product_name_snapshot', 'variant_name_snapshot', 'size_snapshot', 'unit_price_snapshot', 'quantity', 'created_at'];

    protected $casts = ['product_name_snapshot' => 'array', 'unit_price_snapshot' => 'decimal:2', 'quantity' => 'integer', 'created_at' => 'datetime'];

    /** @param string|array{id?: string|null, en?: string|null}|null $value */
    public function setProductNameSnapshotAttribute(string | array | null $value): void
    {
        $this->setTranslatedAttribute('product_name_snapshot', $value);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return BelongsTo<MarketplaceOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(MarketplaceOrder::class, 'marketplace_order_id');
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
