<?php

namespace Database\Factories;

use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FinancePaymentAttempt> */
class FinancePaymentAttemptFactory extends Factory
{
    protected $model = FinancePaymentAttempt::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'finance_bill_id' => FinanceBill::factory(), 'provider' => 'offline', 'channel' => 'transfer', 'external_reference' => null, 'idempotency_key' => fake()->unique()->uuid(), 'amount' => 500000, 'status' => 'pending', 'expires_at' => now()->addDay(), 'callback_payload' => null];
    }
}
