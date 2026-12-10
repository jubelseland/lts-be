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
        Schema::create('match_lineups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_match_id')->constrained('matches')->restrictOnDelete();
            $table->foreignUuid('competition_roster_id')->constrained('competition_rosters')->restrictOnDelete();
            $table->string('role', 20);
            $table->boolean('is_captain')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['competition_match_id', 'competition_roster_id'], 'match_lineups_match_roster_unique');
            $table->index(['competition_match_id', 'role'], 'match_lineups_match_role_index');
            $table->index('competition_roster_id', 'match_lineups_roster_index');
        });

        Schema::create('match_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_match_id')->constrained('matches')->restrictOnDelete();
            $table->foreignUuid('competition_entry_id')->constrained('competition_entries')->restrictOnDelete();
            $table->string('type', 30);
            $table->foreignUuid('primary_competition_roster_id')->nullable()->constrained('competition_rosters')->restrictOnDelete();
            $table->foreignUuid('secondary_competition_roster_id')->nullable()->constrained('competition_rosters')->restrictOnDelete();
            $table->unsignedInteger('minute');
            $table->unsignedInteger('stoppage_minute')->nullable();
            $table->unsignedInteger('sequence_number');
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['competition_match_id', 'sequence_number'], 'match_events_match_sequence_unique');
            $table->index(['competition_match_id', 'minute', 'stoppage_minute', 'sequence_number'], 'match_events_timeline_index');
            $table->index(['competition_match_id', 'type'], 'match_events_match_type_index');
            $table->index('competition_entry_id', 'match_events_entry_index');
            $table->index('primary_competition_roster_id', 'match_events_primary_roster_index');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE match_lineups ADD CONSTRAINT match_lineups_role_valid CHECK (role IN ('starter', 'substitute'))");
            DB::statement('ALTER TABLE match_lineups ADD CONSTRAINT match_lineups_sort_order_nonnegative CHECK (sort_order >= 0)');
            DB::statement("ALTER TABLE match_events ADD CONSTRAINT match_events_type_valid CHECK (type IN ('goal', 'own_goal', 'yellow_card', 'second_yellow_red', 'red_card', 'substitution'))");
            DB::statement('ALTER TABLE match_events ADD CONSTRAINT match_events_minute_nonnegative CHECK (minute >= 0)');
            DB::statement('ALTER TABLE match_events ADD CONSTRAINT match_events_stoppage_minute_nonnegative CHECK (stoppage_minute IS NULL OR stoppage_minute >= 0)');
            DB::statement('ALTER TABLE match_events ADD CONSTRAINT match_events_sequence_positive CHECK (sequence_number > 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('match_events');
        Schema::dropIfExists('match_lineups');
    }
};
