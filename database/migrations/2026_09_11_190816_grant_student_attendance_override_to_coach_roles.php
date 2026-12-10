<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('permissions')
            ->where('code', 'student_attendance.override')
            ->value('id');

        if ($permissionId === null) {
            return;
        }

        $updatePermissionId = DB::table('permissions')
            ->where('code', 'student_attendance.update')
            ->value('id');

        $roleIds = DB::table('roles')
            ->where(function ($query) use ($updatePermissionId): void {
                $query
                    ->where(function ($systemRoleQuery): void {
                        $systemRoleQuery
                            ->where('code', 'pelatih')
                            ->where('is_system', true);
                    })
                    ->orWhere(function ($customRoleQuery) use ($updatePermissionId): void {
                        $customRoleQuery
                            ->where('is_system', false)
                            ->whereExists(function ($permissionQuery) use ($updatePermissionId): void {
                                $permissionQuery
                                    ->selectRaw('1')
                                    ->from('role_permissions')
                                    ->whereColumn('role_permissions.role_id', 'roles.id')
                                    ->where('permission_id', $updatePermissionId);
                            });
                    });
            })
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('role_permissions')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'role_id' => $roleId,
                'permission_id' => $permissionId,
                'created_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Keep permissions that may have been explicitly assigned after this migration.
    }
};
