<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\AnnouncementTarget;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AnnouncementTarget> */
class AnnouncementTargetFactory extends Factory
{
    protected $model = AnnouncementTarget::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'announcement_id' => Announcement::factory(), 'target_type' => 'all', 'target_id' => null, 'created_at' => now()];
    }
}
