<?php

namespace Database\Factories;

use App\Models\SsbPayoutAccount;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SsbPayoutAccount>
 */
class SsbPayoutAccountFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'bank_name' => 'Bank Contoh',
            'account_number' => (string) fake()->numerify('##########'),
            'account_holder_name' => 'SSB Contoh',
        ];
    }
}
