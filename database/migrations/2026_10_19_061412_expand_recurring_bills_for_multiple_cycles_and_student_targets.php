<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bill_types', function (Blueprint $table): void {
            $table->string('recipient_type', 20)->default('all')->after('billing_cycle');
            $table->json('recipient_ids')->nullable()->after('recipient_type');
            $table->unsignedTinyInteger('due_day')->default(10)->after('recipient_ids');
        });

        Schema::table('student_fee_overrides', function (Blueprint $table): void {
            $table->decimal('amount', 14, 2)->nullable()->change();
            $table->unsignedTinyInteger('due_day')->nullable()->after('amount');
        });

        Schema::table('finance_bills', function (Blueprint $table): void {
            $table->dropUnique('finance_bills_training_period_unique');
        });

        DB::table('bill_types')
            ->where('recurring_slot', 'recurring')
            ->update(['recurring_slot' => 'cycle_1']);
    }

    public function down(): void
    {
        Schema::table('student_fee_overrides', function (Blueprint $table): void {
            $table->dropColumn('due_day');
        });

        Schema::table('bill_types', function (Blueprint $table): void {
            $table->dropColumn(['recipient_type', 'recipient_ids', 'due_day']);
        });
    }
};
