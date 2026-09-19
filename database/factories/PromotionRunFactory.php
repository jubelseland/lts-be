<?php

namespace Database\Factories;

use App\Models\PromotionRun;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PromotionRun> */
class PromotionRunFactory extends Factory
{
    protected $model = PromotionRun::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'effective_date' => now()->startOfYear()->toDateString(), 'idempotency_key' => fake()->unique()->uuid(), 'executed_by' => User::factory(), 'executed_at' => now(), 'promoted_count' => 0, 'summary' => null, 'created_at' => now()];
    }
}
