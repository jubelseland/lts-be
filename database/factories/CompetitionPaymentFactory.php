<?php

namespace Database\Factories;

use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CompetitionPayment>
 */
class CompetitionPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'competition_invoice_id' => CompetitionInvoice::factory(),
            'amount' => 10_000,
            'method' => CompetitionPaymentMethod::Cash,
            'status' => CompetitionPaymentStatus::Verified,
            'reference' => null,
            'proof_path' => null,
            'proof_original_name' => null,
            'proof_mime_type' => null,
            'proof_file_size' => null,
            'paid_at' => now(),
            'notes' => null,
            'recorded_by_lts_user_id' => null,
            'submitted_by_user_id' => null,
            'reviewed_by_lts_user_id' => null,
            'reviewed_at' => null,
            'rejection_reason' => null,
            'voided_at' => null,
            'voided_by_lts_user_id' => null,
            'void_reason' => null,
        ];
    }

    public function pendingVerification(): static
    {
        return $this->state(fn (array $attributes): array => [
            'method' => CompetitionPaymentMethod::BankTransfer,
            'status' => CompetitionPaymentStatus::PendingVerification,
            'proof_path' => 'competition-payment-proofs/' . $attributes['competition_invoice_id'] . '/pending-proof.pdf',
            'proof_original_name' => 'pending-proof.pdf',
            'proof_mime_type' => 'application/pdf',
            'proof_file_size' => 1_024,
            'submitted_by_user_id' => User::factory(),
        ]);
    }
}
