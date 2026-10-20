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
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->string('period_key', 50)->nullable()->after('bill_type_id');
            $table->unique(['tenant_id', 'student_id', 'bill_type_id', 'period_key'], 'finance_bills_recurring_period_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->dropUnique('finance_bills_recurring_period_unique');
            $table->dropColumn('period_key');
        });
    }
};
