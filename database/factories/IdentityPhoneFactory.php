<?php

namespace Database\Factories;

use App\Enums\PhoneClaimStatus;
use App\Models\CanonicalIdentity;
use App\Models\IdentityPhone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IdentityPhone>
 */
class IdentityPhoneFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'canonical_identity_id' => CanonicalIdentity::factory(),
            'phone_e164' => '+6281234567890',
            'original_input' => '+6281234567890',
            'region' => null,
            'claim_status' => PhoneClaimStatus::Active,
            'is_primary' => true,
        ];
    }
}
