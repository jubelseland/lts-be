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
            $table->boolean('has_third_place_match')->default(true);
        });

        Schema::table('competition_bracket_ties', function (Blueprint $table): void {
            $table->string('home_source_outcome', 10)->default('winner');
            $table->string('away_source_outcome', 10)->default('winner');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('competition_bracket_ties', function (Blueprint $table): void {
            $table->dropColumn(['home_source_outcome', 'away_source_outcome']);
        });

        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->dropColumn('has_third_place_match');
        });
    }
};
