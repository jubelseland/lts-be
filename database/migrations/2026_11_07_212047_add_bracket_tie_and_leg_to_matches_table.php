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
        Schema::table('matches', function (Blueprint $table): void {
            $table->foreignUuid('competition_bracket_tie_id')->nullable()->after('competition_round_id')
                ->constrained('competition_bracket_ties')->restrictOnDelete();
            $table->unsignedTinyInteger('leg_number')->nullable()->after('competition_bracket_tie_id');
            $table->unique(['competition_bracket_tie_id', 'leg_number'], 'matches_bracket_tie_leg_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('matches', function (Blueprint $table): void {
            $table->dropUnique('matches_bracket_tie_leg_unique');
            $table->dropConstrainedForeignId('competition_bracket_tie_id');
            $table->dropColumn('leg_number');
        });
    }
};
