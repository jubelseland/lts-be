<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Announcement> */
class AnnouncementFactory extends Factory
{
    protected $model = Announcement::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'created_by' => User::factory(), 'title' => ['id' => 'Pengumuman Development', 'en' => 'Development Announcement'], 'content' => ['id' => 'Konten pengumuman development.', 'en' => 'Development announcement content.'], 'attachment_path' => null, 'status' => 'draft', 'published_at' => null, 'expires_at' => null];
    }
}
