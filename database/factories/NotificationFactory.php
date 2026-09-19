<?php

namespace Database\Factories;

use App\Models\Notification;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Notification> */
class NotificationFactory extends Factory
{
    protected $model = Notification::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'user_id' => User::factory(), 'type' => 'announcement', 'title' => ['id' => 'Notifikasi', 'en' => 'Notification'], 'message' => ['id' => 'Pesan notifikasi.', 'en' => 'Notification message.'], 'data' => null, 'source_type' => null, 'source_id' => null, 'read_at' => null, 'created_at' => now()];
    }
}
