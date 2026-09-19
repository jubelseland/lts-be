<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_leave_requests', function (Blueprint $table): void {
            $table->string('idempotency_key', 120)->nullable()->after('attachment_path');
            $table->string('idempotency_hash', 64)->nullable()->after('idempotency_key');
            $table->unique(['tenant_id', 'student_id', 'idempotency_key'], 'student_leave_idempotency_unique');
        });

        Schema::table('employee_leave_requests', function (Blueprint $table): void {
            $table->string('idempotency_key', 120)->nullable()->after('attachment_path');
            $table->string('idempotency_hash', 64)->nullable()->after('idempotency_key');
            $table->unique(['tenant_id', 'employee_id', 'idempotency_key'], 'employee_leave_idempotency_unique');
        });
    }

    public function down(): void
    {
        Schema::table('student_leave_requests', function (Blueprint $table): void {
            $table->dropUnique('student_leave_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'idempotency_hash']);
        });

        Schema::table('employee_leave_requests', function (Blueprint $table): void {
            $table->dropUnique('employee_leave_idempotency_unique');
            $table->dropColumn(['idempotency_key', 'idempotency_hash']);
        });
    }
};
