<?php

namespace App\Actions\Attendance;

use App\Exceptions\ApiException;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\StudentSelfAttendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class CheckInStudentAttendance
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * @param  array{latitude: float|int|string, longitude: float|int|string, distance: float, radius: int, selfie_path: ?string, status: string}  $data
     */
    public function __invoke(User $studentUser, Student $student, TrainingSession $trainingSession, array $data): StudentAttendanceEntry
    {
        $entry = DB::transaction(function () use ($studentUser, $student, $trainingSession, $data): StudentAttendanceEntry {
            $session = TrainingSession::query()
                ->where('tenant_id', $studentUser->tenant_id)
                ->whereKey($trainingSession->id)
                ->lockForUpdate()
                ->first();

            if ($session === null || $session->status !== TrainingSession::STATUS_SCHEDULED) {
                throw new ApiException('SESSION_NOT_ACTIVE', 'Session tidak sedang aktif', 422);
            }

            if ($session->attendance_opened_at === null || $session->attendance_closed_at !== null) {
                throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
            }

            if (! $this->studentBelongsToSession($student, $session)) {
                throw new ApiException('ATTENDANCE_NOT_ON_ROSTER', 'Siswa tidak terdaftar pada session ini', 422);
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
                // dan absen sendiri selama sesi masih dibuka: hadir, terlambat.
                $previousStatus = $existing->status;
                $existing->fill([
                    'status' => 'terlambat',
                    'source' => StudentAttendanceEntry::SOURCE_SELFIE,
                    'checked_at' => now(),
                    'self_checked_in_at' => now(),
                    'recorded_by' => $studentUser->id,
                    'check_in_latitude' => $data['latitude'],
                    'check_in_longitude' => $data['longitude'],
                    'check_in_distance_meters' => $data['distance'],
                    'check_in_radius_snapshot' => $data['radius'],
                    'check_in_selfie_path' => $data['selfie_path'],
                ])->save();
                $existing->overriddenStatus = $previousStatus;

                return $existing;
            }

            return StudentAttendanceEntry::query()->create([
                'tenant_id' => $studentUser->tenant_id,
                'training_session_id' => $session->id,
                'student_id' => $student->id,
                'status' => $data['status'],
                'source' => StudentAttendanceEntry::SOURCE_SELFIE,
                'checked_at' => now(),
                'self_checked_in_at' => now(),
                'recorded_by' => $studentUser->id,
                'check_in_latitude' => $data['latitude'],
                'check_in_longitude' => $data['longitude'],
                'check_in_distance_meters' => $data['distance'],
                'check_in_radius_snapshot' => $data['radius'],
                'check_in_selfie_path' => $data['selfie_path'],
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

    private function studentBelongsToSession(Student $student, TrainingSession $session): bool
    {
        if ($session->squad_id !== null && $student->squadMemberships()
            ->where('squad_id', $session->squad_id)
            ->where('status', 'active')
            ->whereDate('starts_at', '<=', $session->session_date)
            ->where(function (Builder $query) use ($session): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $session->session_date);
            })
            ->exists()) {
            return true;
        }

        return $session->tournament_team_id !== null && $student->tournamentRosters()
            ->where('tournament_team_id', $session->tournament_team_id)
            ->exists();
    }
}
