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
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE match_events DROP CONSTRAINT IF EXISTS match_events_type_valid');
        DB::statement("ALTER TABLE match_events ADD CONSTRAINT match_events_type_valid CHECK (type IN ('goal', 'penalty_goal', 'own_goal', 'yellow_card', 'second_yellow_red', 'red_card', 'substitution'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement("UPDATE match_events SET type = 'goal' WHERE type = 'penalty_goal'");
        DB::statement('ALTER TABLE match_events DROP CONSTRAINT IF EXISTS match_events_type_valid');
        DB::statement("ALTER TABLE match_events ADD CONSTRAINT match_events_type_valid CHECK (type IN ('goal', 'own_goal', 'yellow_card', 'second_yellow_red', 'red_card', 'substitution'))");
    }
};
