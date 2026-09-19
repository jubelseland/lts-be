<?php

namespace Database\Factories;

use App\Models\BillingRule;
use App\Models\BillType;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BillingRule> */
class BillingRuleFactory extends Factory
{
    protected $model = BillingRule::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'bill_type_id' => BillType::factory(), 'age_class_id' => null, 'squad_id' => null, 'amount' => 500000, 'starts_on' => now()->startOfYear()->toDateString(), 'ends_on' => now()->endOfYear()->toDateString(), 'is_active' => true];
    }
}
