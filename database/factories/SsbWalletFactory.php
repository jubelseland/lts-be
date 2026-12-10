<?php

namespace Database\Factories;

use App\Models\SsbWallet;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SsbWallet>
 */
class SsbWalletFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'balance_amount' => 0,
        ];
    }
}
