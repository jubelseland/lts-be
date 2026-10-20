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
            $table->foreignUuid('training_period_id')
                ->nullable()
                ->after('bill_type_id')
                ->constrained('training_periods')
                ->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'student_id', 'bill_type_id', 'training_period_id'],
                'finance_bills_training_period_unique',
            );
        });

        DB::table('bill_types')
            ->where('recurring_slot', 'recurring')
            ->update(['billing_cycle' => 'four_monthly']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->dropUnique('finance_bills_training_period_unique');
            $table->dropConstrainedForeignId('training_period_id');
        });
    }
};
