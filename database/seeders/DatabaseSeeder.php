<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            BootstrapTenantSeeder::class,
            SystemRoleSeeder::class,
            DevelopmentPlatformUserSeeder::class,
            DevelopmentAdminSeeder::class,
            DevelopmentRoleUsersSeeder::class,
            DevelopmentSecondTenantSeeder::class,
            PaymentMethodSeeder::class,
        ]);
    }
}
