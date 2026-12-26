<?php

namespace Database\Factories;

use App\Enums\MarketplaceCategoryType;
use App\Models\MarketplaceCategory;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MarketplaceCategory> */
class MarketplaceCategoryFactory extends Factory
{
    protected $model = MarketplaceCategory::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'name' => ['id' => 'Jersey', 'en' => 'Jersey'], 'sort_order' => 0, 'is_active' => true];
    }

    public function ofType(MarketplaceCategoryType $type): static
    {
        return $this->state(fn (): array => ['code' => $type->value, 'name' => $type->name()]);
    }
}
