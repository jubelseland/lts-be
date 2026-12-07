<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Services\TenantSystemRoleProvisioner;
use Illuminate\Database\Seeder;

class SystemRoleSeeder extends Seeder
{
    public function run(): void
    {
        $provisioner = app(TenantSystemRoleProvisioner::class);

        Tenant::query()->each(fn (Tenant $tenant) => $provisioner->provision($tenant));
    }
}
