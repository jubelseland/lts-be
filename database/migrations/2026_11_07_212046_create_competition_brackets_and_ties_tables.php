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
        Schema::create('competition_brackets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->unique()->constrained('competition_categories')->restrictOnDelete();
            $table->foreignUuid('competition_template_id')->constrained('competition_templates')->restrictOnDelete();
            $table->string('status', 20)->default('generated');
            $table->foreignUuid('generated_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestampTz('generated_at')->nullable();
            $table->foreignUuid('locked_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->timestampTz('locked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('competition_bracket_ties', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_bracket_id')->constrained('competition_brackets')->restrictOnDelete();
            $table->foreignUuid('competition_round_id')->constrained('competition_rounds')->restrictOnDelete();
            $table->unsignedInteger('tie_number');
            $table->unsignedInteger('sort_order');
            $table->foreignUuid('home_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->foreignUuid('away_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->foreignUuid('home_source_tie_id')->nullable();
            $table->foreignUuid('away_source_tie_id')->nullable();
            $table->foreignUuid('winner_entry_id')->nullable()->constrained('competition_entries')->restrictOnDelete();
            $table->boolean('home_bye')->default(false);
            $table->boolean('away_bye')->default(false);
            $table->timestampTz('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['competition_round_id', 'tie_number'], 'competition_bracket_ties_round_number_unique');
            $table->index(['competition_bracket_id', 'sort_order'], 'competition_bracket_ties_bracket_sort_index');
        });

        Schema::table('competition_bracket_ties', function (Blueprint $table): void {
            $table->foreign('home_source_tie_id', 'competition_bracket_ties_home_source_tie_id_foreign')
                ->references('id')->on('competition_bracket_ties')->restrictOnDelete();
            $table->foreign('away_source_tie_id', 'competition_bracket_ties_away_source_tie_id_foreign')
                ->references('id')->on('competition_bracket_ties')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('competition_bracket_ties');
        Schema::dropIfExists('competition_brackets');
    }
};
