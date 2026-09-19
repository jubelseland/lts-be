<?php

use App\Filament\App\Resources\MarketplaceProducts\Pages\CreateMarketplaceProduct;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;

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
