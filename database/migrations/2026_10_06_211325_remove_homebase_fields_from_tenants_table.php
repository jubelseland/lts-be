<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn([
                'homebase_name',
                'homebase_address',
                'homebase_description',
                'homebase_quality',
                'homebase_map_url',
                'is_verified',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('homebase_name', 150)->nullable();
            $table->text('homebase_address')->nullable();
            $table->text('homebase_description')->nullable();
            $table->string('homebase_quality', 150)->nullable();
            $table->text('homebase_map_url')->nullable();
            $table->boolean('is_verified')->default(false);
        });
    }
};
