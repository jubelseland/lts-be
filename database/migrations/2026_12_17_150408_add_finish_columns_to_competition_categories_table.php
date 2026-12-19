<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->foreignUuid('champion_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->foreignUuid('runner_up_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->foreignUuid('third_place_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->foreignUuid('finished_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('champion_entry_id');
            $table->dropConstrainedForeignId('runner_up_entry_id');
            $table->dropConstrainedForeignId('third_place_entry_id');
            $table->dropColumn('finished_at');
            $table->dropConstrainedForeignId('finished_by_lts_user_id');
        });
    }
};
