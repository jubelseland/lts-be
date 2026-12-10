<?php

namespace Database\Factories;

use App\Models\Competition;
use App\Models\CompetitionExpense;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionExpense>
 */
class CompetitionExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_id' => Competition::factory(),
            'description' => fake()->sentence(4),
            'amount' => 10_000,
            'occurred_on' => today(),
            'payee' => null,
            'reference' => null,
            'notes' => null,
            'recorded_by_lts_user_id' => null,
            'voided_at' => null,
            'voided_by_lts_user_id' => null,
            'void_reason' => null,
        ];
    }
}
