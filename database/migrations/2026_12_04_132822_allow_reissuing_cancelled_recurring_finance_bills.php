<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->dropUnique('finance_bills_recurring_period_unique');
        });

        DB::statement("CREATE UNIQUE INDEX finance_bills_recurring_period_unique ON finance_bills (tenant_id, student_id, bill_type_id, period_key) WHERE status <> 'cancelled'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS finance_bills_recurring_period_unique');

        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'student_id', 'bill_type_id', 'period_key'], 'finance_bills_recurring_period_unique');
        });
    }
};
