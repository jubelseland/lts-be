<?php

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\Pages\EditMarketplaceProduct;
use App\Filament\App\Resources\MarketplaceProducts\Pages\ManageMarketplaceProducts;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceOrder;
use App\Models\MarketplaceOrderItem;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductSize;
use App\Models\MarketplaceProductVariant;
use App\Models\MarketplaceProductVariantSize;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MarketplaceProductService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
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

test('base stock shortcut updates the product size used by the marketplace api', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        'stock_quantity' => 0,
    ]);
    $productSize = MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'M',
        'stock_quantity' => 2,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceProducts::class)
        ->callAction(TestAction::make('addStock')->table($product), [
            'stock_type' => 'base',
            'product_size_id' => $productSize->id,
            'stock_quantity' => 5,
        ])
        ->assertNotified();

    expect($product->fresh()->stock_quantity)->toBe(0)
        ->and($productSize->fresh()->stock_quantity)->toBe(7);

    $buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $buyerToken = $buyer->createToken('base-stock-shortcut')->plainTextToken;

    $this->app['auth']->forgetGuards();
    $this->withToken($buyerToken)
        ->getJson('/api/v1/pwa/marketplace/products/' . $product->id)
        ->assertOk()
        ->assertJsonPath('data.stock_quantity', 7)
        ->assertJsonPath('data.total_stock_quantity', 7);

    $this->app['auth']->forgetGuards();
    $order = $this->withToken($buyerToken)
        ->postJson('/api/v1/pwa/marketplace/orders', [
            'items' => [[
                'product_id' => $product->id,
                'product_size_id' => $productSize->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated()
        ->json('data');

    expect($productSize->refresh()->stock_quantity)->toBe(6);

    $this->app['auth']->forgetGuards();
    $this->withToken($buyerToken)
        ->getJson('/api/v1/pwa/marketplace/products/' . $product->id)
        ->assertOk()
        ->assertJsonPath('data.stock_quantity', 6)
        ->assertJsonPath('data.total_stock_quantity', 6);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $afterCheckout = Livewire::actingAs($this->admin)->test(ManageMarketplaceProducts::class);
    $afterCheckoutRecord = $afterCheckout->instance()->getTableRecords()->firstWhere('id', $product->id);
    $afterCheckoutColumns = collect($afterCheckout->instance()->getTable()->getColumns())->keyBy(
        static fn (object $column): string => $column->getName(),
    );

    expect($afterCheckoutColumns['stock_quantity']->record($afterCheckoutRecord)->getState())->toBe(6);

    $this->app['auth']->forgetGuards();
    $this->withToken($buyerToken)
        ->postJson('/api/v1/pwa/marketplace/orders/' . $order['id'] . '/cancel')
        ->assertOk();

    expect($productSize->refresh()->stock_quantity)->toBe(7)
        ->and(fn (): ?bool => $productSize->delete())
        ->toThrow(LogicException::class, 'Ukuran dasar tidak dapat dihapus');

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($this->admin)->test(ManageMarketplaceProducts::class);
    $record = $component->instance()->getTableRecords()->firstWhere('id', $product->id);
    $columns = collect($component->instance()->getTable()->getColumns())->keyBy(
        static fn (object $column): string => $column->getName(),
    );

    expect($columns['stock_quantity']->record($record)->getState())->toBe(7);
});

test('marketplace product list no longer exposes a view page', function (): void {
    expect(MarketplaceProductResource::getPages())->not->toHaveKey('view');
});

test('marketplace products follow catalog order and newest creation order', function (): void {
    $catalogFirst = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'sort_order' => 1,
        'created_at' => now()->subDays(3),
        'updated_at' => now()->subDays(3),
    ]);
    $olderSamePosition = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'sort_order' => 2,
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);
    $newerSamePosition = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'sort_order' => 2,
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);

    expect(MarketplaceProductResource::getEloquentQuery()->pluck('id')->all())
        ->toEqual([$catalogFirst->id, $newerSamePosition->id, $olderSamePosition->id]);
});

test('marketplace product list eager loads catalog relationships and purchase counts', function (): void {
    $category = MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
    ]);

    $record = MarketplaceProductResource::getEloquentQuery()
        ->whereKey($product->getKey())
        ->firstOrFail();

    expect($record->relationLoaded('category'))->toBeTrue()
        ->and($record->relationLoaded('sizes'))->toBeTrue()
        ->and($record->relationLoaded('variants'))->toBeTrue()
        ->and(array_key_exists('order_items_count', $record->getAttributes()))->toBeTrue()
        ->and($record->order_items_count)->toBe(0);
});

test('products support bulk status changes', function (): void {
    $products = MarketplaceProduct::factory()->count(2)->create(['tenant_id' => $this->tenant->id]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceProducts::class)
        ->assertTableBulkActionExists('deactivateProducts')
        ->assertTableBulkActionVisible('deactivateProducts')
        ->callTableBulkAction('deactivateProducts', $products)
        ->assertNotified();

    expect(MarketplaceProduct::query()->whereKey($products->pluck('id'))->pluck('is_active')->unique()->all())
        ->toEqual([false]);
});

test('products with purchase history cannot be deleted', function (): void {
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id]);
    $order = MarketplaceOrder::factory()->create([
        'tenant_id' => $this->tenant->id,
        'buyer_user_id' => $this->admin->id,
    ]);
    MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => $order->id,
        'marketplace_product_id' => $product->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceProducts::class)
        ->assertTableActionVisible('delete', $product)
        ->assertTableActionDisabled('delete', $product);

    expect($product->fresh()->hasOrderItems())->toBeTrue()
        ->and(fn (): ?bool => $product->delete())
        ->toThrow(LogicException::class, 'Produk tidak dapat dihapus');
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
    $baseSize = MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $productWithVariants->id,
        'stock_quantity' => 0,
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
    $stockAction = $actions['addStock']->record($productWithVariantsRecord);
    $columns = collect($component->instance()->getTable()->getColumns())->keyBy(
        static fn (object $column): string => $column->getName(),
    );

    $variantStockColumn = $columns['variant_sizes_sum_stock_quantity']->record($productWithVariantsRecord);

    expect($stockAction->getBadge())->toBe('0')
        ->and($stockAction->getBadgeColor())->toBe('info')
        ->and($stockAction->isVisible())->toBeTrue()
        ->and($columns['stock_quantity']->getLabel())->toBe('Stok dasar')
        ->and($columns['stock_quantity']->isToggledHiddenByDefault())->toBeFalse()
        ->and($variantStockColumn->getState())->toBe('Stok habis')
        ->and($variantStockColumn->isBadge())->toBeFalse()
        ->and($variantStockColumn->getColor('Stok habis'))->toBe('info')
        ->and($component->html())->toContain('Stok habis')
        ->and($component->html())->toContain('Tidak ada varian');

    $stockAction->record($productWithoutVariantsRecord);
    $variantStockColumn->clearCachedState();
    $variantStockColumn->record($productWithoutVariantsRecord);

    expect($stockAction->getBadge())->toBe('0')
        ->and($stockAction->getBadgeColor())->toBe('info')
        ->and($stockAction->isVisible())->toBeTrue()
        ->and($variantStockColumn->getState())->toBe('Tidak ada varian')
        ->and($variantStockColumn->isBadge())->toBeFalse();

    $productWithVariants->update(['stock_quantity' => 4]);
    $baseSize->update(['stock_quantity' => 4]);
    $size->update(['stock_quantity' => 6]);
    $listedProduct = MarketplaceProductResource::getEloquentQuery()->whereKey($productWithVariants->getKey())->firstOrFail();

    $stockAction->record($listedProduct);
    $columns['stock_quantity']->clearCachedState();
    $variantStockColumn->clearCachedState();
    $columns['stock_quantity']->record($listedProduct);
    $variantStockColumn->record($listedProduct);

    expect($stockAction->getBadge())->toBe('10')
        ->and($stockAction->getBadgeColor())->toBe('gray')
        ->and($stockAction->isVisible())->toBeTrue()
        ->and($columns['stock_quantity']->record($listedProduct)->getState())->toBe(4)
        ->and($variantStockColumn->getState())->toBe('6');
});

test('stock modal always offers base stock and adds variant stock dynamically', function (): void {
    $product = MarketplaceProduct::factory()->create(['tenant_id' => $this->tenant->id]);
    MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => 'ALL_SIZE',
    ]);

    $stockTypeOptions = new ReflectionMethod(MarketplaceProductResource::class, 'stockTypeOptions');
    $stockTypeOptions->setAccessible(true);

    $withoutVariant = MarketplaceProductResource::getEloquentQuery()
        ->whereKey($product->id)
        ->firstOrFail();

    expect($stockTypeOptions->invoke(null, $withoutVariant))
        ->toEqual(['base' => 'Stok dasar']);

    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
    ]);

    $withVariant = MarketplaceProductResource::getEloquentQuery()
        ->whereKey($product->id)
        ->firstOrFail();

    expect($stockTypeOptions->invoke(null, $withVariant))
        ->toEqual([
            'base' => 'Stok dasar',
            'variant' => 'Stok varian',
        ]);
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

test('variant checkout keeps api and dashboard stock synchronized', function (): void {
    $buyer = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'stock_quantity' => 5,
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
    ]);
    $size = MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'stock_quantity' => 4,
    ]);
    $token = $buyer->createToken('marketplace-stock-sync')->plainTextToken;

    $orderResponse = $this->withToken($token)
        ->postJson('/api/v1/pwa/marketplace/orders', [
            'items' => [[
                'product_id' => $product->id,
                'variant_id' => $variant->id,
                'variant_size_id' => $size->id,
                'quantity' => 1,
            ]],
        ])
        ->assertCreated();

    expect($orderResponse->json('data.order_items.0.product.stock_quantity'))->toBe(3)
        ->and($orderResponse->json('data.order_items.0.product.total_stock_quantity'))->toBe(8)
        ->and($this->withToken($token)
            ->getJson('/api/v1/pwa/marketplace/products/' . $product->id)
            ->json('data.stock_quantity'))->toBe(3)
        ->and($this->withToken($token)
            ->getJson('/api/v1/pwa/marketplace/products/' . $product->id)
            ->json('data.total_stock_quantity'))->toBe(8)
        ->and(collect($this->withToken($token)
            ->getJson('/api/v1/pwa/marketplace/products')
            ->json('data'))
            ->firstWhere('id', $product->id)['total_stock_quantity'])->toBe(8);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($this->admin)->test(ManageMarketplaceProducts::class);
    $record = $component->instance()->getTableRecords()->firstWhere('id', $product->id);
    $columns = collect($component->instance()->getTable()->getColumns())->keyBy(
        static fn (object $column): string => $column->getName(),
    );

    expect($columns['stock_quantity']->record($record)->getState())->toBe(3)
        ->and($columns['variant_sizes_sum_stock_quantity']->record($record)->getState())->toBe('3');

    $orderId = $orderResponse->json('data.id');
    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/marketplace/orders/' . $orderId . '/cancel')
        ->assertOk();

    expect($size->refresh()->stock_quantity)->toBe(4)
        ->and(fn (): ?bool => $size->delete())
        ->toThrow(LogicException::class, 'Ukuran varian tidak dapat dihapus')
        ->and(fn (): ?bool => $variant->delete())
        ->toThrow(LogicException::class, 'Varian tidak dapat dihapus');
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

test('edit form fills translated product fields and existing image gallery', function (): void {
    Storage::fake('s3');
    Storage::disk('s3')->put('marketplace-products/existing.webp', 'fake-image');

    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => ['id' => 'Jersey Baru', 'en' => 'New Jersey'],
        'description' => ['id' => 'Deskripsi produk', 'en' => 'Product description'],
        'image_paths' => ['marketplace-products/existing.webp'],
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
        'image_paths' => ['marketplace-products/existing.webp'],
    ])
        ->and($sections)->toHaveCount(5)
        ->and($sections)->each->toBeInstanceOf(Section::class);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $editPage = Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->id]);
    $imageField = $editPage->instance()->form->getComponentByStatePath('image_paths');

    $editPage->assertFormSet(['image_paths' => ['marketplace-products/existing.webp']]);

    expect($imageField)
        ->toBeInstanceOf(FileUpload::class)
        ->and($imageField->isPreviewable())->toBeFalse()
        ->and($imageField->isMultiple())->toBeTrue();
});

test('the product gallery previews only photos picked in the form, since saved photos cannot be fetched from the media domain', function (): void {
    Storage::fake('s3');
    Storage::fake('tmp-for-tests');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'image_paths' => ['marketplace-products/existing.webp'],
    ]);

    $gallery = Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->id])
        ->instance()->form->getComponentByStatePath('image_paths');

    $gallery->state(['baru' => TemporaryUploadedFile::createFromLivewire('baru.jpg')]);
    $previewsNewPhotos = $gallery->isPreviewable();

    $gallery->state(['lama' => 'marketplace-products/existing.webp', 'baru' => TemporaryUploadedFile::createFromLivewire('tambahan.jpg')]);

    expect($previewsNewPhotos)->toBeTrue()
        ->and($gallery->isPreviewable())->toBeFalse();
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
