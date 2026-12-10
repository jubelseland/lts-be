<?php

namespace Database\Factories;

use App\Models\LtsPermission;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LtsPermission> */
class LtsPermissionFactory extends Factory
{
    protected $model = LtsPermission::class;

    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2) . '.view',
            'label' => fake()->words(3, true),
            'permission_group' => 'Testing',
            'description' => null,
        ];
    }
}
