<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->foreignUuid('subscription_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('billing_cycle', 16)->nullable();
            $table->unsignedTinyInteger('month_count')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->dropForeign(['subscription_plan_id']);
            $table->dropColumn(['subscription_plan_id', 'billing_cycle', 'month_count']);
        });
    }
};
