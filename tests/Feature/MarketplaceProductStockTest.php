<?php

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\Pages\EditMarketplaceProduct;
use App\Filament\App\Resources\MarketplaceProducts\Pages\ManageMarketplaceProducts;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MarketplaceProductService;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
    $this->actingAs($this->admin);
});

test('stock shortcuts add to existing product and variant stock', function (): void {
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'stock_quantity' => 4,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
    ]);
    $size = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'stock_quantity' => 3,
    ]);

    $service = app(MarketplaceProductService::class);

    $service->addStock($this->admin, $product, 6);
    $service->addVariantSizeStock($this->admin, $size, 7);

    expect($product->refresh()->stock_quantity)->toBe(10)
        ->and($size->refresh()->stock_quantity)->toBe(10);
});

test('marketplace product list no longer exposes a view page', function (): void {
    expect(MarketplaceProductResource::getPages())->not->toHaveKey('view');
});

test('stock badges distinguish base stock, variants, and empty variant stock', function (): void {
    $productWithoutVariants = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'stock_quantity' => 0,
    ]);
    $productWithVariants = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'stock_quantity' => 0,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $productWithVariants->id,
    ]);
    $size = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'stock_quantity' => 0,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($this->admin)->test(ManageMarketplaceProducts::class);
    $listedProducts = $component->instance()->getTableRecords()->keyBy(
        static fn (MarketplaceProduct $record): string => $record->getKey(),
    );
    $actions = collect($component->instance()->getTable()->getRecordActions())->keyBy(
        static fn (object $action): string => $action->getName(),
    );

    $productWithoutVariantsRecord = $listedProducts[$productWithoutVariants->getKey()];
    $productWithVariantsRecord = $listedProducts[$productWithVariants->getKey()];
    $productStockAction = $actions['addProductStock']->record($productWithVariantsRecord);
    $variantStockAction = $actions['updateVariantStock']->record($productWithVariantsRecord);
    $columns = collect($component->instance()->getTable()->getColumns())->keyBy(
        static fn (object $column): string => $column->getName(),
    );

    $variantStockColumn = $columns['variant_sizes_sum_stock_quantity']->record($productWithVariantsRecord);

    expect($productStockAction->getBadge())->toBe('0')
        ->and($productStockAction->getBadgeColor())->toBe('info')
        ->and($variantStockAction->getBadge())->toBe('0')
        ->and($variantStockAction->getBadgeColor())->toBe('info')
        ->and($columns['stock_quantity']->getLabel())->toBe('Stok dasar')
        ->and($columns['stock_quantity']->isToggledHiddenByDefault())->toBeFalse()
        ->and($variantStockColumn->getState())->toBe('Stok habis')
        ->and($variantStockColumn->isBadge())->toBeFalse()
        ->and($variantStockColumn->getColor('Stok habis'))->toBe('info')
        ->and($component->html())->toContain('Stok habis')
        ->and($component->html())->toContain('Tidak ada varian');

    $variantStockAction->record($productWithoutVariantsRecord);
    $variantStockColumn->clearCachedState();
    $variantStockColumn->record($productWithoutVariantsRecord);

    expect($variantStockAction->getBadge())->toBeNull()
        ->and($variantStockAction->getBadgeColor())->toBe('gray')
        ->and($variantStockColumn->getState())->toBe('Tidak ada varian')
        ->and($variantStockColumn->isBadge())->toBeFalse();

    $productWithVariants->update(['stock_quantity' => 4]);
    $size->update(['stock_quantity' => 6]);
    $listedProduct = MarketplaceProductResource::getEloquentQuery()->whereKey($productWithVariants->getKey())->firstOrFail();

    $productStockAction->record($listedProduct);
    $variantStockAction->record($listedProduct);
    $variantStockColumn->clearCachedState();
    $variantStockColumn->record($listedProduct);

    expect($productStockAction->getBadge())->toBe('4')
        ->and($productStockAction->getBadgeColor())->toBe('gray')
        ->and($variantStockAction->getBadge())->toBe('6')
        ->and($variantStockAction->getBadgeColor())->toBe('gray')
        ->and($variantStockColumn->getState())->toBe('6');
});

test('marketplace product query exposes total variant stock under the table column attribute', function (): void {
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'stock_quantity' => 8,
    ]);

    $listedProduct = MarketplaceProductResource::getEloquentQuery()->whereKey($product->id)->firstOrFail();

    expect($listedProduct->variant_sizes_sum_stock_quantity)->toBe(8);
});

test('variant stock shortcut options include the current stock', function (): void {
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Jersey Home',
    ]);
    $size = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'M',
        'stock_quantity' => 12,
    ]);

    $method = new ReflectionMethod(MarketplaceProductResource::class, 'variantSizeOptions');
    $method->setAccessible(true);

    expect($method->invoke(null, $product))->toMatchArray([
        $size->getKey() => 'Jersey Home - M (Stok: 12)',
    ]);
});

test('edit form fills translated product fields and existing image path', function (): void {
    Storage::fake('s3');
    Storage::disk('s3')->put('marketplace-products/existing.webp', 'fake-image');

    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => ['id' => 'Jersey Baru', 'en' => 'New Jersey'],
        'description' => ['id' => 'Deskripsi produk', 'en' => 'Product description'],
        'image_path' => 'marketplace-products/existing.webp',
    ]);

    $sections = array_values(array_filter(
        MarketplaceProductResource::formComponents(),
        fn (object $component): bool => $component instanceof Section,
    ));

    $page = app(EditMarketplaceProduct::class);
    $page->record = $product;
    $method = new ReflectionMethod(EditMarketplaceProduct::class, 'mutateFormDataBeforeFill');
    $method->setAccessible(true);

    $data = $method->invoke($page, $product->attributesToArray());

    expect($data)->toMatchArray([
        'name_id' => 'Jersey Baru',
        'description_id' => 'Deskripsi produk',
        'image_path' => 'marketplace-products/existing.webp',
    ])
        ->and($sections)->toHaveCount(4)
        ->and($sections)->each->toBeInstanceOf(Section::class);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $editPage = Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->id]);
    $imageField = $editPage->instance()->form->getComponentByStatePath('image_path');

    $editPage->assertFormSet(['image_path' => 'marketplace-products/existing.webp']);

    expect($imageField)
        ->toBeInstanceOf(FileUpload::class)
        ->and($imageField->isPreviewable())->toBeFalse();
});

test('replacing product and variant images deletes the old s3 files', function (): void {
    Storage::fake('s3');
    $oldProductPath = 'marketplace-products/old-product.webp';
    $oldVariantPath = 'marketplace-product-variants/old-variant.webp';
    Storage::disk('s3')->put($oldProductPath, 'old product');
    Storage::disk('s3')->put($oldVariantPath, 'old variant');
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'image_path' => $oldProductPath,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'image_path' => $oldVariantPath,
    ]);

    $product->update(['image_path' => 'marketplace-products/new-product.webp']);
    $variant->update(['image_path' => 'marketplace-product-variants/new-variant.webp']);

    Storage::disk('s3')->assertMissing($oldProductPath);
    Storage::disk('s3')->assertMissing($oldVariantPath);
});

test('deleting a product deletes its product and variant images from s3', function (): void {
    Storage::fake('s3');
    $productPath = 'marketplace-products/product.webp';
    $variantPath = 'marketplace-product-variants/variant.webp';
    Storage::disk('s3')->put($productPath, 'product');
    Storage::disk('s3')->put($variantPath, 'variant');
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'image_path' => $productPath,
    ]);
    MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'image_path' => $variantPath,
    ]);

    $product->delete();

    Storage::disk('s3')->assertMissing($productPath);
    Storage::disk('s3')->assertMissing($variantPath);
});
