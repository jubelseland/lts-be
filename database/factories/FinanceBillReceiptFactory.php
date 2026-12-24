<?php

namespace Database\Factories;

use App\Models\FinanceBill;
use App\Models\FinanceBillReceipt;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FinanceBillReceipt> */
class FinanceBillReceiptFactory extends Factory
{
    protected $model = FinanceBillReceipt::class;

    public function definition(): array
    {
        return [
            'finance_bill_id' => FinanceBill::factory()->state(['status' => 'paid']),
            'tenant_id' => fn (array $attributes): ?string => FinanceBill::query()->whereKey($attributes['finance_bill_id'])->value('tenant_id'),
            'receipt_number' => 'KW/' . now()->format('Y/m') . '/' . str_pad((string) fake()->unique()->numberBetween(1, 999), 3, '0', STR_PAD_LEFT),
            'issued_at' => now(),
        ];
    }
}
