<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Employee;
use App\Models\EmployeeLeaveRequest;
use App\Models\Student;
use App\Models\StudentLeaveRequest;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class LeavePolicyService
{
    public function assertStudentCanSubmit(User $user, Student $student): void
    {
        $this->assertNoSubmissionToday(
            StudentLeaveRequest::query()
                ->where('tenant_id', $student->tenant_id)
                ->where('student_id', $student->id),
            'student',
            $user,
        );
    }

    public function assertEmployeeCanSubmit(User $user, Employee $employee): void
    {
        $this->assertNoSubmissionToday(
            EmployeeLeaveRequest::query()
                ->where('tenant_id', $employee->tenant_id)
                ->where('employee_id', $employee->id),
            'employee',
            $user,
        );
    }

    /** @param Builder<StudentLeaveRequest|EmployeeLeaveRequest> $query */
    private function assertNoSubmissionToday(Builder $query, string $leaveType, User $user): void
    {
        $today = CarbonImmutable::now(TenantTimezone::forUser($user));
        $existing = $query
            // Pengajuan yang ditolak tidak menghabiskan jatah harian: siswa/pegawai
            // boleh langsung mengajukan ulang di hari yang sama.
            ->where('status', '!=', 'rejected')
            ->where('created_at', '>=', $today->startOfDay()->utc())
            ->where('created_at', '<=', $today->endOfDay()->utc())
            ->latest('created_at')
            ->first();

        if ($existing === null) {
            return;
        }

        throw new ApiException(
            'LEAVE_DAILY_LIMIT',
            'Anda sudah mengajukan izin hari ini (' . $today->toDateString() . '). Pengajuan berikutnya dapat dilakukan pada ' . $today->addDay()->toDateString() . '.',
            409,
            [
                'leave_type' => $leaveType,
                'existing_leave_id' => (string) $existing->getKey(),
            ],
        );
    }
}
