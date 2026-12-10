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
            $table->char('main_province_code', 2)->nullable()->after('main_address');
            $table->char('main_regency_code', 5)->nullable()->after('main_province');
            $table->char('main_district_code', 8)->nullable()->after('main_city');
            $table->string('main_village_code', 13)->nullable()->after('main_district');
            $table->string('main_village', 100)->nullable()->after('main_village_code');
            $table->foreignUuid('lts_zone_id')->nullable()->after('main_postal_code')->constrained('lts_zones')->restrictOnDelete();
            $table->index('main_regency_code');
            $table->index('lts_zone_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropIndex(['main_regency_code']);
            $table->dropIndex(['lts_zone_id']);
            $table->dropConstrainedForeignId('lts_zone_id');
            $table->dropColumn([
                'main_province_code',
                'main_regency_code',
                'main_district_code',
                'main_village_code',
                'main_village',
            ]);
        });
    }
};
