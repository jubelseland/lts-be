<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 40)->unique();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('subscription_id')->constrained('tenant_subscriptions')->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('type', 16);
            $table->string('status', 24);
            $table->string('plan_name');
            $table->json('plan_features');
            $table->string('billing_cycle', 10);
            $table->unsignedSmallInteger('month_count');
            $table->unsignedBigInteger('price_amount');
            $table->unsignedInteger('mdr_basis_points');
            $table->unsignedInteger('payer_share_basis_points');
            $table->unsignedBigInteger('payer_fee_amount');
            $table->unsignedBigInteger('total_amount');
            $table->date('due_on');
            $table->date('period_starts_on')->nullable();
            $table->date('period_ends_on')->nullable();
            $table->unsignedInteger('bonus_days')->default(0);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'status']);
        });

        DB::statement("CREATE UNIQUE INDEX subscription_invoices_one_unsettled ON subscription_invoices (tenant_id) WHERE status IN ('open', 'pending_verification')");
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
    }
};
