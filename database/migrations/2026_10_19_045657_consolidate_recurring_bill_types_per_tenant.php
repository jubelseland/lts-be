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
        DB::table('bill_types')
            ->whereIn('billing_cycle', ['weekly', 'monthly', 'quarterly', 'four_monthly', 'yearly'])
            ->orderBy('tenant_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'tenant_id'])
            ->groupBy('tenant_id')
            ->each(function ($billTypes): void {
                $billTypes->skip(1)->each(fn (object $billType) => DB::table('bill_types')
                    ->where('id', $billType->id)
                    ->update(['billing_cycle' => 'one_time']));
            });

        Schema::table('bill_types', function (Blueprint $table): void {
            $table->string('recurring_slot', 20)->nullable()->after('billing_cycle');
        });

        DB::table('bill_types')
            ->whereIn('billing_cycle', ['weekly', 'monthly', 'quarterly', 'four_monthly', 'yearly'])
            ->update(['recurring_slot' => 'recurring']);

        Schema::table('bill_types', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'recurring_slot'], 'bill_types_single_recurring_per_tenant');
            $table->dropIndex(['tenant_id', 'billing_cycle', 'recipient_type']);
            $table->dropConstrainedForeignId('student_id');
            $table->dropConstrainedForeignId('age_class_id');
            $table->dropColumn('recipient_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bill_types', function (Blueprint $table): void {
            $table->dropUnique('bill_types_single_recurring_per_tenant');
            $table->dropColumn('recurring_slot');
            $table->string('recipient_type', 20)->nullable()->after('billing_cycle');
            $table->foreignUuid('age_class_id')->nullable()->after('recipient_type')->constrained('age_classes')->restrictOnDelete();
            $table->foreignUuid('student_id')->nullable()->after('age_class_id')->constrained('students')->restrictOnDelete();
            $table->index(['tenant_id', 'billing_cycle', 'recipient_type']);
        });
    }
};
