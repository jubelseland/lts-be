<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Role> */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'code' => fake()->unique()->slug(2), 'name' => fake()->jobTitle(), 'is_system' => false];
    }
}
