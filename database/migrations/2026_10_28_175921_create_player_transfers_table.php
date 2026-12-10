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
        Schema::create('player_transfers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('player_id')->constrained('players')->restrictOnDelete();
            $table->foreignUuid('from_membership_id')->constrained('player_club_memberships')->restrictOnDelete();
            $table->foreignUuid('to_club_id')->constrained('clubs')->restrictOnDelete();
            $table->date('effective_date');
            $table->string('status', 20)->default('pending');
            $table->text('reason')->nullable();
            $table->foreignUuid('requested_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignUuid('reviewed_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->foreignUuid('resulting_membership_id')->nullable()->unique()->constrained('player_club_memberships')->restrictOnDelete();
            $table->timestamps();
            $table->index(['player_id', 'status']);
            $table->index('from_membership_id');
            $table->index('to_club_id');
            $table->index(['status', 'effective_date']);
        });

        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException("Player transfer uniqueness requires a PostgreSQL or SQLite partial-index capable database; [{$driver}] is unsupported.");
        }

        DB::statement("CREATE UNIQUE INDEX player_transfers_one_pending_per_player ON player_transfers (player_id) WHERE status = 'pending'");

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE player_transfers ADD CONSTRAINT player_transfers_status_valid CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled'))");
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('player_transfers');
    }
};
