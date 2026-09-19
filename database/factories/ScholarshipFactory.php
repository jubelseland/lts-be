<?php

namespace Database\Factories;

use App\Models\Scholarship;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Scholarship> */
class ScholarshipFactory extends Factory
{
    protected $model = Scholarship::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'name' => 'Development Scholarship', 'discount_type' => 'fixed', 'discount_value' => 100000, 'is_active' => true, 'notes' => null];
    }
}
