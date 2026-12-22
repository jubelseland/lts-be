<?php

namespace Database\Factories;

use App\Models\SsbWallet;
use App\Models\SsbWithdrawal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SsbWithdrawal>
 */
class SsbWithdrawalFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'ssb_wallet_id' => SsbWallet::factory(),
            'tenant_id' => fn (array $attributes): string => (string) SsbWallet::query()->findOrFail($attributes['ssb_wallet_id'])->tenant_id,
            'amount' => 100_000,
            'status' => SsbWithdrawal::STATUS_REQUESTED,
            'source' => SsbWithdrawal::SOURCE_MANUAL,
            'bank_name' => 'Bank Contoh',
            'account_number' => '1234567890',
            'account_holder_name' => 'SSB Contoh',
        ];
    }

    public function automatic(): static
    {
        return $this->state(['source' => SsbWithdrawal::SOURCE_AUTO]);
    }
}
