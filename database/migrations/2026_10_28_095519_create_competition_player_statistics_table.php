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
        Schema::create('competition_player_statistics', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->constrained('competition_categories')->restrictOnDelete();
            $table->foreignUuid('competition_roster_id')->constrained('competition_rosters')->restrictOnDelete();
            $table->unsignedInteger('appearances')->default(0);
            $table->unsignedInteger('starts')->default(0);
            $table->unsignedInteger('substitute_appearances')->default(0);
            $table->unsignedInteger('goals')->default(0);
            $table->unsignedInteger('own_goals')->default(0);
            $table->unsignedInteger('yellow_cards')->default(0);
            $table->unsignedInteger('second_yellow_reds')->default(0);
            $table->unsignedInteger('straight_red_cards')->default(0);
            $table->timestampTz('rebuilt_at');
            $table->timestamps();

            $table->unique(['competition_category_id', 'competition_roster_id'], 'competition_player_statistics_category_roster_unique');
            $table->index(['competition_category_id', 'goals'], 'competition_player_statistics_category_goals_index');
            $table->index(['competition_category_id', 'appearances'], 'competition_player_statistics_category_appearances_index');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_player_statistics ADD CONSTRAINT competition_player_statistics_counts_nonnegative CHECK (appearances >= 0 AND starts >= 0 AND substitute_appearances >= 0 AND goals >= 0 AND own_goals >= 0 AND yellow_cards >= 0 AND second_yellow_reds >= 0 AND straight_red_cards >= 0)');
            DB::statement('ALTER TABLE competition_player_statistics ADD CONSTRAINT competition_player_statistics_appearance_counts_valid CHECK (starts + substitute_appearances = appearances)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('competition_player_statistics');
    }
};
