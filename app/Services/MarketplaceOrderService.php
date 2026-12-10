<?php

namespace App\Services;

use App\Models\MarketplaceOrder;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class MarketplaceOrderService
{
    private const ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    public function nextNumber(string $tenantId, CarbonInterface | string | null $orderedAt = null): string
    {
        $timezone = TenantTimezone::forTenantId($tenantId);
        $appTimezone = config('app.timezone', 'UTC');
        $parseTimezone = is_string($appTimezone) && $appTimezone !== '' ? $appTimezone : 'UTC';
        $date = match (true) {
            $orderedAt instanceof CarbonInterface => CarbonImmutable::instance($orderedAt)->setTimezone($timezone),
            is_string($orderedAt) && trim($orderedAt) !== '' => CarbonImmutable::parse($orderedAt, $parseTimezone)->setTimezone($timezone),
            default => CarbonImmutable::now($timezone),
        };
        $prefix = 'TRXID' . $date->format('ymd');

        do {
            $number = $prefix . $this->randomSuffix(5);
        } while (MarketplaceOrder::query()->where('tenant_id', $tenantId)->where('order_number', $number)->exists());

        return $number;
    }

    private function randomSuffix(int $length): string
    {
        $maxIndex = strlen(self::ALPHABET) - 1;
        $suffix = '';

        for ($i = 0; $i < $length; $i++) {
            $suffix .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $suffix;
    }
}
