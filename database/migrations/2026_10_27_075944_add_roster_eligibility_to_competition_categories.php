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
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->date('eligible_birth_date_from')->nullable();
            $table->date('eligible_birth_date_to')->nullable();
            $table->unsignedInteger('max_roster_size')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->dropColumn(['eligible_birth_date_from', 'eligible_birth_date_to', 'max_roster_size']);
        });
    }
};
