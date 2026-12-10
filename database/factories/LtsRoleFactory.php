<?php

namespace Database\Factories;

use App\Models\LtsRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<LtsRole> */
class LtsRoleFactory extends Factory
{
    protected $model = LtsRole::class;

    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'key' => Str::slug($name),
            'name' => Str::title($name),
            'description' => null,
            'is_system' => false,
        ];
    }
}
