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
        Schema::table('tenants', function (Blueprint $table): void {
            $table->text('main_address')->nullable()->after('address');
            $table->string('main_province', 100)->nullable()->after('main_address');
            $table->string('main_city', 100)->nullable()->after('main_province');
            $table->string('main_district', 100)->nullable()->after('main_city');
            $table->string('main_postal_code', 20)->nullable()->after('main_district');
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn([
                'main_address',
                'main_province',
                'main_city',
                'main_district',
                'main_postal_code',
            ]);
        });
    }
};
