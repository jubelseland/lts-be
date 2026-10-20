<?php

namespace Database\Factories;

use App\Models\HealthPartner;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HealthPartner> */
class HealthPartnerFactory extends Factory
{
    protected $model = HealthPartner::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'name' => 'Development Health Clinic', 'facility_type' => 'clinic', 'phone' => fake()->unique()->numerify('+6281#########'), 'address' => fake()->address(), 'operating_hours' => '08:00-17:00', 'is_active' => true, 'notes' => null];
    }
}
