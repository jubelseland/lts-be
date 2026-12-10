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
        Schema::create('matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->constrained('competition_categories')->restrictOnDelete();
            $table->foreignUuid('competition_group_id')->nullable()->constrained('competition_groups')->restrictOnDelete();
            $table->foreignUuid('competition_round_id')->nullable()->constrained('competition_rounds')->restrictOnDelete();
            $table->unsignedInteger('match_number');

            $table->string('home_source_type', 20);
            $table->foreignUuid('home_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->uuid('home_source_match_id')->nullable();
            $table->string('away_source_type', 20);
            $table->foreignUuid('away_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->uuid('away_source_match_id')->nullable();

            $table->string('status', 20)->default('draft');
            $table->timestampTz('kickoff_at')->nullable();
            $table->foreignUuid('venue_id')->nullable()->constrained('venues')->restrictOnDelete();
            $table->unsignedInteger('matchday')->nullable();
            $table->text('notes')->nullable();
            $table->text('status_reason')->nullable();
            $table->timestamps();

            $table->unique(['competition_category_id', 'match_number'], 'matches_category_number_unique');
            $table->index(['competition_category_id', 'status'], 'matches_category_status_index');
            $table->index(['competition_group_id', 'kickoff_at'], 'matches_group_kickoff_index');
            $table->index(['competition_round_id', 'match_number'], 'matches_round_number_index');
            $table->index('kickoff_at', 'matches_kickoff_index');
            $table->index(['venue_id', 'kickoff_at'], 'matches_venue_kickoff_index');
            $table->index('home_entry_id', 'matches_home_entry_index');
            $table->index('away_entry_id', 'matches_away_entry_index');
            $table->index('home_source_match_id', 'matches_home_source_index');
            $table->index('away_source_match_id', 'matches_away_source_index');
        });

        Schema::table('matches', function (Blueprint $table): void {
            $table->foreign('home_source_match_id', 'matches_home_source_match_foreign')
                ->references('id')->on('matches')->restrictOnDelete();
            $table->foreign('away_source_match_id', 'matches_away_source_match_foreign')
                ->references('id')->on('matches')->restrictOnDelete();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE matches ADD CONSTRAINT matches_context_exclusive CHECK (competition_group_id IS NULL OR competition_round_id IS NULL)');
            DB::statement('ALTER TABLE matches ADD CONSTRAINT matches_number_positive CHECK (match_number > 0)');
            DB::statement('ALTER TABLE matches ADD CONSTRAINT matches_matchday_positive CHECK (matchday IS NULL OR matchday > 0)');
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_status_valid CHECK (status IN ('draft', 'scheduled', 'postponed', 'cancelled'))");
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_home_source_valid CHECK ((home_source_type = 'direct' AND home_entry_id IS NOT NULL AND home_source_match_id IS NULL) OR (home_source_type IN ('winner', 'loser') AND home_entry_id IS NULL AND home_source_match_id IS NOT NULL))");
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_away_source_valid CHECK ((away_source_type = 'direct' AND away_entry_id IS NOT NULL AND away_source_match_id IS NULL) OR (away_source_type IN ('winner', 'loser') AND away_entry_id IS NULL AND away_source_match_id IS NOT NULL))");
            DB::statement('ALTER TABLE matches ADD CONSTRAINT matches_direct_entries_distinct CHECK (home_entry_id IS NULL OR away_entry_id IS NULL OR home_entry_id <> away_entry_id)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};
