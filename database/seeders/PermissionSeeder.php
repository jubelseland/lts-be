<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        Permission::query()
            ->whereIn('code', [
                'announcement.archive',
                'announcement.delete_draft',
                ...PermissionCatalog::retired(),
            ])
            ->delete();

        foreach (PermissionCatalog::all() as $permission) {
            Permission::updateOrCreate(
                ['code' => $permission['code']],
                $permission,
            );
        }
    }
}
