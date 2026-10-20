<?php

namespace App\Services;

use App\Models\MarketplaceOrder;
use App\Support\TenantCodePrefix;

final class MarketplaceOrderService
{
    public function __construct(private TenantCodePrefix $tenantCodePrefix) {}

    public function nextNumber(string $tenantId): string
    {
        $prefix = $this->tenantCodePrefix->forTenant($tenantId);

        do {
            $number = $prefix . str_pad((string) random_int(0, 9_999_999_999), 10, '0', STR_PAD_LEFT);
        } while (MarketplaceOrder::query()->where('tenant_id', $tenantId)->where('order_number', $number)->exists());

        return $number;
    }
}
