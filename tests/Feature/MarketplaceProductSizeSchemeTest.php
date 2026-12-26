<?php

use App\Enums\MarketplaceCategoryType;
use App\Enums\MarketplaceSizeScheme;
use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\Pages\CreateMarketplaceProduct;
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
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $this->category = fn (MarketplaceCategoryType $type): MarketplaceCategory => MarketplaceCategory::factory()
        ->ofType($type)
        ->create(['tenant_id' => $this->tenant->id]);
    $this->product = fn (MarketplaceCategory $category, array $attributes = []): MarketplaceProduct => MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $category->id,
        ...$attributes,
    ]);
    $this->productSize = fn (MarketplaceProduct $product, string $size, int $stock = 5): MarketplaceProductSize => MarketplaceProductSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'size' => $size,
        'stock_quantity' => $stock,
    ]);
    $this->orderSize = fn (MarketplaceProductSize $size): MarketplaceOrderItem => MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => MarketplaceOrder::factory()->create([
            'tenant_id' => $this->tenant->id,
            'buyer_user_id' => $this->admin->id,
        ])->id,
        'marketplace_product_id' => $size->marketplace_product_id,
        'marketplace_product_size_id' => $size->id,
        'size_snapshot' => $size->size,
    ]);
});

test('each category type uses the size scheme that fits the product', function (MarketplaceCategoryType $type, MarketplaceSizeScheme $scheme, array $expectedSizes): void {
    expect($type->sizeScheme())->toBe($scheme)
        ->and(array_map('strval', array_keys($scheme->options())))->toBe($expectedSizes);
})->with([
    'jersey' => [MarketplaceCategoryType::Jersey, MarketplaceSizeScheme::Apparel, ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL', 'ALL_SIZE']],
    'jaket' => [MarketplaceCategoryType::JaketTraining, MarketplaceSizeScheme::Apparel, ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL', 'ALL_SIZE']],
    'sepatu' => [MarketplaceCategoryType::Sepatu, MarketplaceSizeScheme::Shoe, array_map('strval', range(28, 46))],
    'bola' => [MarketplaceCategoryType::Bola, MarketplaceSizeScheme::Ball, ['3', '4', '5']],
    'aksesori' => [MarketplaceCategoryType::Aksesori, MarketplaceSizeScheme::Accessory, ['S', 'M', 'L', 'XL', 'ALL_SIZE']],
    'merchandise' => [MarketplaceCategoryType::Merchandise, MarketplaceSizeScheme::OneSize, ['ALL_SIZE']],
]);

test('size labels read naturally for each scheme', function (): void {
    expect(MarketplaceSizeScheme::Ball->label('5'))->toBe('Size 5')
        ->and(MarketplaceSizeScheme::Shoe->label('40'))->toBe('40')
        ->and(MarketplaceSizeScheme::Apparel->label('ALL_SIZE'))->toBe('All Size')
        ->and(MarketplaceSizeScheme::displayLabel('ALL_SIZE'))->toBe('All Size')
        ->and(MarketplaceSizeScheme::displayLabel(null))->toBe('-');
});

test('product and variant sizes reject sizes that do not belong to the category', function (): void {
    $shoe = ($this->product)(($this->category)(MarketplaceCategoryType::Sepatu));
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $shoe->id,
    ]);

    expect(fn (): MarketplaceProductSize => ($this->productSize)($shoe, 'M'))
        ->toThrow(ValidationException::class, 'Ukuran M tidak tersedia untuk kategori produk ini.')
        ->and(fn (): MarketplaceProductVariantSize => MarketplaceProductVariantSize::factory()->create([
            'tenant_id' => $this->tenant->id,
            'marketplace_product_variant_id' => $variant->id,
            'size' => 'XL',
        ]))->toThrow(ValidationException::class)
        ->and(($this->productSize)($shoe, '40')->size)->toBe('40');
});

test('sizes saved before the category rule can still be updated', function (): void {
    $jersey = ($this->category)(MarketplaceCategoryType::Jersey);
    $product = ($this->product)($jersey);
    $legacySize = ($this->productSize)($product, 'M', 2);
    $product->update(['marketplace_category_id' => ($this->category)(MarketplaceCategoryType::Sepatu)->id]);

    $legacySize->refresh()->update(['stock_quantity' => 9, 'is_active' => false]);

    expect($legacySize->refresh()->stock_quantity)->toBe(9)
        ->and($legacySize->is_active)->toBeFalse();
});

test('sizes are kept in catalog order regardless of the order they were added', function (): void {
    $shoe = ($this->product)(($this->category)(MarketplaceCategoryType::Sepatu));

    foreach (['42', '38', '40', '39'] as $size) {
        ($this->productSize)($shoe, $size);
    }

    expect($shoe->sizes()->pluck('size')->all())->toBe(['38', '39', '40', '42'])
        ->and($shoe->sizes()->where('size', '38')->value('sort_order'))->toBe(11);
});

test('choosing a category shows its sizes and creates a shoe product with EU sizes', function (): void {
    $shoeCategory = ($this->category)(MarketplaceCategoryType::Sepatu);

    $page = Livewire::actingAs($this->admin)
        ->test(CreateMarketplaceProduct::class)
        ->set('data.marketplace_category_id', $shoeCategory->id);

    $options = $page->instance()->form->getComponent('size_selection')->getOptions();

    expect(array_map('strval', array_keys($options)))->toBe(array_map('strval', range(28, 46)));

    $page
        ->set('data.size_selection', ['41', '39'])
        ->fillForm([
            'name_id' => 'Sepatu Bola Junior',
            'sort_order' => 0,
            'price' => '350.000',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = MarketplaceProduct::query()->where('tenant_id', $this->tenant->id)->firstOrFail();

    expect($product->sizes()->pluck('size')->all())->toBe(['39', '41']);
});

test('switching category drops sizes that no longer fit and fills all size for merchandise', function (): void {
    $jersey = ($this->category)(MarketplaceCategoryType::Jersey);
    $shoeCategory = ($this->category)(MarketplaceCategoryType::Sepatu);
    $merchandise = ($this->category)(MarketplaceCategoryType::Merchandise);

    $page = Livewire::actingAs($this->admin)
        ->test(CreateMarketplaceProduct::class)
        ->set('data.marketplace_category_id', $jersey->id)
        ->set('data.size_selection', ['M', 'L'])
        ->assertSet('data.size_selection', ['M', 'L'])
        ->set('data.marketplace_category_id', $shoeCategory->id)
        ->assertSet('data.size_selection', [])
        ->assertNotified('Pilihan ukuran disesuaikan');

    expect($page->get('data.sizes'))->toBe([]);

    $page->set('data.marketplace_category_id', $merchandise->id)
        ->assertSet('data.size_selection', ['ALL_SIZE']);

    expect(array_column($page->get('data.sizes'), 'size'))->toBe(['ALL_SIZE']);
});

test('changing the size selection keeps existing size rows instead of recreating them', function (): void {
    $product = ($this->product)(($this->category)(MarketplaceCategoryType::Jersey));
    $medium = ($this->productSize)($product, 'M', 4);
    $large = ($this->productSize)($product, 'L', 6);

    Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->getKey()])
        ->set('data.size_selection', ['M', 'L', 'XL'])
        ->call('save')
        ->assertHasNoFormErrors();

    $sizes = $product->sizes()->get()->keyBy('size');

    expect($sizes->keys()->all())->toBe(['M', 'L', 'XL'])
        ->and($sizes['M']->id)->toBe($medium->id)
        ->and($sizes['M']->stock_quantity)->toBe(4)
        ->and($sizes['L']->id)->toBe($large->id);
});

test('a size that already has orders cannot be unchecked and the page does not error', function (): void {
    $product = ($this->product)(($this->category)(MarketplaceCategoryType::Jersey));
    $ordered = ($this->productSize)($product, 'M');
    $unused = ($this->productSize)($product, 'L');
    ($this->orderSize)($ordered);

    Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->getKey()])
        ->set('data.size_selection', [])
        ->assertSet('data.size_selection', ['M'])
        ->assertNotified('Ukuran sudah pernah dipesan')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->sizes()->pluck('id')->all())->toBe([$ordered->id])
        ->and(MarketplaceProductSize::query()->whereKey($unused->id)->exists())->toBeFalse();
});

test('a category used by products can only switch to a category with the same size scheme', function (): void {
    $category = ($this->category)(MarketplaceCategoryType::Jersey);
    ($this->product)($category);

    $category->update(['code' => MarketplaceCategoryType::Kaos->value]);

    expect($category->refresh()->code)->toBe('kaos')
        ->and(fn (): bool => $category->update(['code' => MarketplaceCategoryType::Sepatu->value]))
        ->toThrow(ValidationException::class, 'hanya bisa diganti ke kategori dengan jenis ukuran yang sama');

    $unusedCategory = ($this->category)(MarketplaceCategoryType::Bola);
    $unusedCategory->update(['code' => MarketplaceCategoryType::Sepatu->value]);

    expect($unusedCategory->refresh()->code)->toBe('sepatu');
});

test('variant-only products neither double count stock nor offer unsellable base stock', function (): void {
    $product = ($this->product)(($this->category)(MarketplaceCategoryType::Jersey), ['stock_quantity' => 0]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'M',
        'stock_quantity' => 6,
    ]);

    $component = Livewire::actingAs($this->admin)->test(ManageMarketplaceProducts::class);
    $record = MarketplaceProductResource::getEloquentQuery()->whereKey($product->id)->firstOrFail();
    $stockAction = collect($component->instance()->getTable()->getRecordActions())
        ->first(fn (object $action): bool => $action->getName() === 'addStock')
        ->record($record);
    $stockTypeOptions = new ReflectionMethod(MarketplaceProductResource::class, 'stockTypeOptions');

    expect($stockAction->getBadge())->toBe('6')
        ->and($stockTypeOptions->invoke(null, $record))->toBe(['variant' => 'Stok varian']);
});

test('variants inside a shoe product use the shoe sizes of the product category', function (): void {
    $product = ($this->product)(($this->category)(MarketplaceCategoryType::Sepatu));
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'name' => 'Hitam',
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => '40',
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->getKey()])
        ->set("data.variants.record-{$variant->id}.size_selection", ['41', '40'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($variant->sizes()->pluck('size')->all())->toBe(['40', '41']);
});

test('a variant that already has orders cannot be removed from the product form', function (): void {
    $product = ($this->product)(($this->category)(MarketplaceCategoryType::Jersey));
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
    ]);
    MarketplaceProductVariantSize::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_variant_id' => $variant->id,
        'size' => 'M',
    ]);
    MarketplaceOrderItem::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_order_id' => MarketplaceOrder::factory()->create([
            'tenant_id' => $this->tenant->id,
            'buyer_user_id' => $this->admin->id,
        ])->id,
        'marketplace_product_id' => $product->id,
        'marketplace_product_variant_id' => $variant->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(EditMarketplaceProduct::class, ['record' => $product->getKey()])
        ->callAction(TestAction::make('delete')->schemaComponent('variants', 'form')->arguments(['item' => "record-{$variant->id}"]))
        ->assertNotified('Varian tidak dapat dihapus')
        ->assertSet("data.variants.record-{$variant->id}.name", $variant->name)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(MarketplaceProductVariant::query()->whereKey($variant->id)->exists())->toBeTrue();
});
