<?php

namespace Database\Factories;

use App\Models\PlatformQris;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformQris>
 */
class PlatformQrisFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => 'QRIS Pembayaran Tagihan',
            'merchant_name' => 'Liga TopSkor Platform',
            'nmid' => null,
            'photo_qris' => 'platform/qris/' . fake()->uuid() . '.png',
            'instructions' => null,
            'is_active' => true,
            'usages' => ['student_bill'],
        ];
    }
}
