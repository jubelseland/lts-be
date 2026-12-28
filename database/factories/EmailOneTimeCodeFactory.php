<?php

namespace Database\Factories;

use App\Enums\OneTimeCodePurpose;
use App\Models\EmailOneTimeCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<EmailOneTimeCode>
 */
class EmailOneTimeCodeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purpose' => OneTimeCodePurpose::PasswordReset,
            'email' => fake()->unique()->safeEmail(),
            'code_hash' => Hash::make('123456'),
            'failed_attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'consumed_at' => null,
        ];
    }

    public function withCode(string $code): static
    {
        return $this->state(fn (): array => ['code_hash' => Hash::make($code)]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }

    public function consumed(): static
    {
        return $this->state(fn (): array => ['consumed_at' => now()]);
    }
}
