<?php

namespace App\Actions\Leave;

use App\Exceptions\ApiException;
use App\Models\StudentLeaveRequest;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;

final class ReviewStudentLeaveByAdmin
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function __invoke(StudentLeaveRequest $leave, User $admin, bool $approve, ?string $reviewNotes = null): StudentLeaveRequest
    {
        $record = DB::transaction(function () use ($leave, $admin, $approve, $reviewNotes): StudentLeaveRequest {
            $record = StudentLeaveRequest::query()
                ->where('tenant_id', $admin->tenant_id)
                ->whereKey($leave->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($record->status, ['submitted', 'coach_approved'], true)) {
                throw new ApiException('LEAVE_NOT_READY', 'Izin tidak dapat direview Admin pada status saat ini', 422);
            }

            $record->update([
                'status' => $approve ? 'approved' : 'rejected',
                'admin_reviewed_by' => $admin->id,
                'admin_reviewed_at' => now(),
                'admin_review_notes' => $reviewNotes,
                'approval_source' => $approve ? 'admin' : null,
            ]);

            return $record->refresh();
        });

        $student = $record->load('student.user')->student;
        if ($student?->user instanceof User) {
            $studentName = $student->name;
            $adminName = $admin->getFilamentName();
            $this->notifications->create(
                $student->user,
                'student_leave_admin_reviewed',
                ['id' => 'Keputusan izin siswa · ' . $studentName, 'en' => 'Student leave decision · ' . $studentName],
                ['id' => 'Pengajuan izin ' . $studentName . ' ' . ($approve ? 'disetujui' : 'ditolak') . ' Admin.', 'en' => 'Leave request for ' . $studentName . ' was ' . ($approve ? 'approved' : 'rejected') . ' by the administrator.'],
                [
                    'student_leave_id' => (string) $record->id,
                    'status' => $record->status,
                    'subject_name' => $studentName,
                    'subject_label' => 'Siswa',
                    'leave_period' => 'Periode izin: ' . $record->start_date?->toDateString() . ' sampai ' . $record->end_date?->toDateString() . '.',
                    'reason' => $record->reason,
                    'actor_name' => $adminName,
                    'actor_label' => 'Admin reviewer',
                ],
                $record,
            );
        }

        return $record;
    }
}
