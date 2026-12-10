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
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->string('province_code', 2)->nullable()->after('province');
            $table->string('regency_code', 5)->nullable()->after('city');
            $table->string('district_code', 8)->nullable()->after('regency_code');
            $table->string('district', 100)->nullable()->after('district_code');
            $table->string('village_code', 13)->nullable()->after('district_code');
            $table->string('village', 100)->nullable()->after('village_code');
            $table->string('postal_code', 5)->nullable()->after('village_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenant_applications', function (Blueprint $table): void {
            $table->dropColumn([
                'province_code',
                'regency_code',
                'district_code',
                'district',
                'village_code',
                'village',
                'postal_code',
            ]);
        });
    }
};
