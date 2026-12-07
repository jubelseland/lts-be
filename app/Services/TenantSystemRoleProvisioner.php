<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use Database\Seeders\PermissionCatalog;
use Illuminate\Support\Collection;
use LogicException;

class TenantSystemRoleProvisioner
{
    public function provision(Tenant $tenant): void
    {
        $permissionIds = Permission::query()->pluck('id', 'code');

        $admin = $this->role($tenant, 'admin', 'Administrator');
        $coach = $this->role($tenant, 'pelatih', 'Pelatih');
        $student = $this->role($tenant, 'siswa', 'Siswa');

        $admin->permissions()->sync($permissionIds->values()->all());
        $coach->permissions()->sync($this->permissionIds(PermissionCatalog::coachBaseline(), $permissionIds));
        $student->permissions()->sync([]);
    }

    private function role(Tenant $tenant, string $code, string $name): Role
    {
        return Role::query()->updateOrCreate(
            ['tenant_id' => $tenant->getKey(), 'code' => $code],
            ['name' => $name, 'is_system' => true],
        );
    }

    /**
     * @param  list<string>  $codes
     * @param  Collection<string, string>  $permissionIds
     * @return list<string>
     */
    private function permissionIds(array $codes, Collection $permissionIds): array
    {
        return array_map(function (string $code) use ($permissionIds): string {
            $id = $permissionIds->get($code);

            if (! is_string($id)) {
                throw new LogicException("Permission [{$code}] is not seeded.");
            }

            return $id;
        }, $codes);
    }
}
