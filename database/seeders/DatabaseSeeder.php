<?php

namespace Database\Seeders;

use Aliziodev\Wilayah\Database\Seeders\WilayahSeeder;
use Aliziodev\Wilayah\Facades\Wilayah;
use Aliziodev\Wilayah\Services\CacheService;
use App\Support\DemoSeedingGuard;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $seedsDemoData = DemoSeedingGuard::isAllowed();

        if ($seedsDemoData) {
            DemoSeedingGuard::assertCredentialsConfigured();
        }

        if (app()->environment('local') || DemoSeedingGuard::isStagingOptIn()) {
            if (Wilayah::provinces()->doesntExist() || Wilayah::regencies()->doesntExist()) {
                $this->call(WilayahSeeder::class);
            }

            app(CacheService::class)->flush();
        }

        if ($seedsDemoData) {
            $this->call(BootstrapTenantSeeder::class);
        }

        $this->call([
            PermissionSeeder::class,
            SystemRoleSeeder::class,
            PaymentMethodSeeder::class,
            LtsAuthorizationSeeder::class,
            CompetitionTemplateSeeder::class,
            BinaBanuaSsbSeeder::class,
        ]);

        if (! $seedsDemoData) {
            return;
        }

        if (app()->environment(['local', 'testing'])) {
            $this->call([
                DevelopmentPlatformUserSeeder::class,
                DevelopmentAdminSeeder::class,
                DevelopmentRoleUsersSeeder::class,
                DevelopmentSecondTenantSeeder::class,
            ]);
        }

        $this->call(LtsDevelopmentAccountSeeder::class);

        if (app()->environment('local')) {
            $this->call([
                LtsCmsDemoContentSeeder::class,
                CompetitionFormatScenarioSeeder::class,
            ]);

            return;
        }

        if (DemoSeedingGuard::isStagingOptIn()) {
            $this->call([
                LtsCmsDemoContentSeeder::class,
                CompletedCompetitionScenarioSeeder::class,
            ]);
        }
    }
}
