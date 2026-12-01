<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->integer('points_for_win')->default(3);
            $table->integer('points_for_draw')->default(1);
            $table->integer('points_for_loss')->default(0);
            $table->json('standings_tie_breakers')->default('["goal_difference","goals_for","head_to_head_points","head_to_head_goal_difference","head_to_head_goals_for"]');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_categories ADD CONSTRAINT competition_categories_standings_points_nonnegative CHECK (points_for_win >= 0 AND points_for_draw >= 0 AND points_for_loss >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_categories DROP CONSTRAINT IF EXISTS competition_categories_standings_points_nonnegative');
        }

        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->dropColumn(['points_for_win', 'points_for_draw', 'points_for_loss', 'standings_tie_breakers']);
        });
    }
};
