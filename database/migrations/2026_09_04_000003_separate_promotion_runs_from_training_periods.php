<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('training_periods', 'reference_year')) {
            Schema::table('training_periods', function (Blueprint $table): void {
                $table->dropColumn('reference_year');
            });
        }

        if (Schema::hasColumn('promotion_runs', 'training_period_id')) {
            Schema::table('promotion_runs', function (Blueprint $table): void {
                $table->dropForeign(['training_period_id']);
                $table->dropColumn(['training_period_id', 'from_reference_year', 'to_reference_year']);
            });
        }
    }

    public function down(): void
    {
        Schema::table('promotion_runs', function (Blueprint $table): void {
            $table->foreignUuid('training_period_id')->nullable()->constrained('training_periods')->nullOnDelete();
            $table->smallInteger('from_reference_year')->nullable();
            $table->smallInteger('to_reference_year')->nullable();
        });
    }
};
