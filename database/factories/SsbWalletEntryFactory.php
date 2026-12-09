<?php

namespace Database\Factories;

use App\Models\SsbWallet;
use App\Models\SsbWalletEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SsbWalletEntry>
 */
class SsbWalletEntryFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'ssb_wallet_id' => SsbWallet::factory(),
            'tenant_id' => fn (array $attributes): string => (string) SsbWallet::query()->findOrFail($attributes['ssb_wallet_id'])->tenant_id,
            'direction' => SsbWalletEntry::DIRECTION_CREDIT,
            'amount' => 100_000,
            'balance_after' => 100_000,
            'source_type' => SsbWalletEntry::SOURCE_STUDENT_PAYMENT,
            'source_id' => fake()->uuid(),
            'description' => 'Pembayaran tagihan siswa',
            'meta' => null,
        ];
    }
}
