<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lts_tenant_action_audits', function (Blueprint $table): void {
            $table->foreignUuid('actor_platform_user_id')->nullable()->after('actor_lts_user_id')->constrained('platform_users')->nullOnDelete();
            $table->index(['actor_platform_user_id', 'occurred_at'], 'lts_action_audits_platform_actor_time_index');
        });
    }

    public function down(): void
    {
        Schema::table('lts_tenant_action_audits', function (Blueprint $table): void {
            $table->dropForeign(['actor_platform_user_id']);
            $table->dropIndex('lts_action_audits_platform_actor_time_index');
            $table->dropColumn('actor_platform_user_id');
        });
    }
};
