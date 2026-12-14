<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->foreignUuid('reviewed_by_platform_user_id')->nullable()->after('reviewed_by')->constrained('platform_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by_platform_user_id');
        });
    }
};
