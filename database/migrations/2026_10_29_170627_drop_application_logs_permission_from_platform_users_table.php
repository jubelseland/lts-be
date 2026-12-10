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
        if (Schema::hasColumn('platform_users', 'can_view_application_logs')) {
            Schema::table('platform_users', function (Blueprint $table): void {
                $table->dropColumn('can_view_application_logs');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('platform_users', 'can_view_application_logs')) {
            Schema::table('platform_users', function (Blueprint $table): void {
                $table->boolean('can_view_application_logs')->default(false);
            });
        }
    }
};
