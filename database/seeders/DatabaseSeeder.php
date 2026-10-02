<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $seeders = [
            PermissionSeeder::class,
            BootstrapTenantSeeder::class,
            SystemRoleSeeder::class,
            DevelopmentPlatformUserSeeder::class,
            DevelopmentAdminSeeder::class,
            DevelopmentRoleUsersSeeder::class,
            DevelopmentSecondTenantSeeder::class,
            PaymentMethodSeeder::class,
        ];

        if (! app()->runningUnitTests()) {
            $seeders[] = DevelopmentFeatureDataSeeder::class;
        }

        $this->call($seeders);
    }
}
