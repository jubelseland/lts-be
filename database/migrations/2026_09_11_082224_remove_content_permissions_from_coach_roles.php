<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('role_permissions')
            ->whereIn('role_id', DB::table('roles')->where('code', 'pelatih')->pluck('id'))
            ->whereIn('permission_id', DB::table('permissions')->whereIn('module', [
                'announcement',
                'home_banner',
            ])->pluck('id'))
            ->delete();
    }

    public function down(): void
    {
        // This migration only removes dashboard content permissions that should not be assigned to coaches.
    }
};
