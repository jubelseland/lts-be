<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'employee_type')) {
            return;
        }

        DB::table('employees')
            ->select(['id', 'tenant_id', 'user_id', 'employee_type'])
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->each(function (object $employee): void {
                $roleCode = $employee->employee_type === 'coach' ? 'pelatih' : 'staff';
                $roleName = $roleCode === 'pelatih' ? 'Pelatih' : 'Staff';
                $now = now();
                $role = DB::table('roles')
                    ->where('tenant_id', $employee->tenant_id)
                    ->where('code', $roleCode)
                    ->first();

                if ($role === null) {
                    $roleId = (string) Str::uuid();
                    DB::table('roles')->insert([
                        'id' => $roleId,
                        'tenant_id' => $employee->tenant_id,
                        'code' => $roleCode,
                        'name' => $roleName,
                        'is_system' => $roleCode === 'pelatih',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } else {
                    $roleId = (string) $role->id;
                }

                DB::table('user_roles')->insertOrIgnore([
                    'id' => (string) Str::uuid(),
                    'user_id' => $employee->user_id,
                    'role_id' => $roleId,
                    'created_at' => $now,
                ]);
            });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('employee_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('employee_type', 50)->nullable();
        });

        DB::table('employees')
            ->orderBy('id')
            ->each(function (object $employee): void {
                $isCoach = DB::table('user_roles')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->where('user_roles.user_id', $employee->user_id)
                    ->where('roles.tenant_id', $employee->tenant_id)
                    ->where('roles.code', 'pelatih')
                    ->exists();

                DB::table('employees')
                    ->where('id', $employee->id)
                    ->update(['employee_type' => $isCoach ? 'coach' : 'staff']);
            });
    }
};
