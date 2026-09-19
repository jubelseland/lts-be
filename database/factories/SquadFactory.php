<?php

namespace Database\Factories;

use App\Models\AgeClass;
use App\Models\Squad;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Squad> */
class SquadFactory extends Factory
{
    protected $model = Squad::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'age_class_id' => AgeClass::factory(), 'name' => fake()->word() . ' Squad', 'code' => fake()->unique()->bothify('SQ-##'), 'is_active' => true];
    }
}
