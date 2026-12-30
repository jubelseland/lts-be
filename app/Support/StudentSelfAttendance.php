<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Models\StudentAttendanceEntry;

/**
 * Aturan absen mandiri siswa (scan QR / selfie + radius) terhadap status
 * yang sudah ada di sesi yang sama.
 *
 * - Belum ada entry: dicatat seperti biasa.
 * - Hadir / terlambat: sudah absen, ditolak (409 ATTENDANCE_ALREADY_EXISTS).
 * - Alpa / izin / sakit yang diisi pelatih sebelum siswa absen sendiri:
 *   ditimpa menjadi "terlambat" (siswa ternyata datang).
 * - Alpa / izin / sakit hasil koreksi pelatih setelah siswa absen sendiri:
 *   ditolak (409 ATTENDANCE_SET_BY_COACH), koreksi pelatih tetap berlaku.
 */
final class StudentSelfAttendance
{
    public static function assertCanRecord(?StudentAttendanceEntry $existing): void
    {
        if ($existing === null) {
            return;
        }

        if ($existing->isPresent()) {
            throw new ApiException('ATTENDANCE_ALREADY_EXISTS', 'Absensi siswa sudah tercatat', 409);
        }

        if ($existing->self_checked_in_at !== null) {
            throw new ApiException(
                'ATTENDANCE_SET_BY_COACH',
                'Status absensi Anda sudah ditetapkan pelatih (' . StudentAttendanceEntry::statusLabel($existing->status) . '). Hubungi pelatih jika ini keliru.',
                409,
                ['status' => $existing->status],
            );
        }
    }

    public static function responseMessage(StudentAttendanceEntry $entry): string
    {
        if ($entry->overriddenStatus === null) {
            return 'Absensi berhasil dicatat';
        }

        return 'Absensi tercatat Terlambat. Status sebelumnya (' . StudentAttendanceEntry::statusLabel($entry->overriddenStatus) . ') sudah diganti.';
    }

    /** @return array{id: string, en: string} */
    public static function notificationBody(StudentAttendanceEntry $entry): array
    {
        if ($entry->overriddenStatus === null) {
            return ['id' => 'Absensi Anda berhasil tercatat.', 'en' => 'Your attendance was recorded successfully.'];
        }

        $previousId = StudentAttendanceEntry::statusLabel($entry->overriddenStatus);
        $previousEn = match ($entry->overriddenStatus) {
            'alpa' => 'Absent',
            'izin' => 'Permit',
            'sakit' => 'Sick',
            default => $previousId,
        };

        return [
            'id' => 'Absensi Anda tercatat Terlambat. Status sebelumnya (' . $previousId . ') sudah diganti.',
            'en' => 'Your attendance was recorded as Late. The previous status (' . $previousEn . ') was replaced.',
        ];
    }
}
