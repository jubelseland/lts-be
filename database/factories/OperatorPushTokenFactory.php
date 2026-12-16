<?php

namespace Database\Factories;

use App\Models\OperatorPushToken;
use App\Models\PlatformUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<OperatorPushToken> */
class OperatorPushTokenFactory extends Factory
{
    protected $model = OperatorPushToken::class;

    public function definition(): array
    {
        return [
            'owner_type' => PlatformUser::class,
            'owner_id' => PlatformUser::factory(),
            'firebase_installation_id' => Str::random(22),
            'is_active' => true,
            'last_used_at' => now(),
        ];
    }
}
