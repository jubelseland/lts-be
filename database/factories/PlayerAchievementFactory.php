<?php

namespace Database\Factories;

use App\Models\AchievementType;
use App\Models\PlayerAchievement;
use App\Models\Student;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PlayerAchievement> */
class PlayerAchievementFactory extends Factory
{
    protected $model = PlayerAchievement::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'type' => PlayerAchievement::TYPE_INDIVIDUAL, 'student_id' => Student::factory(), 'squad_id' => null, 'achievement_type_id' => AchievementType::factory(), 'title' => fake()->sentence(3), 'level' => 'Regional', 'organizer' => fake()->company(), 'location' => null, 'achievement_date' => now()->toDateString(), 'rank' => '1st', 'certificate_path' => null, 'notes' => null];
    }
}
