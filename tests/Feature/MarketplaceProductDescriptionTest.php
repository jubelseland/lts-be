<?php

use App\Filament\App\Resources\MarketplaceProducts\MarketplaceProductResource;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\RichEditorStorage;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(
        Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'),
    );
});

test('product detail form uses the shared rich editor image pipeline', function (): void {
    $infoSection = collect(MarketplaceProductResource::formComponents())
        ->first(fn (object $component): bool => $component instanceof Section);
    $infoGrid = collect($infoSection?->getDefaultChildComponents() ?? [])
        ->first(fn (object $component): bool => $component instanceof Grid);
    $editor = collect($infoGrid?->getDefaultChildComponents() ?? [])
        ->first(fn (object $component): bool => $component instanceof RichEditor);

    expect($editor)
        ->toBeInstanceOf(RichEditor::class)
        ->and($editor->getFileAttachmentsDiskName())->toBe('s3')
        ->and($editor->getFileAttachmentsDirectory())->toBe('rich-editor/marketplace-products')
        ->and($editor->getFileAttachmentsVisibility())->toBe('public');
});

test('product detail images are optimized to webp and removed when no longer used', function (): void {
    Storage::fake('s3');
    $oldPath = RichEditorStorage::store(
        UploadedFile::fake()->image('size-chart.png'),
        'rich-editor/marketplace-products',
    );
    $newPath = RichEditorStorage::store(
        UploadedFile::fake()->image('measurement-guide.jpg'),
        'rich-editor/marketplace-products',
    );

    expect($oldPath)->toEndWith('.webp')
        ->and($newPath)->toEndWith('.webp');
    Storage::disk('s3')->assertExists($oldPath);
    Storage::disk('s3')->assertExists($newPath);

    $product = MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => MarketplaceCategory::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'description' => ['id' => '<p><img src="' . $oldPath . '"></p>'],
    ]);

    $product->update([
        'description' => ['id' => '<p><img src="' . $newPath . '"></p>'],
    ]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);

    $product->delete();

    Storage::disk('s3')->assertMissing($newPath);
});
test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
