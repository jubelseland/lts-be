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
        Schema::table('player_achievements', function (Blueprint $table): void {
            $table->string('type', 20)->default('individual')->after('tenant_id');
            $table->foreignUuid('squad_id')->nullable()->after('student_id')->constrained('squads')->nullOnDelete();
            $table->string('location', 200)->nullable()->after('organizer');
            $table->foreignUuid('student_id')->nullable()->change();
            $table->index(['tenant_id', 'type', 'achievement_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('player_achievements', function (Blueprint $table): void {
            $table->dropForeign(['squad_id']);
            $table->dropIndex(['tenant_id', 'type', 'achievement_date']);
            $table->dropColumn(['type', 'squad_id', 'location']);
            $table->foreignUuid('student_id')->nullable(false)->change();
        });
    }
};
