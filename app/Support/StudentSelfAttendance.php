<?php

namespace App\Support;

use App\Exceptions\ApiException;
use App\Models\AttendanceSetting;
use App\Models\StudentAttendanceEntry;
use App\Models\TrainingSession;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Aturan absen mandiri siswa (scan QR / selfie + radius) selama absensi sesi dibuka.
 *
 * - Hadir bila absen sebelum atau tepat pada jam mulai sesi ditambah toleransi keterlambatan siswa
 *   (pengaturan absensi SSB, default 0 menit), terlambat bila lewat.
 * - Belum ada entry: dicatat dengan status itu.
 * - Hadir / terlambat: sudah absen, ditolak (409 ATTENDANCE_ALREADY_EXISTS).
 * - Alpa / izin / sakit dari pelatih: ditimpa dengan status itu. Pelatih boleh menimpanya
 *   lagi dan siswa boleh menimpa ulang, selama absensi sesi masih dibuka.
 */
final class StudentSelfAttendance
{
    public static function assertCanRecord(?StudentAttendanceEntry $existing): void
    {
        if ($existing?->isPresent()) {
            throw new ApiException('ATTENDANCE_ALREADY_EXISTS', 'Absensi siswa sudah tercatat', 409);
        }
    }

    public static function statusAt(TrainingSession $session, DateTimeInterface $moment): string
    {
        if (blank($session->start_time)) {
            return 'hadir';
        }

        $timezone = TenantTimezone::forTenantId($session->tenant_id);
        $startsAt = CarbonImmutable::parse(
            $session->session_date->toDateString() . ' ' . substr((string) $session->start_time, 0, 5),
            $timezone,
        );
        $toleranceMinutes = (int) AttendanceSetting::query()
            ->where('tenant_id', $session->tenant_id)
            ->value('student_late_tolerance_minutes');

        return CarbonImmutable::instance($moment)->timezone($timezone)->startOfMinute()->lessThanOrEqualTo($startsAt->addMinutes($toleranceMinutes))
            ? 'hadir'
            : 'terlambat';
    }

    public static function responseMessage(StudentAttendanceEntry $entry): string
    {
        if ($entry->overriddenStatus === null) {
            return 'Absensi berhasil dicatat';
        }

        return 'Absensi tercatat ' . StudentAttendanceEntry::statusLabel($entry->status)
            . '. Status sebelumnya (' . StudentAttendanceEntry::statusLabel($entry->overriddenStatus) . ') sudah diganti.';
    }

    /** @return array{id: string, en: string} */
    public static function notificationBody(StudentAttendanceEntry $entry): array
    {
        if ($entry->overriddenStatus === null) {
            return ['id' => 'Absensi Anda berhasil tercatat.', 'en' => 'Your attendance was recorded successfully.'];
        }

        return [
            'id' => 'Absensi Anda tercatat ' . StudentAttendanceEntry::statusLabel($entry->status)
                . '. Status sebelumnya (' . StudentAttendanceEntry::statusLabel($entry->overriddenStatus) . ') sudah diganti.',
            'en' => 'Your attendance was recorded as ' . self::englishStatusLabel($entry->status)
                . '. The previous status (' . self::englishStatusLabel($entry->overriddenStatus) . ') was replaced.',
        ];
    }

    private static function englishStatusLabel(?string $status): string
    {
        return match ($status) {
            'hadir' => 'Present',
            'terlambat' => 'Late',
            'izin' => 'Permit',
            'sakit' => 'Sick',
            'alpa' => 'Absent',
            default => (string) $status,
        };
    }
}
