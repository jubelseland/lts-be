<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->rebuildSqliteTable('selfie');

            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE student_attendance_entries DROP CONSTRAINT IF EXISTS student_attendance_entries_source_check');
        }

        DB::table('student_attendance_entries')
            ->where('source', 'face')
            ->update(['source' => 'selfie']);

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE student_attendance_entries ADD CONSTRAINT student_attendance_entries_source_check CHECK (source IN ('qr', 'manual', 'selfie'))");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->rebuildSqliteTable('face');

            return;
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE student_attendance_entries DROP CONSTRAINT IF EXISTS student_attendance_entries_source_check');
        }

        DB::table('student_attendance_entries')
            ->where('source', 'selfie')
            ->update(['source' => 'face']);

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE student_attendance_entries ADD CONSTRAINT student_attendance_entries_source_check CHECK (source IN ('qr', 'manual', 'face'))");
        }
    }

    private function rebuildSqliteTable(string $selfieSource): void
    {
        $sourceExpression = $selfieSource === 'selfie'
            ? "CASE WHEN source = 'face' THEN 'selfie' ELSE source END"
            : "CASE WHEN source = 'selfie' THEN 'face' ELSE source END";

        $sourceValues = $selfieSource === 'selfie'
            ? "'qr', 'manual', 'selfie'"
            : "'qr', 'manual', 'face'";

        foreach (['student_attendance_entries_training_session_id_student_id_unique', 'student_attendance_entries_tenant_id_student_id_created_at_index', 'student_attendance_new_session_student_unique', 'student_attendance_new_tenant_student_created_index'] as $index) {
            DB::statement("DROP INDEX IF EXISTS {$index}");
        }

        Schema::create('student_attendance_entries_new', function (Blueprint $table) use ($sourceValues): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignUuid('training_session_id')->constrained('training_sessions')->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained('students')->restrictOnDelete();
            $table->enum('status', ['hadir', 'terlambat', 'izin', 'sakit', 'alpa']);
            $table->enum('source', explode(', ', str_replace("'", '', $sourceValues)));
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 11, 7)->nullable();
            $table->decimal('check_in_distance_meters', 10, 2)->nullable();
            $table->integer('check_in_radius_snapshot')->nullable();
            $table->string('check_in_selfie_path', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['training_session_id', 'student_id'], 'student_attendance_new_session_student_unique');
            $table->index(['tenant_id', 'student_id', 'created_at'], 'student_attendance_new_tenant_student_created_index');
        });

        DB::statement(
            'INSERT INTO student_attendance_entries_new (id, tenant_id, training_session_id, student_id, status, source, checked_at, recorded_by, check_in_latitude, check_in_longitude, check_in_distance_meters, check_in_radius_snapshot, check_in_selfie_path, notes, created_at, updated_at) '
            . "SELECT id, tenant_id, training_session_id, student_id, status, {$sourceExpression}, checked_at, recorded_by, check_in_latitude, check_in_longitude, check_in_distance_meters, check_in_radius_snapshot, check_in_selfie_path, notes, created_at, updated_at FROM student_attendance_entries",
        );

        Schema::disableForeignKeyConstraints();
        Schema::drop('student_attendance_entries');
        Schema::rename('student_attendance_entries_new', 'student_attendance_entries');
        Schema::enableForeignKeyConstraints();
    }
};
