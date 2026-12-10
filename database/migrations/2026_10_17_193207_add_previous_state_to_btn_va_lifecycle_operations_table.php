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
        if (! Schema::hasTable('btn_va_lifecycle_operations')
            || Schema::hasColumn('btn_va_lifecycle_operations', 'previous_state_encrypted')) {
            throw new RuntimeException('BTN VA operation schema is not in the expected pre-update state.');
        }

        Schema::table('btn_va_lifecycle_operations', function (Blueprint $table): void {
            $table->text('previous_state_encrypted')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('btn_va_lifecycle_operations', function (Blueprint $table): void {
            $table->dropColumn('previous_state_encrypted');
        });
    }
};
