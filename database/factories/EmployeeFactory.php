<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'user_id' => null, 'employee_number' => fake()->unique()->numerify('EMP-#####'), 'full_name' => fake()->name(), 'phone' => fake()->unique()->numerify('+6281#########'), 'address' => fake()->address(), 'birth_date' => fake()->dateTimeBetween('-55 years', '-20 years')->format('Y-m-d'), 'join_date' => fake()->dateTimeBetween('-5 years', 'now')->format('Y-m-d'), 'employment_status' => 'active', 'is_active' => true];
    }
}
