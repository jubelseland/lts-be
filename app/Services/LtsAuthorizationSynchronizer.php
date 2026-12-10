<?php

namespace App\Services;

use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Support\LtsPermissionCatalog;
use Illuminate\Support\Facades\DB;
use LogicException;

class LtsAuthorizationSynchronizer
{
    public function sync(): void
    {
        DB::transaction(function (): void {
            foreach (LtsPermissionCatalog::permissions() as $permission) {
                LtsPermission::query()->updateOrCreate(
                    ['key' => $permission['key']],
                    [
                        'label' => $permission['label'],
                        'permission_group' => $permission['group'],
                        'description' => $permission['description'],
                    ],
                );
            }

            $permissionIds = LtsPermission::query()->pluck('id', 'key');

            foreach (LtsPermissionCatalog::roles() as $key => $role) {
                $existingRole = LtsRole::query()->where('key', $key)->first();

                if ($existingRole && ! $existingRole->is_system) {
                    throw new LogicException("The LTS role key [{$key}] is already used by a custom role.");
                }

                $record = LtsRole::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'name' => $role['name'],
                        'description' => $role['description'],
                        'is_system' => true,
                    ],
                );

                if ($key !== 'superadmin') {
                    $record->permissions()->sync(collect($role['permissions'])->map(
                        fn (string $permission): string => $permissionIds[$permission],
                    )->all());
                }
            }
        });
    }
}
