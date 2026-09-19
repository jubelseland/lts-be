<?php

namespace App\Services;

use App\Models\MarketplaceOrder;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

final class MarketplaceOrderService
{
    public function nextNumber(string $tenantId, ?string $timezone = null): string
    {
        $timezone ??= TenantTimezone::DEFAULT;

        do {
            $number = 'SSB-' . CarbonImmutable::now($timezone)->format('Ymd') . '-' . Str::upper(Str::random(8));
        } while (MarketplaceOrder::query()->where('tenant_id', $tenantId)->where('order_number', $number)->exists());

        return $number;
    }
}
