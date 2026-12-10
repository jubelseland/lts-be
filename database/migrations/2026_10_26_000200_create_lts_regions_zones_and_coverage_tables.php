<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lts_regions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('lts_zones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('lts_region_id')->constrained('lts_regions')->restrictOnDelete();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['lts_region_id', 'name']);
        });

        Schema::create('lts_zone_regencies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('lts_zone_id')->constrained('lts_zones')->restrictOnDelete();
            $table->char('regency_code', 5);
            $table->timestamps();
            $table->unique('regency_code');
            $table->foreign('regency_code')
                ->references('code')
                ->on(config('wilayah.table_names.regencies', 'lts_admin_regencies'))
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lts_zone_regencies');
        Schema::dropIfExists('lts_zones');
        Schema::dropIfExists('lts_regions');
    }
};
