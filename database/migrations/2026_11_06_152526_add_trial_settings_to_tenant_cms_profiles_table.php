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
        Schema::table('tenant_cms_profiles', function (Blueprint $table): void {
            $table->boolean('trial_enabled')->default(false);
            $table->unsignedSmallInteger('trial_duration_days')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenant_cms_profiles', function (Blueprint $table): void {
            $table->dropColumn(['trial_enabled', 'trial_duration_days']);
        });
    }
};
