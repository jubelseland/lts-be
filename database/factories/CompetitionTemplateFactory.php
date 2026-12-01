<?php

namespace Database\Factories;

use App\Enums\CompetitionTemplateFormat;
use App\Models\CompetitionTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CompetitionTemplate>
 */
class CompetitionTemplateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => Str::slug(fake()->unique()->words(3, true), '_'),
            'name' => fake()->words(3, true),
            'format' => fake()->randomElement(CompetitionTemplateFormat::cases()),
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }
}
