<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class SystemRoleSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = Permission::query()->get()->keyBy('code');

        Tenant::query()->each(function (Tenant $tenant) use ($permissions): void {
            $admin = $this->role($tenant, 'admin', 'Administrator');
            $coach = $this->role($tenant, 'pelatih', 'Pelatih');
            $student = $this->role($tenant, 'siswa', 'Siswa');

            $admin->permissions()->sync($permissions->pluck('id')->all());
            $coach->permissions()->sync(collect(PermissionCatalog::coachBaseline())->map(fn (string $code): string => $permissions[$code]->id)->all());
            $student->permissions()->sync([]);
        });
    }

    private function role(Tenant $tenant, string $code, string $name): Role
    {
        return Role::updateOrCreate(
            ['tenant_id' => $tenant->id, 'code' => $code],
            ['name' => $name, 'is_system' => true],
        );
    }
}
