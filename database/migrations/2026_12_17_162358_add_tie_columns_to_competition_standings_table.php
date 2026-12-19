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
        Schema::table('competition_standings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('tie_group')->nullable();
            $table->boolean('decided_by_draw')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('competition_standings', function (Blueprint $table): void {
            $table->dropColumn(['tie_group', 'decided_by_draw']);
        });
    }
};
