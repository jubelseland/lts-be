<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;

class BootstrapTenantSeeder extends Seeder
{
    public function run(): void
    {
        Tenant::updateOrCreate(
            ['slug' => 'development'],
            [
                'name' => 'Development Tenant',
                'subdomain' => 'development',
                'address' => null,
                'phone' => null,
                'email' => null,
                'status' => 'active',
            ],
        );
    }
}
