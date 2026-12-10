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
        Schema::table('match_results', function (Blueprint $table): void {
            $table->boolean('extra_time_played')->default(false)->after('decision_method');
            $table->string('evidence_path', 500)->nullable()->after('notes');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE match_results DROP CONSTRAINT IF EXISTS match_results_penalties_valid');
            DB::statement("ALTER TABLE match_results ADD CONSTRAINT match_results_penalties_valid CHECK ((decision_method = 'penalties' AND home_penalty_score IS NOT NULL AND away_penalty_score IS NOT NULL AND home_penalty_score <> away_penalty_score) OR (decision_method <> 'penalties' AND home_penalty_score IS NULL AND away_penalty_score IS NULL))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('match_results', function (Blueprint $table): void {
            $table->dropColumn(['extra_time_played', 'evidence_path']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE match_results DROP CONSTRAINT IF EXISTS match_results_penalties_valid');
            DB::statement("ALTER TABLE match_results ADD CONSTRAINT match_results_penalties_valid CHECK ((decision_method = 'penalties' AND home_score = away_score AND home_penalty_score IS NOT NULL AND away_penalty_score IS NOT NULL AND home_penalty_score <> away_penalty_score) OR (decision_method <> 'penalties' AND home_penalty_score IS NULL AND away_penalty_score IS NULL))");
        }
    }
};
