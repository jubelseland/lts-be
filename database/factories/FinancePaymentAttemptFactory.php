<?php

namespace Database\Factories;

use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FinancePaymentAttempt> */
class FinancePaymentAttemptFactory extends Factory
{
    protected $model = FinancePaymentAttempt::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'finance_bill_id' => FinanceBill::factory(), 'payment_method_id' => PaymentMethod::factory(), 'provider' => 'offline', 'external_reference' => null, 'amount' => 500000, 'status' => 'pending', 'expires_at' => now()->addDay(), 'callback_payload' => null];
    }
}
