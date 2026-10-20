<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->boolean('btn_provider_enabled')->default(false);
        });

        Schema::create('btn_provider_state_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_platform_user_id')->nullable()->constrained('platform_users')->nullOnDelete();
            $table->boolean('previous_state');
            $table->boolean('new_state');
            $table->string('deployment_mode', 32)->nullable();
            $table->jsonb('readiness_snapshot');
            $table->timestampTz('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('btn_provider_state_changes');
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn('btn_provider_enabled');
        });
    }
};
