<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('lts_tenant_action_audits', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignUuid('actor_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignUuid('effective_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 120);
            $table->string('subject_type')->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('http_method', 10)->nullable();
            $table->string('route_name', 191)->nullable();
            $table->string('path', 255)->nullable();
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->json('properties')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->index(['actor_lts_user_id', 'occurred_at'], 'lts_action_audits_actor_time_index');
            $table->index(['tenant_id', 'occurred_at'], 'lts_action_audits_tenant_time_index');
            $table->index(['event', 'occurred_at'], 'lts_action_audits_event_time_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lts_tenant_action_audits');
    }
};
