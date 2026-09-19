<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_settings', function (Blueprint $table): void {
            $table->time('work_start_time')->default('07:00:00')->after('tenant_id');
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(30)->after('work_start_time');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_settings', function (Blueprint $table): void {
            $table->dropColumn(['work_start_time', 'late_tolerance_minutes']);
        });
    }
};
