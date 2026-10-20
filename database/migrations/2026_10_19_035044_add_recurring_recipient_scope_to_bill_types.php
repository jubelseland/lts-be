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
        Schema::table('bill_types', function (Blueprint $table) {
            $table->string('recipient_type', 20)->nullable()->after('billing_cycle');
            $table->foreignUuid('age_class_id')->nullable()->after('recipient_type')->constrained('age_classes')->restrictOnDelete();
            $table->foreignUuid('student_id')->nullable()->after('age_class_id')->constrained('students')->restrictOnDelete();
            $table->index(['tenant_id', 'billing_cycle', 'recipient_type']);
        });

        DB::table('bill_types')
            ->select('tenant_id')
            ->selectRaw('COUNT(*) as recurring_type_count')
            ->whereIn('billing_cycle', ['weekly', 'monthly', 'quarterly', 'four_monthly', 'yearly'])
            ->groupBy('tenant_id')
            ->havingRaw('COUNT(*) = 1')
            ->pluck('tenant_id')
            ->each(fn (string $tenantId) => DB::table('bill_types')
                ->where('tenant_id', $tenantId)
                ->whereIn('billing_cycle', ['weekly', 'monthly', 'quarterly', 'four_monthly', 'yearly'])
                ->update(['recipient_type' => 'all']));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bill_types', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'billing_cycle', 'recipient_type']);
            $table->dropConstrainedForeignId('student_id');
            $table->dropConstrainedForeignId('age_class_id');
            $table->dropColumn('recipient_type');
        });
    }
};
