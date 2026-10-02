<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->createAttendanceAndLeave();
    }

    public function down(): void
    {
        foreach ([
            'employee_leave_requests',
            'student_leave_requests',
            'coach_attendance_entries',
            'employee_attendance_entries',
            'student_attendance_entries',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createAttendanceAndLeave(): void
    {
        Schema::create('student_attendance_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('training_session_id')->constrained('training_sessions')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->string('status', 20);
            $table->string('source', 20);
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->unique(['training_session_id', 'student_id']);
            $table->index(['tenant_id', 'student_id', 'created_at']);
        });

        Schema::create('employee_attendance_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('attendance_date');
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 11, 7)->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 11, 7)->nullable();
            $table->decimal('check_in_distance_meters', 10, 2)->nullable();
            $table->decimal('check_out_distance_meters', 10, 2)->nullable();
            $table->integer('check_in_radius_snapshot')->nullable();
            $table->integer('check_out_radius_snapshot')->nullable();
            $table->string('check_in_selfie_path', 255)->nullable();
            $table->string('check_out_selfie_path', 255)->nullable();
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->unique(['employee_id', 'attendance_date']);
            $table->index(['tenant_id', 'attendance_date']);
        });

        Schema::create('coach_attendance_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('training_session_id')->constrained('training_sessions')->restrictOnDelete();
            $table->foreignUuid('coach_profile_id')->constrained('coach_profiles')->restrictOnDelete();
            $table->timestamp('check_in_at')->nullable();
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 11, 7)->nullable();
            $table->decimal('check_in_distance_meters', 10, 2)->nullable();
            $table->integer('check_in_radius_snapshot')->nullable();
            $table->string('check_in_selfie_path', 255)->nullable();
            $table->decimal('check_out_latitude', 10, 7)->nullable();
            $table->decimal('check_out_longitude', 11, 7)->nullable();
            $table->decimal('check_out_distance_meters', 10, 2)->nullable();
            $table->integer('check_out_radius_snapshot')->nullable();
            $table->string('check_out_selfie_path', 255)->nullable();
            $table->string('status', 20);
            $table->text('notes')->nullable();
            $this->timestamps($table);
            $table->unique(['training_session_id', 'coach_profile_id'], 'coach_attendance_session_coach_unique');
            $table->index(['tenant_id', 'coach_profile_id', 'created_at'], 'coach_attendance_tenant_coach_created_index');
        });

        Schema::create('student_leave_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->text('reason');
            $table->string('attachment_path', 255)->nullable();
            $table->string('status', 30);
            $table->foreignUuid('coach_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('coach_reviewed_at')->nullable();
            $table->text('coach_review_notes')->nullable();
            $table->foreignUuid('admin_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('admin_reviewed_at')->nullable();
            $table->text('admin_review_notes')->nullable();
            $table->timestamp('auto_approve_at')->nullable();
            $table->string('approval_source', 20)->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'status', 'start_date']);
        });

        Schema::create('employee_leave_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('employee_id')->constrained('employees')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->text('reason');
            $table->string('attachment_path', 255)->nullable();
            $table->string('status', 20);
            $table->foreignUuid('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $this->timestamps($table);
            $table->index(['tenant_id', 'status', 'start_date']);
        });
    }

    private function timestamps(Blueprint $table): void
    {
        $table->timestamp('created_at');
        $table->timestamp('updated_at');
    }
};
