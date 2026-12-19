<?php

namespace Database\Seeders;

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Facades\Wilayah;
use Aliziodev\Wilayah\Services\CacheService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('local')) {
            if (Wilayah::provinces()->doesntExist() || Wilayah::regencies()->doesntExist()) {
                $this->call(WilayahSeeder::class);
            }

            app(CacheService::class)->flush();
        }

        $this->call([
            PermissionSeeder::class,
            PaymentMethodSeeder::class,
            LtsAuthorizationSeeder::class,
            CompetitionTemplateSeeder::class,
            BinaBanuaSsbSeeder::class,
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
                CompetitionFormatScenarioSeeder::class,
            ]);
        }
    }
}
