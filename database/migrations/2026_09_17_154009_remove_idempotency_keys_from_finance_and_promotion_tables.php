<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('finance_payment_attempts', 'idempotency_key')) {
            Schema::table('finance_payment_attempts', function (Blueprint $table): void {
                $table->dropUnique(['tenant_id', 'idempotency_key']);
                $table->dropColumn('idempotency_key');
            });
        }

        if (Schema::hasColumn('promotion_runs', 'idempotency_key')) {
            Schema::table('promotion_runs', function (Blueprint $table): void {
                // MySQL reuses the composite unique as the supporting index for the
                // tenant_id foreign key, so give the FK its own index first.
                $table->index('tenant_id');
                $table->dropUnique(['tenant_id', 'idempotency_key']);
                $table->dropColumn('idempotency_key');
                $table->unique(['tenant_id', 'effective_date']);
            });
        }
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
