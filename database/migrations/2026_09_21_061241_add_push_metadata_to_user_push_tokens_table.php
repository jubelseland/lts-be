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
        Schema::table('user_push_tokens', function (Blueprint $table): void {
            $table->string('client_type', 20)->default('pwa')->after('platform');
            $table->timestamp('last_sent_at')->nullable()->after('last_used_at');
            $table->string('last_error_code', 100)->nullable()->after('last_sent_at');
            $table->index(['tenant_id', 'user_id', 'client_type', 'is_active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_push_tokens', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'user_id', 'client_type', 'is_active']);
            $table->dropColumn(['client_type', 'last_sent_at', 'last_error_code']);
        });
    }
};
