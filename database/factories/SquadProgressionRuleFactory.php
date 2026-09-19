<?php

namespace Database\Factories;

use App\Models\Squad;
use App\Models\SquadProgressionRule;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SquadProgressionRule> */
class SquadProgressionRuleFactory extends Factory
{
    protected $model = SquadProgressionRule::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'from_squad_id' => Squad::factory(), 'to_squad_id' => Squad::factory(), 'is_active' => true];
    }
}
