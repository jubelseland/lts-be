<?php

namespace Database\Factories;

use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Student;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FinanceBill> */
class FinanceBillFactory extends Factory
{
    protected $model = FinanceBill::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'student_id' => Student::factory(), 'bill_type_id' => BillType::factory(), 'title' => 'Monthly Training Fee', 'original_amount' => 500000, 'discount_amount' => 0, 'amount_due' => 500000, 'issued_at' => now(), 'due_date' => now()->addMonth()->toDateString(), 'status' => 'issued', 'notes' => null];
    }
}
