<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const PERMISSION = 'cms.featured-ssbs.manage';

    public function up(): void
    {
        Schema::create('featured_ssbs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });

        $this->grantPermissionToContentAdmin();
    }

    public function down(): void
    {
        $permissionId = DB::table('lts_permissions')->where('key', self::PERMISSION)->value('id');

        if ($permissionId !== null) {
            DB::table('lts_role_permissions')->where('lts_permission_id', $permissionId)->delete();
            DB::table('lts_permissions')->where('id', $permissionId)->delete();
        }

        Schema::dropIfExists('featured_ssbs');
    }

    private function grantPermissionToContentAdmin(): void
    {
        $now = now();

        $permissionId = DB::table('lts_permissions')->where('key', self::PERMISSION)->value('id');

        if ($permissionId === null) {
            $permissionId = (string) Str::uuid();

            DB::table('lts_permissions')->insert([
                'id' => $permissionId,
                'key' => self::PERMISSION,
                'label' => 'Manage featured SSBs',
                'permission_group' => 'CMS',
                'description' => 'Manage featured SSBs',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $roleId = DB::table('lts_roles')->where('key', 'content-admin')->value('id');

        if ($roleId !== null && ! DB::table('lts_role_permissions')->where('lts_role_id', $roleId)->where('lts_permission_id', $permissionId)->exists()) {
            DB::table('lts_role_permissions')->insert([
                'id' => (string) Str::uuid(),
                'lts_role_id' => $roleId,
                'lts_permission_id' => $permissionId,
                'created_at' => $now,
            ]);
        }
    }
};
