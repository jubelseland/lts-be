<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('id')->primary();
            $table->string('deployment_mode', 32)->nullable();
            $table->foreignUuid('dedicated_tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->unsignedInteger('version')->default(0);
            $table->timestampsTz();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE platform_settings ADD CONSTRAINT platform_settings_singleton_id CHECK (id = 1)');
            DB::statement("ALTER TABLE platform_settings ADD CONSTRAINT platform_settings_deployment_mode_valid CHECK (deployment_mode IS NULL OR deployment_mode IN ('dedicated_tenant', 'saas_multi_tenant'))");
        }

        DB::table('platform_settings')->insert([
            'id' => 1,
            'deployment_mode' => null,
            'dedicated_tenant_id' => null,
            'version' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('deployment_mode_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedSmallInteger('platform_setting_id')->default(1);
            $table->foreignUuid('actor_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->string('previous_mode', 32)->nullable();
            $table->string('new_mode', 32);
            $table->string('credential_owner_type', 16);
            $table->foreignUuid('credential_owner_tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
            $table->unsignedInteger('resulting_version');
            $table->jsonb('preflight_snapshot');
            $table->timestampsTz();
            $table->foreign('platform_setting_id')->references('id')->on('platform_settings')->restrictOnDelete();
            $table->unique(['platform_setting_id', 'resulting_version']);
        });

        Schema::create('tenant_btn_giro_destinations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->string('bank_identifier', 16)->default('BTN');
            $table->text('account_number_encrypted');
            $table->string('account_number_last4', 4);
            $table->text('account_name_encrypted');
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('tenant_btn_giro_destination_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_btn_giro_destination_id')->constrained('tenant_btn_giro_destinations')->restrictOnDelete();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->text('account_number_encrypted');
            $table->string('account_number_last4', 4);
            $table->text('account_name_encrypted');
            $table->foreignUuid('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at');
            $table->unique(['tenant_btn_giro_destination_id', 'version'], 'tenant_btn_giro_dest_versions_destination_version_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_btn_giro_destination_versions');
        Schema::dropIfExists('tenant_btn_giro_destinations');
        Schema::dropIfExists('deployment_mode_changes');
        Schema::dropIfExists('platform_settings');
    }
};
