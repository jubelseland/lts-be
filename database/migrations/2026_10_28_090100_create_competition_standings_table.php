<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_standings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->constrained('competition_categories')->restrictOnDelete();
            $table->foreignUuid('competition_group_id')->nullable()->constrained('competition_groups')->restrictOnDelete();
            $table->foreignUuid('competition_entry_id')->constrained('competition_entries')->restrictOnDelete();
            $table->unsignedInteger('rank');
            $table->unsignedInteger('played')->default(0);
            $table->unsignedInteger('wins')->default(0);
            $table->unsignedInteger('draws')->default(0);
            $table->unsignedInteger('losses')->default(0);
            $table->unsignedInteger('goals_for')->default(0);
            $table->unsignedInteger('goals_against')->default(0);
            $table->integer('goal_difference')->default(0);
            $table->unsignedInteger('points')->default(0);
            $table->boolean('is_tied')->default(false);
            $table->timestamp('rebuilt_at');
            $table->timestamps();
            $table->index(['competition_category_id', 'competition_group_id', 'rank'], 'competition_standings_scope_rank_idx');
            $table->index(['competition_entry_id', 'competition_category_id']);
        });

        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException("Competition standings require a PostgreSQL or SQLite partial-index capable database; [{$driver}] is unsupported.");
        }

        DB::statement('CREATE UNIQUE INDEX competition_standings_category_entry_unique ON competition_standings (competition_category_id, competition_entry_id) WHERE competition_group_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX competition_standings_group_entry_unique ON competition_standings (competition_category_id, competition_group_id, competition_entry_id) WHERE competition_group_id IS NOT NULL');

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE competition_standings ADD CONSTRAINT competition_standings_totals_nonnegative CHECK (rank > 0 AND played >= 0 AND wins >= 0 AND draws >= 0 AND losses >= 0 AND goals_for >= 0 AND goals_against >= 0 AND points >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_standings DROP CONSTRAINT IF EXISTS competition_standings_totals_nonnegative');
        }

        Schema::dropIfExists('competition_standings');
    }
};
