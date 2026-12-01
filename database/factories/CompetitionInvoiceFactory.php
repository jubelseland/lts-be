<?php

namespace Database\Factories;

use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionInvoice>
 */
class CompetitionInvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_entry_id' => CompetitionEntry::factory(),
            'invoice_number' => 'LTS-' . fake()->year() . '-' . strtoupper(fake()->bothify('????????')),
            'amount' => 100_000,
            'issued_at' => now(),
            'due_at' => null,
            'cancelled_at' => null,
            'cancelled_by_lts_user_id' => null,
            'cancellation_reason' => null,
            'notes' => null,
            'created_by_lts_user_id' => null,
        ];
    }
}
