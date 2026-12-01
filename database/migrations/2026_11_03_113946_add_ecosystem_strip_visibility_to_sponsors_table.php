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
        Schema::table('sponsors', function (Blueprint $table): void {
            $table->boolean('show_in_ecosystem_strip')->default(false)->after('is_active');
            $table->boolean('show_in_sponsors_section')->default(true)->after('show_in_ecosystem_strip');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sponsors', function (Blueprint $table): void {
            $table->dropColumn(['show_in_ecosystem_strip', 'show_in_sponsors_section']);
        });
    }
};
