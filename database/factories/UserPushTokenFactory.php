<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\User;
use App\Models\UserPushToken;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserPushToken> */
class UserPushTokenFactory extends Factory
{
    protected $model = UserPushToken::class;

    public function definition(): array
    {
        return ['tenant_id' => Tenant::factory(), 'user_id' => User::factory(), 'token' => fake()->unique()->sha256(), 'platform' => 'android', 'client_type' => UserPushToken::CLIENT_PWA, 'is_active' => true, 'last_used_at' => now()];
    }
}
