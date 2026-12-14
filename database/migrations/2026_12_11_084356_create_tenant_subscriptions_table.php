<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('billing_cycle', 10);
            $table->unsignedSmallInteger('month_count')->default(1);
            $table->date('period_starts_on')->nullable();
            $table->date('active_until')->nullable()->index();
            $table->unsignedBigInteger('period_value')->default(0);
            $table->date('trial_ends_on')->nullable();
            $table->foreignUuid('next_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('next_billing_cycle', 10)->nullable();
            $table->unsignedSmallInteger('next_month_count')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_histories', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_subscription_id')->constrained('tenant_subscriptions')->cascadeOnDelete();
            $table->string('actor_type')->nullable();
            $table->string('actor_id')->nullable();
            $table->string('action', 30);
            $table->json('before')->nullable();
            $table->json('after');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['tenant_subscription_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_histories');
        Schema::dropIfExists('tenant_subscriptions');
    }
};
