<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $this->rebuildSqliteStudentAttendanceEntries(true);

            return;
        }

        Schema::table('student_attendance_entries', function (Blueprint $table) {
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 11, 7)->nullable();
            $table->decimal('check_in_distance_meters', 10, 2)->nullable();
            $table->integer('check_in_radius_snapshot')->nullable();
            $table->string('check_in_selfie_path', 255)->nullable();
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE student_attendance_entries DROP CONSTRAINT IF EXISTS student_attendance_entries_source_check');
            DB::statement("ALTER TABLE student_attendance_entries ADD CONSTRAINT student_attendance_entries_source_check CHECK (source IN ('qr', 'manual', 'face'))");
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            $this->rebuildSqliteStudentAttendanceEntries(false);

            return;
        }

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE student_attendance_entries DROP CONSTRAINT IF EXISTS student_attendance_entries_source_check');
        }

        Schema::table('student_attendance_entries', function (Blueprint $table) {
            $table->dropColumn([
                'check_in_latitude',
                'check_in_longitude',
                'check_in_distance_meters',
                'check_in_radius_snapshot',
                'check_in_selfie_path',
            ]);
        });

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE student_attendance_entries ADD CONSTRAINT student_attendance_entries_source_check CHECK (source IN ('qr', 'manual'))");
        }
    }

    private function rebuildSqliteStudentAttendanceEntries(bool $includeLocationFields): void
    {
        Schema::create('student_attendance_entries_new', function (Blueprint $table) use ($includeLocationFields): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('training_session_id')->constrained('training_sessions')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->enum('status', ['hadir', 'terlambat', 'izin', 'sakit', 'alpa']);
            $table->enum('source', $includeLocationFields ? ['qr', 'manual', 'face'] : ['qr', 'manual']);
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();

            if ($includeLocationFields) {
                $table->decimal('check_in_latitude', 10, 7)->nullable();
                $table->decimal('check_in_longitude', 11, 7)->nullable();
                $table->decimal('check_in_distance_meters', 10, 2)->nullable();
                $table->integer('check_in_radius_snapshot')->nullable();
                $table->string('check_in_selfie_path', 255)->nullable();
            }

            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['training_session_id', 'student_id'], 'student_attendance_new_session_student_unique');
            $table->index(['tenant_id', 'student_id', 'created_at'], 'student_attendance_new_tenant_student_created_index');
        });

        $locationColumns = $includeLocationFields
            ? ', NULL, NULL, NULL, NULL, NULL'
            : '';

        DB::statement(
            'INSERT INTO student_attendance_entries_new (id, tenant_id, training_session_id, student_id, status, source, checked_at, recorded_by'
            . ($includeLocationFields ? ', check_in_latitude, check_in_longitude, check_in_distance_meters, check_in_radius_snapshot, check_in_selfie_path' : '')
            . ', notes, created_at, updated_at) '
            . 'SELECT id, tenant_id, training_session_id, student_id, status, source, checked_at, recorded_by'
            . $locationColumns
            . ', notes, created_at, updated_at FROM student_attendance_entries',
        );

        Schema::disableForeignKeyConstraints();
        Schema::drop('student_attendance_entries');
        Schema::rename('student_attendance_entries_new', 'student_attendance_entries');
        Schema::enableForeignKeyConstraints();
    }
};
