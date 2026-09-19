<?php

namespace Database\Factories;

use App\Models\AgeClass;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AgeClass> */
class AgeClassFactory extends Factory
{
    protected $model = AgeClass::class;

    public function definition(): array
    {
        $age = fake()->numberBetween(6, 18);

        return ['tenant_id' => Tenant::factory(), 'code' => 'U' . $age, 'name' => 'Under ' . $age, 'age' => $age, 'is_active' => true];
    }
}
