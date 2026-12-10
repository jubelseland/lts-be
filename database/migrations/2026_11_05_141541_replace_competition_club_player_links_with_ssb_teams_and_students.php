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
        $legacyEntries = DB::table('competition_entries')
            ->whereNull('tenant_id')->orWhereNull('tournament_team_id')->count();

        if ($legacyEntries > 0) {
            throw new RuntimeException("Cannot replace legacy competition clubs: {$legacyEntries} entries are not linked to an SSB Tournament Team. Remove or re-register those development entries before migrating.");
        }

        Schema::table('competition_rosters', function (Blueprint $table): void {
            $table->foreignUuid('student_id')->nullable()->after('competition_entry_id');
        });

        $orphanedRosters = DB::table('competition_rosters')
            ->leftJoin('players', 'players.id', '=', 'competition_rosters.player_id')
            ->whereNull('players.student_id')->count();

        if ($orphanedRosters > 0) {
            throw new RuntimeException("Cannot replace legacy competition players: {$orphanedRosters} roster rows are not linked to a Student record.");
        }

        DB::table('competition_rosters')->update([
            'student_id' => DB::table('players')
                ->select('student_id')
                ->whereColumn('players.id', 'competition_rosters.player_id')
                ->limit(1),
        ]);

        $invalidRosterStudents = DB::table('competition_rosters')
            ->join('competition_entries', 'competition_entries.id', '=', 'competition_rosters.competition_entry_id')
            ->join('students', 'students.id', '=', 'competition_rosters.student_id')
            ->whereColumn('students.tenant_id', '!=', 'competition_entries.tenant_id')
            ->count();

        if ($invalidRosterStudents > 0) {
            throw new RuntimeException("Cannot migrate {$invalidRosterStudents} roster rows because their Student belongs to a different tenant than the competition entry.");
        }

        $studentsOutsideTeams = DB::table('competition_rosters')
            ->join('competition_entries', 'competition_entries.id', '=', 'competition_rosters.competition_entry_id')
            ->leftJoin('tournament_rosters', function ($join): void {
                $join->on('tournament_rosters.tournament_team_id', '=', 'competition_entries.tournament_team_id')
                    ->on('tournament_rosters.student_id', '=', 'competition_rosters.student_id');
            })
            ->whereNull('tournament_rosters.id')
            ->count();

        if ($studentsOutsideTeams > 0) {
            throw new RuntimeException("Cannot migrate {$studentsOutsideTeams} roster rows because their Student is not on the registered Tournament Team roster.");
        }

        $duplicateStudents = DB::table('competition_rosters')
            ->select('competition_entry_id', 'student_id')
            ->groupBy('competition_entry_id', 'student_id')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateStudents) {
            throw new RuntimeException('Cannot migrate duplicate Student rows in the same competition entry. Resolve duplicates before migrating.');
        }

        DB::statement('DROP INDEX competition_rosters_one_active_player_per_entry');

        Schema::table('competition_rosters', function (Blueprint $table): void {
            $table->dropForeign(['player_id']);
            $table->dropForeign(['verified_club_membership_id']);
            $table->dropIndex(['player_id', 'status']);
            $table->dropColumn(['player_id', 'verified_club_membership_id']);
            $table->foreign('student_id')->references('id')->on('students')->restrictOnDelete();
            $table->foreignUuid('student_id')->nullable(false)->change();
            $table->index(['student_id', 'status']);
        });

        DB::statement("CREATE UNIQUE INDEX competition_rosters_one_active_student_per_entry ON competition_rosters (competition_entry_id, student_id) WHERE status NOT IN ('rejected', 'withdrawn')");

        DB::statement('DROP INDEX competition_entries_one_active_legacy_name');
        Schema::table('competition_entries', function (Blueprint $table): void {
            $table->dropForeign(['club_id']);
            $table->dropIndex(['club_id', 'status']);
            $table->dropColumn('club_id');
            $table->foreignUuid('tenant_id')->nullable(false)->change();
            $table->foreignUuid('tournament_team_id')->nullable(false)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Competition team and Student migration is intentionally irreversible. Restore a database backup to roll back.');
    }
};
