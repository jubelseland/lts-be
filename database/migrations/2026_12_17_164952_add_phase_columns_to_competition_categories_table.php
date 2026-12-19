<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->unsignedSmallInteger('knockout_qualifier_count')->nullable();
            $table->foreignUuid('phase_template_id')->nullable()->constrained('competition_templates')->restrictOnDelete();
            $table->timestamp('group_phase_closed_at')->nullable();
            $table->foreignUuid('group_phase_closed_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('competition_categories', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('phase_template_id');
            $table->dropConstrainedForeignId('group_phase_closed_by_lts_user_id');
            $table->dropColumn(['knockout_qualifier_count', 'group_phase_closed_at']);
        });
    }
};
