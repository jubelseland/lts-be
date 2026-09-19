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
        Schema::table('tenant_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('student_leave_cooldown_days')->default(0)->after('timezone');
            $table->unsignedSmallInteger('employee_leave_cooldown_days')->default(0)->after('student_leave_cooldown_days');
            $table->unsignedSmallInteger('student_leave_min_notice_days')->default(0)->after('employee_leave_cooldown_days');
            $table->unsignedSmallInteger('employee_leave_min_notice_days')->default(0)->after('student_leave_min_notice_days');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tenant_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'student_leave_cooldown_days',
                'employee_leave_cooldown_days',
                'student_leave_min_notice_days',
                'employee_leave_min_notice_days',
            ]);
        });
    }
};
