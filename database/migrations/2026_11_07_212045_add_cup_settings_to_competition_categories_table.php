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
        Schema::table('competition_categories', function (Blueprint $table) {
            $table->foreignUuid('competition_template_id')->nullable()->after('competition_age_group_id')
                ->constrained('competition_templates')->restrictOnDelete();
            $table->unsignedInteger('team_limit')->nullable()->after('max_roster_size');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('competition_categories', function (Blueprint $table) {
            $table->dropConstrainedForeignId('competition_template_id');
            $table->dropColumn('team_limit');
        });
    }
};
