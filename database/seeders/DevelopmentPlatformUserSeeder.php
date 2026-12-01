<?php

namespace Database\Seeders;

use App\Models\PlatformUser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DevelopmentPlatformUserSeeder extends Seeder
{
    public function run(): void
    {
        PlatformUser::query()->updateOrCreate(
            ['email' => env('SSB_DEV_PLATFORM_EMAIL', 'platform@gmail.com')],
            [
                'name' => 'Development Platform User',
                'password' => Hash::make(env('SSB_DEV_PLATFORM_PASSWORD', 'password')),
                'is_active' => true,
            ],
        );
    }
}
