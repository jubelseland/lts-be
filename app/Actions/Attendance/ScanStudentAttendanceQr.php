<?php

namespace App\Actions\Attendance;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\AttendanceQrService;
use App\Services\NotificationService;
use App\Support\StudentSelfAttendance;
use Illuminate\Support\Facades\DB;

final class ScanStudentAttendanceQr
{
    public function __construct(
        private readonly AttendanceQrService $qrService,
        private readonly NotificationService $notifications,
    ) {}

    public function __invoke(User $studentUser, Student $student, string $token): StudentAttendanceEntry
    {
        $payload = $this->qrService->verify($token);

        if (($payload['tenant_id'] ?? null) !== $studentUser->tenant_id) {
            throw new ApiException('QR_TOKEN_INVALID', 'QR attendance bukan untuk tenant ini', 422);
        }

        $entry = DB::transaction(function () use ($studentUser, $student, $payload): StudentAttendanceEntry {
            $session = TrainingSession::query()
                ->where('tenant_id', $studentUser->tenant_id)
                ->whereKey($payload['training_session_id'])
                ->lockForUpdate()
                ->first();

            $eligible = $session !== null && (
                ($session->squad_id !== null && $student->squadMemberships()
                    ->where('squad_id', $session->squad_id)
                    ->where('status', 'active')
                    ->exists())
                || ($session->tournament_team_id !== null && $student->tournamentRosters()
                    ->where('tournament_team_id', $session->tournament_team_id)
                    ->exists())
            );

            if (! $eligible) {
                throw new ApiException('ATTENDANCE_NOT_ON_ROSTER', 'Siswa tidak terdaftar pada session ini', 422);
            }

            $expectedTeam = $session->squad_id ?: $session->tournament_team_id;

            if ((string) $payload['team_id'] !== (string) $expectedTeam) {
                throw new ApiException('QR_TOKEN_INVALID', 'QR attendance tidak sesuai team session', 422);
            }

            if ($session->attendance_opened_at === null || $session->attendance_closed_at !== null || $session->status !== TrainingSession::STATUS_SCHEDULED) {
                throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
            }

            $existing = StudentAttendanceEntry::query()
                ->where('tenant_id', $studentUser->tenant_id)
                ->where('training_session_id', $session->id)
                ->where('student_id', $student->id)
                ->lockForUpdate()
                ->first();

            StudentSelfAttendance::assertCanRecord($existing);

            if ($existing !== null) {
                // Pelatih sudah menandai alpa/izin/sakit, tapi siswa ternyata datang
                // dan scan QR selama sesi masih dibuka: hadir, terlambat.
                $previousStatus = $existing->status;
                $existing->fill([
                    'status' => 'terlambat',
                    'source' => StudentAttendanceEntry::SOURCE_QR,
                    'checked_at' => now(),
                    'self_checked_in_at' => now(),
                    'recorded_by' => $studentUser->id,
                ])->save();
                $existing->overriddenStatus = $previousStatus;

                return $existing;
            }

            return StudentAttendanceEntry::query()->create([
                'tenant_id' => $studentUser->tenant_id,
                'training_session_id' => $session->id,
                'student_id' => $student->id,
                'status' => 'hadir',
                'source' => StudentAttendanceEntry::SOURCE_QR,
                'checked_at' => now(),
                'self_checked_in_at' => now(),
                'recorded_by' => $studentUser->id,
            ]);
        });

        $this->notifications->create(
            $studentUser,
            'student_attendance_recorded',
            ['id' => 'Absensi siswa tercatat', 'en' => 'Student attendance recorded'],
            StudentSelfAttendance::notificationBody($entry),
            ['student_attendance_id' => (string) $entry->id, 'training_session_id' => (string) $entry->training_session_id, 'status' => $entry->status],
            $entry,
        );

        return $entry;
    }
}
