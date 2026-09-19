<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_leave_requests', function (Blueprint $table): void {
            $table->string('leave_type', 30)->default('permission')->after('employee_id');
        });

        DB::table('employee_leave_requests')
            ->whereIn('leave_type', ['official_duty', 'other'])
            ->update(['leave_type' => 'permission']);
    }

    public function down(): void
    {
        Schema::table('employee_leave_requests', function (Blueprint $table): void {
            $table->dropColumn('leave_type');
        });
    }
};
