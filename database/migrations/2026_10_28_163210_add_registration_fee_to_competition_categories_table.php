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
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->bigInteger('registration_fee')->nullable();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_categories ADD CONSTRAINT competition_categories_registration_fee_nonnegative CHECK (registration_fee IS NULL OR registration_fee >= 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_categories DROP CONSTRAINT IF EXISTS competition_categories_registration_fee_nonnegative');
        }

        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->dropColumn('registration_fee');
        });
    }
};
