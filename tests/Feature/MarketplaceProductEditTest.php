<?php

use App\Filament\App\Resources\MarketplaceProducts\Pages\CreateMarketplaceProduct;
use App\Filament\App\Resources\MarketplaceProducts\Pages\EditMarketplaceProduct;
use App\Filament\App\Resources\MarketplaceProducts\RelationManagers\MarketplaceProductVariantsRelationManager;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('edit marketplace product loads exact prices without 100x scaling, preserves optional size prices, and keeps inactive category', function (): void {
    Storage::fake('s3');
    Storage::disk('s3')->put('marketplace-products/main.webp', 'main');
    Storage::disk('s3')->put('marketplace-product-variants/home.webp', 'home');

    $inactiveCategory = MarketplaceCategory::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'kategori-nonaktif',
        'icon' => 'heroicon-o-tag',
        'name' => ['id' => 'Kategori Nonaktif', 'en' => 'Inactive Category'],
        'is_active' => false,
    ]);

    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $inactiveCategory->id,
        'name' => ['id' => 'Jersey Latihan', 'en' => 'Training Jersey'],
        'description' => ['id' => '<p>Bahan dry-fit</p>', 'en' => '<p>Dry-fit</p>'],
        'price' => 250000,
        'image_paths' => ['marketplace-products/main.webp'],
        'is_active' => true,
    ]);

    $sizeM = MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'M',
        'price' => null,
        'stock_quantity' => 5,
    ]);
    $sizeL = MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'L',
        'price' => 275000,
        'stock_quantity' => 3,
    ]);

    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Home',
        'image_paths' => ['marketplace-product-variants/home.webp'],
    ]);
    $variantSizeS = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'S',
        'price' => null,
        'stock_quantity' => 4,
    ]);
    $variantSizeXL = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'XL',
        'price' => 325000,
        'stock_quantity' => 2,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->getKey()])
        ->assertFormSet([
            'marketplace_category_id' => $inactiveCategory->id,
            'name_id' => 'Jersey Latihan',
            'price' => 250000,
        ]);

    $data = $component->get('data');
    $mainSizes = collect($data['sizes'] ?? [])->keyBy('size');
    $variantItem = collect($data['variants'] ?? [])->firstWhere('id', $variant->id);
    $variantSizes = collect($variantItem['sizes'] ?? [])->keyBy('size');

    expect($data['size_selection'] ?? [])->toEqualCanonicalizing(['M', 'L'])
        ->and($mainSizes->get('M')['price'])->toBeNull()
        ->and((int) $mainSizes->get('L')['price'])->toBe(275000)
        ->and(array_values($variantItem['image_paths'] ?? []))->toBe(['marketplace-product-variants/home.webp'])
        ->and($variantSizes->get('S')['price'])->toBeNull()
        ->and((int) $variantSizes->get('XL')['price'])->toBe(325000);

    $updatedMainSizes = collect($data['sizes'])
        ->map(function (array $item): array {
            if (($item['size'] ?? null) === 'L') {
                $item['price'] = '375.000';
            }

            return $item;
        })
        ->all();

    $updatedVariants = collect($data['variants'])
        ->map(function (array $item) use ($variant): array {
            if (($item['id'] ?? null) === $variant->id) {
                $item['sizes'] = collect($item['sizes'] ?? [])
                    ->map(function (array $sizeItem): array {
                        if (($sizeItem['size'] ?? null) === 'XL') {
                            $sizeItem['price'] = '425.000';
                        }

                        return $sizeItem;
                    })
                    ->all();
            }

            return $item;
        })
        ->all();

    $component
        ->fillForm([
            'price' => '350.000',
            'sizes' => $updatedMainSizes,
            'variants' => $updatedVariants,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $product->refresh()->price)->toBe(350000.0)
        ->and($sizeM->refresh()->getRawOriginal('price'))->toBeNull()
        ->and((float) $sizeL->refresh()->getRawOriginal('price'))->toBe(375000.0)
        ->and($variantSizeS->refresh()->getRawOriginal('price'))->toBeNull()
        ->and((float) $variantSizeXL->refresh()->getRawOriginal('price'))->toBe(425000.0);
});

test('edit marketplace product allows saving variant-only products without main sizes', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'price' => 180000,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Away',
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'M',
        'price' => 200000,
        'stock_quantity' => 6,
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->getKey()])
        ->assertFormSet(['price' => 180000])
        ->fillForm([
            'name_id' => 'Jersey Away Updated',
            'price' => '195.000',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->refresh()->name_id)->toBe('Jersey Away Updated')
        ->and((float) $product->price)->toBe(195000.0);
});

test('variant relation manager edit action loads and updates variant size prices accurately', function (): void {
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'price' => 220000,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Third Kit',
    ]);
    $variantSize = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'L',
        'price' => 260000,
        'stock_quantity' => 8,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(MarketplaceProductVariantsRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => EditMarketplaceProduct::class,
        ])
        ->mountTableAction('edit', $variant);

    $mountedSizes = collect($component->get('mountedActions.0.data.sizes') ?? [])->keyBy('size');

    expect((int) $mountedSizes->get('L')['price'])->toBe(260000);

    $updatedSizes = collect($component->get('mountedActions.0.data.sizes') ?? [])
        ->map(function (array $item): array {
            if (($item['size'] ?? null) === 'L') {
                $item['price'] = '290.000';
            }

            return $item;
        })
        ->all();

    $component
        ->setTableActionData(['sizes' => $updatedSizes])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect((float) $variantSize->refresh()->getRawOriginal('price'))->toBe(290000.0);
});

test('edit marketplace product supports base-stock products with alphanumeric sku and formatted price updates', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'name' => ['id' => 'Jersey Home SSB TopSkor 2026', 'en' => 'Jersey Home SSB TopSkor 2026'],
        'sku' => 'SKU-JERSEY-HOME-SSB-TOPSKOR-2026-71IYHOADGAHZ',
        'price' => 185000,
        'stock_quantity' => 15,
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->getKey()])
        ->assertFormSet([
            'sku' => 'SKU-JERSEY-HOME-SSB-TOPSKOR-2026-71IYHOADGAHZ',
            'price' => 185000,
        ])
        ->set('data.price', '185.000')
        ->set('data.is_active', false);

    expect($component->get('data.price'))->toBe('185.000');

    $component
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $product->refresh()->price)->toBe(185000.0)
        ->and($product->is_active)->toBeFalse()
        ->and($product->stock_quantity)->toBe(15);
});

test('create marketplace product generates sku after product name is entered and allows custom sku formats', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);

    $createPage = Livewire::actingAs($this->admin)
        ->test(CreateMarketplaceProduct::class)
        ->assertFormSet(['sku' => null])
        ->set('data.name_id', 'Jersey Latihan');

    $generatedSku = $createPage->get('data.sku');

    expect($generatedSku)->toMatch('/^SKU-JERSEY-LATIHAN-\d{8}$/');

    $createPage
        ->fillForm([
            'marketplace_category_id' => $category->id,
            'sort_order' => 1,
            'name_id' => 'Jersey Latihan',
            'sku' => 'CUSTOM-JRS-001',
            'price' => '185.000',
            'size_selection' => ['M'],
            'sizes' => [
                ['size' => 'M', 'price' => null, 'stock_quantity' => 10, 'is_active' => true],
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = MarketplaceProduct::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('sku', 'CUSTOM-JRS-001')
        ->firstOrFail();

    expect($created->name_id)->toBe('Jersey Latihan')
        ->and((float) $created->price)->toBe(185000.0);

    Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $created->getKey()])
        ->fillForm([
            'sku' => 'JRS/EDIT-99',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($created->refresh()->sku)->toBe('JRS/EDIT-99');
});
