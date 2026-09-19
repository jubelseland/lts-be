<?php

namespace Database\Factories;

use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FinancePayment> */
class FinancePaymentFactory extends Factory
{
    protected $model = FinancePayment::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'finance_bill_id' => FinanceBill::factory(), 'payment_attempt_id' => FinancePaymentAttempt::factory(), 'amount_paid' => 500000, 'fee_amount' => 0, 'paid_at' => now(), 'settled_at' => now()];
    }
}
