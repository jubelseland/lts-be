<?php

namespace Database\Factories;

use App\Enums\SubscriptionFeature;
use App\Models\SubscriptionPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPlan>
 */
class SubscriptionPlanFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'Paket ' . fake()->unique()->numberBetween(1, 100_000),
            'description' => null,
            'cycles' => [['months' => 1, 'price' => 100_000], ['months' => 12, 'price' => 1_000_000]],
            'trial_days' => 0,
            'features' => array_column(SubscriptionFeature::offered(), 'value'),
            'is_active' => true,
            'is_public' => true,
            'sort_order' => 10,
        ];
    }
}
