<?php

namespace Database\Factories;

use App\Enums\CanonicalIdentityKind;
use App\Models\CanonicalIdentity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CanonicalIdentity>
 */
class CanonicalIdentityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'identity_kind' => CanonicalIdentityKind::Person,
        ];
    }
}
