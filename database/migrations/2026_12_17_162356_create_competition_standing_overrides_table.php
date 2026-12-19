<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('competition_standing_overrides', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->constrained('competition_categories')->cascadeOnDelete();
            $table->foreignUuid('competition_group_id')->nullable()->constrained('competition_groups')->cascadeOnDelete();
            $table->foreignUuid('competition_entry_id')->constrained('competition_entries')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->foreignUuid('decided_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['competition_category_id', 'competition_group_id'], 'competition_standing_overrides_scope_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('competition_standing_overrides');
    }
};
