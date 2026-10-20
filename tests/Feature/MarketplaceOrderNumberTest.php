<?php

use App\Models\Tenant;
use App\Services\MarketplaceOrderService;

test('marketplace order number uses the academy ASCII prefix and ten random digits', function (string $name, string $prefix): void {
    $tenant = Tenant::factory()->create(['name' => $name]);

    $number = app(MarketplaceOrderService::class)->nextNumber((string) $tenant->id);

    expect($number)->toMatch('/^' . $prefix . '\d{10}$/');
})->with([
    [' Bina Banua ', '66'],
    ['Akademi Bina Banua Cabang Utama', '65'],
]);

test('marketplace order number falls back to the ASCII prefix for A when the academy name is empty', function (): void {
    $tenant = Tenant::factory()->create(['name' => '']);

    $number = app(MarketplaceOrderService::class)->nextNumber((string) $tenant->id);

    expect($number)->toMatch('/^65\d{10}$/');
});
