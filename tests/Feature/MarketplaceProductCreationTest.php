<?php

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Filament\App\Resources\MarketplaceProducts\Pages\CreateMarketplaceProduct;
use App\Models\MarketplaceProduct;
use App\Models\MarketplaceProductVariant;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('creating a marketplace product assigns the authenticated user tenant', function (): void {
    $this->actingAs($this->admin);

    $page = app(CreateMarketplaceProduct::class);
    $method = new ReflectionMethod(CreateMarketplaceProduct::class, 'mutateFormDataBeforeCreate');
    $method->setAccessible(true);

    $data = $method->invoke($page, [
        'marketplace_category_id' => 'category-id',
        'name_id' => 'Jersey Latihan',
        'price' => '50000',
    ]);

    expect($data)->toMatchArray([
        'marketplace_category_id' => 'category-id',
        'name_id' => 'Jersey Latihan',
        'price' => '50000',
        'tenant_id' => $this->tenant->id,
    ]);
});

test('product and variant galleries accept any number of photos and keep the first photo as primary', function (): void {
    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'image_paths' => [
            'marketplace-products/front.webp',
            'marketplace-products/back.webp',
        ],
    ]);
    $variant = MarketplaceProductVariant::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_product_id' => $product->id,
        'image_paths' => [
            'marketplace-product-variants/front.webp',
            'marketplace-product-variants/side.webp',
            'marketplace-product-variants/back.webp',
        ],
    ]);

    $variantGallery = collect(MarketplaceProductResource::variantFormComponents())
        ->first(fn (object $component): bool => $component->getName() === 'image_paths');
    $galleryFactory = new ReflectionMethod(MarketplaceProductResource::class, 'galleryUpload');
    $galleryFactory->setAccessible(true);
    $productGallery = $galleryFactory->invoke(null, 'image_paths', 'Galeri', 'marketplace-products', 'Opsional.');

    expect($product->refresh()->image_paths)->toHaveCount(2)
        ->and($product->image_path)->toBe('marketplace-products/front.webp')
        ->and($variant->refresh()->image_paths)->toHaveCount(3)
        ->and($variant->image_path)->toBe('marketplace-product-variants/front.webp')
        ->and($productGallery)->toBeInstanceOf(FileUpload::class)
        ->and($productGallery->isMultiple())->toBeTrue()
        ->and($productGallery->getMaxFiles())->toBeNull()
        ->and($variantGallery)->toBeInstanceOf(FileUpload::class)
        ->and($variantGallery->isMultiple())->toBeTrue()
        ->and($variantGallery->getMaxFiles())->toBeNull();
});
