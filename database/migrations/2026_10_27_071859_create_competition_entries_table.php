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
        Schema::create('competition_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->constrained('competition_categories')->restrictOnDelete();
            $table->foreignUuid('club_id')->constrained('clubs')->restrictOnDelete();
            $table->string('display_name', 180);
            $table->string('normalized_display_name', 180);
            $table->string('status', 30)->default('draft');
            $table->text('admin_notes')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('review_started_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignUuid('reviewed_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignUuid('withdrawn_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('withdrawal_reason')->nullable();
            $table->timestamps();
            $table->index(['competition_category_id', 'status']);
            $table->index(['club_id', 'status']);
            $table->index(['status', 'submitted_at']);
            $table->index('reviewed_at');
        });

        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException("Competition entry uniqueness requires a PostgreSQL or SQLite partial-index capable database; [{$driver}] is unsupported.");
        }

        DB::statement("CREATE UNIQUE INDEX competition_entries_one_active_name ON competition_entries (club_id, competition_category_id, normalized_display_name) WHERE status NOT IN ('rejected', 'withdrawn')");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('competition_entries');
    }
};
