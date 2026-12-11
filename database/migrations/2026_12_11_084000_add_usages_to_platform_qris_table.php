<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Let the platform keep several QRIS, each tagged with what it collects. The QRIS that was active
     * keeps collecting student bills.
     */
    public function up(): void
    {
        Schema::table('platform_qris', function (Blueprint $table): void {
            $table->json('usages')->nullable();
        });

        DB::table('platform_qris')->where('is_active', true)->update(['usages' => json_encode(['student_bill'])]);
        DB::table('platform_qris')->where('is_active', false)->update(['usages' => json_encode([])]);
    }

    public function down(): void
    {
        Schema::table('platform_qris', function (Blueprint $table): void {
            $table->dropColumn('usages');
        });
    }
};
