<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competition_entries', function (Blueprint $table): void {
            $table->timestamp('disqualified_at')->nullable();
            $table->foreignUuid('disqualified_by_lts_user_id')->nullable()->constrained('lts_users')->nullOnDelete();
            $table->text('disqualification_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('competition_entries', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('disqualified_by_lts_user_id');
            $table->dropColumn(['disqualified_at', 'disqualification_reason']);
        });
    }
};
