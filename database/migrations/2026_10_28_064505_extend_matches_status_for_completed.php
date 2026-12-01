<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_status_valid');
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_status_valid CHECK (status IN ('draft', 'scheduled', 'postponed', 'cancelled', 'live', 'awaiting_result', 'completed'))");
            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_home_source_valid');
            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_away_source_valid');
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_home_source_valid CHECK ((home_source_type = 'direct' AND home_entry_id IS NOT NULL AND home_source_match_id IS NULL) OR (home_source_type IN ('winner', 'loser') AND home_source_match_id IS NOT NULL))");
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_away_source_valid CHECK ((away_source_type = 'direct' AND away_entry_id IS NOT NULL AND away_source_match_id IS NULL) OR (away_source_type IN ('winner', 'loser') AND away_source_match_id IS NOT NULL))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            if (DB::table('matches')->where('status', 'completed')->exists()) {
                throw new RuntimeException('Cannot remove the completed match status while completed matches exist.');
            }

            if (DB::table('matches')->where(function ($query): void {
                $query->whereIn('home_source_type', ['winner', 'loser'])->whereNotNull('home_entry_id');
            })->orWhere(function ($query): void {
                $query->whereIn('away_source_type', ['winner', 'loser'])->whereNotNull('away_entry_id');
            })->exists()) {
                throw new RuntimeException('Cannot restore unresolved bracket slot constraints while resolved source participants exist.');
            }

            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_status_valid');
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_status_valid CHECK (status IN ('draft', 'scheduled', 'postponed', 'cancelled', 'live', 'awaiting_result'))");
            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_home_source_valid');
            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_away_source_valid');
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_home_source_valid CHECK ((home_source_type = 'direct' AND home_entry_id IS NOT NULL AND home_source_match_id IS NULL) OR (home_source_type IN ('winner', 'loser') AND home_entry_id IS NULL AND home_source_match_id IS NOT NULL))");
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_away_source_valid CHECK ((away_source_type = 'direct' AND away_entry_id IS NOT NULL AND away_source_match_id IS NULL) OR (away_source_type IN ('winner', 'loser') AND away_entry_id IS NULL AND away_source_match_id IS NOT NULL))");
        }
    }
};
