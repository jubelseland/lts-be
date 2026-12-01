<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournament_teams', function (Blueprint $table): void {
            $table->dropForeign(['tournament_id']);
            $table->foreignUuid('tournament_id')->nullable()->change();
            $table->foreign('tournament_id')->references('id')->on('tournaments')->restrictOnDelete();
        });

        Schema::table('competition_entries', function (Blueprint $table): void {
            $table->dropForeign(['club_id']);
            $table->foreignUuid('club_id')->nullable()->change();
            $table->foreign('club_id')->references('id')->on('clubs')->restrictOnDelete();
            $table->foreignUuid('tenant_id')->nullable()->after('club_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('tournament_team_id')->nullable()->after('tenant_id')->constrained('tournament_teams')->restrictOnDelete();
            $table->index(['tenant_id', 'status']);
            $table->index(['tournament_team_id', 'status']);
        });

        DB::statement('DROP INDEX competition_entries_one_active_name');
        DB::statement("CREATE UNIQUE INDEX competition_entries_one_active_legacy_name ON competition_entries (club_id, competition_category_id, normalized_display_name) WHERE tournament_team_id IS NULL AND club_id IS NOT NULL AND status NOT IN ('rejected', 'withdrawn')");
        DB::statement("CREATE UNIQUE INDEX competition_entries_one_active_team ON competition_entries (tournament_team_id, competition_category_id) WHERE tournament_team_id IS NOT NULL AND status NOT IN ('rejected', 'withdrawn')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX competition_entries_one_active_team');
        DB::statement('DROP INDEX competition_entries_one_active_legacy_name');
        DB::statement("CREATE UNIQUE INDEX competition_entries_one_active_name ON competition_entries (club_id, competition_category_id, normalized_display_name) WHERE status NOT IN ('rejected', 'withdrawn')");

        Schema::table('competition_entries', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'status']);
            $table->dropIndex(['tournament_team_id', 'status']);
            $table->dropConstrainedForeignId('tournament_team_id');
            $table->dropConstrainedForeignId('tenant_id');
            $table->dropForeign(['club_id']);
            $table->foreignUuid('club_id')->nullable(false)->change();
            $table->foreign('club_id')->references('id')->on('clubs')->restrictOnDelete();
        });

        Schema::table('tournament_teams', function (Blueprint $table): void {
            $table->dropForeign(['tournament_id']);
            $table->foreignUuid('tournament_id')->nullable(false)->change();
            $table->foreign('tournament_id')->references('id')->on('tournaments')->restrictOnDelete();
        });
    }
};
