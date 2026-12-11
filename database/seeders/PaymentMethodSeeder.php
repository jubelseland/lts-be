<?php

namespace Database\Seeders;

use App\Models\PlatformPaymentMethod;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Tenant::query()->each(function (Tenant $tenant): void {
            PlatformPaymentMethod::syncTenant((string) $tenant->id);
        });
    }
}
