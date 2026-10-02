<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_attendance_entries', function (Blueprint $table): void {
            $table->string('status', 20)->default('present')->after('attendance_date');
            $table->index(['tenant_id', 'status', 'attendance_date'], 'employee_attendance_tenant_status_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('employee_attendance_entries', function (Blueprint $table): void {
            $table->dropIndex('employee_attendance_tenant_status_date_index');
            $table->dropColumn('status');
        });
    }
};
