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
        Schema::create('match_penalty_kicks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_match_id')->constrained('matches')->cascadeOnDelete();
            $table->foreignUuid('competition_entry_id')->constrained('competition_entries')->restrictOnDelete();
            $table->foreignUuid('competition_roster_id')->constrained('competition_rosters')->restrictOnDelete();
            $table->unsignedInteger('kick_number');
            $table->boolean('is_scored');
            $table->foreignUuid('created_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['competition_match_id', 'kick_number'], 'match_penalty_kicks_match_number_unique');
            $table->index('competition_roster_id', 'match_penalty_kicks_roster_index');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE match_penalty_kicks ADD CONSTRAINT match_penalty_kicks_number_positive CHECK (kick_number > 0)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('match_penalty_kicks');
    }
};
