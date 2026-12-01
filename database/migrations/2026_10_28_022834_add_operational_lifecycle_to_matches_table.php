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
        Schema::table('matches', function (Blueprint $table): void {
            $table->timestampTz('actual_started_at')->nullable();
            $table->timestampTz('actual_ended_at')->nullable();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_status_valid');
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_status_valid CHECK (status IN ('draft', 'scheduled', 'postponed', 'cancelled', 'live', 'awaiting_result'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $hasOperationalMatches = DB::table('matches')->whereIn('status', ['live', 'awaiting_result'])->exists();

            if ($hasOperationalMatches) {
                throw new RuntimeException('Cannot roll back match lifecycle statuses while operational matches exist.');
            }

            DB::statement('ALTER TABLE matches DROP CONSTRAINT IF EXISTS matches_status_valid');
            DB::statement("ALTER TABLE matches ADD CONSTRAINT matches_status_valid CHECK (status IN ('draft', 'scheduled', 'postponed', 'cancelled'))");
        }

        Schema::table('matches', function (Blueprint $table): void {
            $table->dropColumn(['actual_started_at', 'actual_ended_at']);
        });
    }
};
