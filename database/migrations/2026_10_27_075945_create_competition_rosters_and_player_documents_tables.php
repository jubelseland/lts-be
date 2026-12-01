<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_rosters', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_entry_id')->constrained('competition_entries')->restrictOnDelete();
            $table->foreignUuid('player_id')->constrained('players')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('jersey_number')->nullable();
            $table->foreignUuid('verified_club_membership_id')->nullable()->constrained('player_club_memberships')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignUuid('reviewed_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignUuid('withdrawn_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('withdrawal_reason')->nullable();
            $table->text('verification_notes')->nullable();
            $table->timestamps();
            $table->index(['competition_entry_id', 'status']);
            $table->index(['player_id', 'status']);
        });

        Schema::create('player_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('player_id')->constrained('players')->restrictOnDelete();
            $table->string('type', 40);
            $table->string('label', 180)->nullable();
            $table->string('original_name', 255);
            $table->string('file_path', 500)->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->date('issued_at')->nullable();
            $table->date('expires_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignUuid('created_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['player_id', 'type']);
        });

        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['pgsql', 'sqlite'], true)) {
            throw new RuntimeException("Competition roster uniqueness requires a PostgreSQL or SQLite partial-index capable database; [{$driver}] is unsupported.");
        }

        DB::statement("CREATE UNIQUE INDEX competition_rosters_one_active_player_per_entry ON competition_rosters (competition_entry_id, player_id) WHERE status NOT IN ('rejected', 'withdrawn')");
    }

    public function down(): void
    {
        Schema::dropIfExists('player_documents');
        Schema::dropIfExists('competition_rosters');
    }
};
