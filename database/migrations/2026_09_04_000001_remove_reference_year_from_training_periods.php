<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('training_periods', function (Blueprint $table): void {
            $table->dropColumn('reference_year');
        });
    }

    public function down(): void
    {
        Schema::table('training_periods', function (Blueprint $table): void {
            $table->smallInteger('reference_year')->nullable();
        });
    }
};
