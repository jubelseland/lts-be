<?php

namespace Database\Factories;

use App\Models\AchievementType;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AchievementType> */
class AchievementTypeFactory extends Factory
{
    protected $model = AchievementType::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'name' => fake()->randomElement(['Tournament', 'Leadership', 'Sportsmanship']), 'is_active' => true];
    }
}
