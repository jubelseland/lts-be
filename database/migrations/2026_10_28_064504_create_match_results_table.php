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
        Schema::create('match_results', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_match_id')->unique()->constrained('matches')->restrictOnDelete();
            $table->string('status', 20)->default('draft');
            $table->integer('home_score');
            $table->integer('away_score');
            $table->string('decision_method', 20);
            $table->integer('home_penalty_score')->nullable();
            $table->integer('away_penalty_score')->nullable();
            $table->text('discrepancy_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignUuid('confirmed_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestampTz('reopened_at')->nullable();
            $table->foreignUuid('reopened_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('reopen_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'confirmed_at'], 'match_results_status_confirmed_index');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE match_results ADD CONSTRAINT match_results_status_valid CHECK (status IN ('draft', 'confirmed'))");
            DB::statement("ALTER TABLE match_results ADD CONSTRAINT match_results_decision_method_valid CHECK (decision_method IN ('regular_time', 'extra_time', 'penalties'))");
            DB::statement('ALTER TABLE match_results ADD CONSTRAINT match_results_scores_nonnegative CHECK (home_score >= 0 AND away_score >= 0 AND (home_penalty_score IS NULL OR home_penalty_score >= 0) AND (away_penalty_score IS NULL OR away_penalty_score >= 0))');
            DB::statement("ALTER TABLE match_results ADD CONSTRAINT match_results_penalties_valid CHECK ((decision_method = 'penalties' AND home_score = away_score AND home_penalty_score IS NOT NULL AND away_penalty_score IS NOT NULL AND home_penalty_score <> away_penalty_score) OR (decision_method <> 'penalties' AND home_penalty_score IS NULL AND away_penalty_score IS NULL))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('match_results');
    }
};
