<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('min_withdrawal_amount')->nullable();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->unsignedBigInteger('min_withdrawal_amount')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('min_withdrawal_amount');
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn('min_withdrawal_amount');
        });
    }
};
