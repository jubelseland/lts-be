<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->unsignedBigInteger('reserve_amount')->nullable();
        });

        Schema::table('tenants', function (Blueprint $table): void {
            $table->unsignedBigInteger('reserve_amount')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn('reserve_amount');
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn('reserve_amount');
        });
    }
};
