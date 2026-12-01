<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_attendance_entries', function (Blueprint $table): void {
            $table->string('attendance_photo_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('student_attendance_entries', function (Blueprint $table): void {
            $table->dropColumn('attendance_photo_path');
        });
    }
};
