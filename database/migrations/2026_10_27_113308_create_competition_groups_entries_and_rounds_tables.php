<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competition_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->constrained('competition_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('normalized_name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('max_entries')->nullable();
            $table->timestamps();
            $table->unique(['competition_category_id', 'normalized_name'], 'competition_groups_category_name_unique');
            $table->index(['competition_category_id', 'sort_order'], 'competition_groups_category_sort_index');
        });

        Schema::create('competition_group_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_group_id')->constrained('competition_groups')->restrictOnDelete();
            $table->foreignUuid('competition_entry_id')->unique('competition_group_entries_entry_unique')->constrained('competition_entries')->restrictOnDelete();
            $table->unsignedInteger('seed_number')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['competition_group_id', 'seed_number'], 'competition_group_entries_group_seed_unique');
            $table->index(['competition_group_id', 'sort_order'], 'competition_group_entries_group_sort_index');
        });

        Schema::create('competition_rounds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('competition_category_id')->constrained('competition_categories')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('normalized_name', 120);
            $table->string('code', 40)->nullable();
            $table->string('normalized_code', 40)->nullable();
            $table->string('kind', 20);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedInteger('expected_participants')->nullable();
            $table->timestamps();
            $table->unique(['competition_category_id', 'normalized_name'], 'competition_rounds_category_name_unique');
            $table->unique(['competition_category_id', 'normalized_code'], 'competition_rounds_category_code_unique');
            $table->index(['competition_category_id', 'sort_order'], 'competition_rounds_category_sort_index');
            $table->index(['competition_category_id', 'kind'], 'competition_rounds_category_kind_index');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE competition_groups ADD CONSTRAINT competition_groups_max_entries_positive CHECK (max_entries IS NULL OR max_entries > 0)');
            DB::statement('ALTER TABLE competition_groups ADD CONSTRAINT competition_groups_sort_order_nonnegative CHECK (sort_order >= 0)');
            DB::statement('ALTER TABLE competition_group_entries ADD CONSTRAINT competition_group_entries_seed_positive CHECK (seed_number IS NULL OR seed_number > 0)');
            DB::statement('ALTER TABLE competition_group_entries ADD CONSTRAINT competition_group_entries_sort_order_nonnegative CHECK (sort_order >= 0)');
            DB::statement("ALTER TABLE competition_rounds ADD CONSTRAINT competition_rounds_kind_valid CHECK (kind IN ('knockout', 'placement'))");
            DB::statement('ALTER TABLE competition_rounds ADD CONSTRAINT competition_rounds_expected_participants_minimum CHECK (expected_participants IS NULL OR expected_participants >= 2)');
            DB::statement('ALTER TABLE competition_rounds ADD CONSTRAINT competition_rounds_sort_order_nonnegative CHECK (sort_order >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('competition_rounds');
        Schema::dropIfExists('competition_group_entries');
        Schema::dropIfExists('competition_groups');
    }
};
