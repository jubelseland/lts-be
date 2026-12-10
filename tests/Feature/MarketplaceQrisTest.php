<?php

use App\Filament\App\Resources\MarketplaceQris\MarketplaceQrisResource;
use App\Filament\App\Resources\MarketplaceQris\Pages\ManageMarketplaceQris;
use App\Models\MarketplaceQris;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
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
});

test('deleting marketplace qris also deletes its s3 photo', function (): void {
    Storage::fake('s3');
    $path = 'marketplace/qris/qris.webp';
    Storage::disk('s3')->put($path, 'image');
    $qris = MarketplaceQris::query()->create([
        'tenant_id' => $this->tenant->id,
        'photo_qris' => $path,
    ]);

    $qris->delete();

    Storage::disk('s3')->assertMissing($path);
});

test('replacing marketplace qris also deletes the old s3 photo', function (): void {
    Storage::fake('s3');
    $oldPath = 'marketplace/qris/old.webp';
    $newPath = 'marketplace/qris/new.webp';
    Storage::disk('s3')->put($oldPath, 'old image');
    Storage::disk('s3')->put($newPath, 'new image');
    $qris = MarketplaceQris::query()->create([
        'tenant_id' => $this->tenant->id,
        'photo_qris' => $oldPath,
    ]);

    $qris->update(['photo_qris' => $newPath]);

    Storage::disk('s3')->assertMissing($oldPath);
    Storage::disk('s3')->assertExists($newPath);
});

test('marketplace qris create form is arranged and does not offer create another', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($this->admin)->test(ManageMarketplaceQris::class);
    $actionsMethod = new ReflectionMethod(ManageMarketplaceQris::class, 'getHeaderActions');
    $actionsMethod->setAccessible(true);
    $actions = collect($actionsMethod->invoke($component->instance()))->keyBy(
        static fn (object $action): string => $action->getName(),
    );
    $formComponents = MarketplaceQrisResource::formComponents();

    expect($actions)->toHaveKey('create')
        ->and($actions['create']->canCreateAnother())->toBeFalse()
        ->and($formComponents)->toHaveCount(1)
        ->and($formComponents[0])->toBeInstanceOf(Section::class)
        ->and($formComponents[0]->getHeading())->toBe('QRIS Marketplace')
        ->and($formComponents[0]->getDefaultChildComponents()[0])->toBeInstanceOf(FileUpload::class)
        ->and($formComponents[0]->getDefaultChildComponents()[0]->getPanelLayout())->toBe('compact');
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
