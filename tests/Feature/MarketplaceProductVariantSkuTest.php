<?php

use App\Enums\MarketplaceSizeScheme;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\Pages\ManageMarketplaceProducts;
use App\Filament\App\Resources\MarketplaceProducts\Schemas\ProductSizeFields;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

test('variant form pre-fills a product-based unique sku only when a product name is provided', function (): void {
    $product = MarketplaceProduct::factory()->create(['name' => 'Jersey Latihan']);
    $sku = collect(MarketplaceProductResource::variantFormComponents())
        ->first(fn (object $component): bool => $component->getName() === 'sku');

    expect($sku)->not->toBeNull()
        ->and($sku->getDefaultState())->toBeNull()
        ->and(collect(MarketplaceProductResource::variantFormComponents($product->name_id))
            ->first(fn (object $component): bool => $component->getName() === 'sku')
            ?->getDefaultState())
        ->toMatch('/^SKU-JERSEY-LATIHAN-65\d{6}$/');

    $sizes = collect(MarketplaceProductResource::variantFormComponents())
        ->first(fn (object $component): bool => $component->getName() === 'size_selection');

    expect($sizes)->toBeInstanceOf(CheckboxList::class)
        ->and(ProductSizeFields::options(MarketplaceSizeScheme::Apparel, null))->toHaveKey('M')
        ->and(collect(MarketplaceProductResource::variantFormComponents())->first(fn (object $component): bool => $component->getName() === 'sizes'))->toBeInstanceOf(Repeater::class);
});

test('variant automatically gets a unique sku with tenant prefix when it is created without one', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Bina Banua']);
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $tenant->id]);

    $firstVariant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_product_id' => $product->id,
        'sku' => null,
    ]);
    $secondVariant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Away Jersey',
        'sku' => null,
    ]);

    expect($firstVariant->sku)->toMatch('/^SKU-DEVELOPMENT-JERSEY-66\d{6}$/')
        ->and($secondVariant->sku)->toMatch('/^SKU-DEVELOPMENT-JERSEY-66\d{6}$/')
        ->and($firstVariant->sku)->not->toBe($secondVariant->sku)
        ->and(MarketplaceProductVariant::query()->whereNotNull('sku')->count())->toBe(2);
});

test('products automatically get a tenant-prefixed eight-digit sku that remains stable after updates', function (): void {
    $tenant = Tenant::factory()->create(['name' => 'Bina Banua']);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'Training Jersey',
        'sku' => null,
    ]);
    $sku = $product->sku;

    expect($sku)->toMatch('/^SKU-TRAINING-JERSEY-66\d{6}$/');

    $product->update(['name' => 'Updated Jersey']);

    expect($product->refresh()->sku)->toBe($sku);
});

test('size pricing falls back to the product base price when omitted', function (): void {
    $tenant = Tenant::factory()->create();
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $tenant->id,
        'price' => 275000,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Home Jersey',
    ]);

    $size = $variant->sizes()->create([
        'tenant_id' => $tenant->id,
        'size' => 'M',
        'price' => null,
        'stock_quantity' => 3,
        'is_active' => true,
    ]);

    expect((float) $product->refresh()->price)->toBe(275000.0)
        ->and((float) $size->refresh()->price)->toBe(275000.0);
});

test('product table displays each sku as eight alphanumeric characters followed by an ellipsis', function (): void {
    $tenant = Tenant::factory()->create();
    $adminRole = Role::query()->create([
        'tenant_id' => $tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->attach($adminRole);
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $tenant->id]);

    MarketplaceProductVariant::factory()->create([
        'tenant_id' => $tenant->id,
        'marketplace_product_id' => $product->id,
        'sku' => 'SKU-JERSEY-LATIHAN-ABC123',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageMarketplaceProducts::class)
        ->assertTableColumnStateSet('variant_skus', 'SKUJERSE...', $product);
});
