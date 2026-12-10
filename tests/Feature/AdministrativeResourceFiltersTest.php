<?php

use App\Filament\App\Resources\MarketplaceCategories\Pages\ManageMarketplaceCategories;
use App\Filament\App\Resources\Scholarships\Pages\ManageScholarships;
use App\Models\MarketplaceCategory;
use App\Models\MarketplaceProduct;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('scholarships can be filtered by active status and discount type', function (): void {
    $matchingScholarship = Scholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => true,
        'discount_type' => 'percentage',
    ]);
    $inactiveScholarship = Scholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => false,
        'discount_type' => 'percentage',
    ]);
    $differentTypeScholarship = Scholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'is_active' => true,
        'discount_type' => 'fixed',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageScholarships::class)
        ->assertTableFilterExists('is_active')
        ->assertTableFilterExists('discount_type')
        ->filterTable('is_active', '1')
        ->filterTable('discount_type', 'percentage')
        ->assertCanSeeTableRecords([$matchingScholarship])
        ->assertCanNotSeeTableRecords([$inactiveScholarship, $differentTypeScholarship]);
});

test('marketplace categories can be searched and filtered by status and product usage', function (): void {
    $usedCategory = MarketplaceCategory::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => ['id' => 'Jersey Tim', 'en' => 'Team Jersey'],
        'is_active' => true,
    ]);
    $unusedCategory = MarketplaceCategory::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => ['id' => 'Aksesori Khusus', 'en' => 'Special Accessories'],
        'is_active' => true,
    ]);
    MarketplaceProduct::factory()->create([
        'tenant_id' => $this->tenant->id,
        'marketplace_category_id' => $usedCategory->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageMarketplaceCategories::class)
        ->assertTableFilterExists('is_active')
        ->assertTableFilterExists('product_usage')
        ->searchTable('Jersey')
        ->assertCanSeeTableRecords([$usedCategory])
        ->assertCanNotSeeTableRecords([$unusedCategory])
        ->searchTable(null)
        ->filterTable('is_active', '1')
        ->filterTable('product_usage', 'unused')
        ->assertCanNotSeeTableRecords([$usedCategory])
        ->assertCanSeeTableRecords([$unusedCategory]);
});
