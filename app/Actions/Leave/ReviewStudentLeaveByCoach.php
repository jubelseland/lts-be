<?php

namespace App\Actions\Leave;

use App\Exceptions\ApiException;
use App\Models\StudentLeaveRequest;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

final class ReviewStudentLeaveByCoach
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function __invoke(StudentLeaveRequest $leave, User $coach, bool $approve): StudentLeaveRequest
    {
        $coachProfileId = $coach->coachProfile?->getKey();

        if ($coachProfileId === null || ! $leave->student?->squadMemberships()
            ->where('status', 'active')
            ->whereHas('squad.coachAssignments', fn ($query) => $query
                ->active()
                ->where('coach_profile_id', $coachProfileId))
            ->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Izin siswa tidak ditemukan', 404);
        }

        $record = DB::transaction(function () use ($leave, $coach, $approve): StudentLeaveRequest {
            $record = StudentLeaveRequest::query()
                ->where('tenant_id', $coach->tenant_id)
                ->whereKey($leave->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($record->status !== 'submitted') {
                throw new ApiException('LEAVE_ALREADY_REVIEWED', 'Izin sudah direview', 409);
            }

            $record->update([
                'status' => $approve ? 'coach_approved' : 'rejected',
                'coach_reviewed_by' => $coach->id,
                'coach_reviewed_at' => now(),
                'auto_approve_at' => null,
            ]);

            return $record->refresh();
        });

        $coach->loadMissing('employee');
        $student = $record->load('student.user')->student;
        $studentName = $student?->name ?? 'Siswa tidak diketahui';
        $coachName = $coach->employee?->full_name ?? $coach->getFilamentName();
        $leavePeriod = 'Periode izin: ' . $record->start_date?->toDateString() . ' sampai ' . $record->end_date?->toDateString() . '.';
        if ($student?->user instanceof User) {
            $status = $approve ? 'disetujui Coach' : 'ditolak Coach';
            $this->notifications->create(
                $student->user,
                'student_leave_coach_reviewed',
                ['id' => 'Status izin siswa · ' . $studentName, 'en' => 'Student leave status · ' . $studentName],
                ['id' => 'Pengajuan izin Anda ' . $status . ' oleh Coach ' . $coachName . '.', 'en' => 'Your leave request was ' . ($approve ? 'approved' : 'rejected') . ' by Coach ' . $coachName . '.'],
                [
                    'student_leave_id' => (string) $record->id,
                    'status' => $record->status,
                    'subject_name' => $studentName,
                    'subject_label' => 'Siswa',
                    'leave_period' => $leavePeriod,
                    'reason' => $record->reason,
                    'actor_name' => $coachName,
                    'actor_label' => 'Coach reviewer',
                    'context' => $leavePeriod,
                ],
                $record,
            );
        }

        $this->notifications->createForUsers(
            $this->notifications->studentLeaveAdminReviewers((string) $record->tenant_id),
            'student_leave_coach_reviewed',
            $approve
                ? ['id' => 'Izin siswa menunggu Admin · ' . $studentName, 'en' => 'Student leave awaiting Admin · ' . $studentName]
                : ['id' => 'Izin siswa ditolak Coach · ' . $studentName, 'en' => 'Student leave rejected by Coach · ' . $studentName],
            ['id' => 'Siswa ' . $studentName . ' direview oleh Coach ' . $coachName . ' dengan status ' . $record->status . '. ' . $leavePeriod, 'en' => 'Student ' . $studentName . ' was reviewed by Coach ' . $coachName . ' with status ' . $record->status . '. ' . $leavePeriod],
            [
                'student_leave_id' => (string) $record->id,
                'status' => $record->status,
                'subject_name' => $studentName,
                'subject_label' => 'Siswa',
                'leave_period' => $leavePeriod,
                'reason' => $record->reason,
                'actor_name' => $coachName,
                'actor_label' => 'Coach reviewer',
                'context' => $leavePeriod,
            ],
            $record,
        );

        return $record;
    }
}
