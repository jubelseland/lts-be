<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            PaymentMethodSeeder::class,
            LtsAuthorizationSeeder::class,
            CompetitionTemplateSeeder::class,
        ]);

        if (! app()->environment(['local', 'testing'])) {
            $this->call(SystemRoleSeeder::class);

            return;
        }

        $this->call([
            BootstrapTenantSeeder::class,
            SystemRoleSeeder::class,
            DevelopmentPlatformUserSeeder::class,
            DevelopmentAdminSeeder::class,
            DevelopmentRoleUsersSeeder::class,
            DevelopmentSecondTenantSeeder::class,
            LtsDevelopmentAccountSeeder::class,
        ]);

        if (app()->environment('local')) {
            $this->call([
                LtsCmsDemoContentSeeder::class,
                CompetitionDemoSeeder::class,
            ]);
        }
    }
}
