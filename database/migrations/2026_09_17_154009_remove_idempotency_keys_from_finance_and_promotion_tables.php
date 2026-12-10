<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
        });

        Schema::table('promotion_runs', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'idempotency_key']);
            $table->dropColumn('idempotency_key');
            $table->unique(['tenant_id', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::table('promotion_runs', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'effective_date']);
            $table->string('idempotency_key', 120);
            $table->unique(['tenant_id', 'idempotency_key']);
        });

        Schema::table('finance_payment_attempts', function (Blueprint $table): void {
            $table->string('idempotency_key', 120);
            $table->unique(['tenant_id', 'idempotency_key']);
        });
    }
};
