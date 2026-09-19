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
        Schema::table('training_schedule_templates', function (Blueprint $table): void {
            $table->text('training_focus_description')->nullable()->after('training_focus');
        });

        Schema::table('training_sessions', function (Blueprint $table): void {
            $table->text('training_focus_description')->nullable()->after('training_focus');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('training_sessions', function (Blueprint $table): void {
            $table->dropColumn('training_focus_description');
        });

        Schema::table('training_schedule_templates', function (Blueprint $table): void {
            $table->dropColumn('training_focus_description');
        });
    }
};
