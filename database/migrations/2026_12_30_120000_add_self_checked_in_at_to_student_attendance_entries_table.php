<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Penanda siswa pernah absen sendiri (QR / selfie) di sesi ini. Tidak
     * dihapus saat pelatih mengubah status, supaya koreksi pelatih atas
     * absen mandiri tidak bisa dibatalkan siswa dengan scan ulang.
     */
    public function up(): void
    {
        Schema::table('student_attendance_entries', function (Blueprint $table): void {
            $table->timestamp('self_checked_in_at')->nullable();
        });

        DB::table('student_attendance_entries')
            ->whereIn('source', ['qr', 'selfie'])
            ->update(['self_checked_in_at' => DB::raw('COALESCE(checked_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('student_attendance_entries', function (Blueprint $table): void {
            $table->dropColumn('self_checked_in_at');
        });
    }
};
