<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Actions\Leave\ReviewEmployeeLeave;
use App\Exceptions\ApiException;
use App\Models\AgeClass;
use App\Models\EmployeeLeaveRequest;
use App\Models\Injury;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\TrainingSession;
use App\Services\AttendanceQrService;
use App\Services\InjuryService;
use App\Services\TrainingSessionService;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

trait AdminPwaEndpoints
{
    public function createAdminSession(Request $request): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.create');
        $data = $request->validate([
            'training_period_id' => ['sometimes', 'nullable', 'uuid'],
            'squad_id' => ['sometimes', 'nullable', 'uuid', 'required_without:tournament_team_id'],
            'tournament_team_id' => ['sometimes', 'nullable', 'uuid', 'required_without:squad_id'],
            'coach_profile_id' => ['sometimes', 'nullable', 'uuid'],
            'session_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s'],
            'location' => ['sometimes', 'nullable', 'string', 'max:150'],
            'training_focus' => ['sometimes', 'nullable', 'string', 'max:150'],
            'training_focus_description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);
        $record = app(TrainingSessionService::class)->create($user, $data);

        return $this->success($record->load(['squad', 'tournamentTeam', 'coachProfile.employee'])->toArray(), 'Sesi latihan berhasil dibuat', 201);
    }

    public function adminSessions(Request $request): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.view');
        $filters = $request->validate([
            'status' => ['sometimes', 'in:' . implode(',', [TrainingSession::STATUS_SCHEDULED, TrainingSession::STATUS_COMPLETED, TrainingSession::STATUS_CANCELLED])],
            'age_class_id' => ['sometimes', 'uuid'],
            'squad_id' => ['sometimes', 'uuid'],
        ]);
        $query = app(TrainingSessionService::class)->queryForWeb($user)->with(['squad.ageClass', 'tournamentTeam.squad.ageClass', 'coachProfile.employee']);

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        if (filled($filters['age_class_id'] ?? null)) {
            $query->where(function (Builder $ownerQuery) use ($filters): void {
                $ownerQuery
                    ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery->where('age_class_id', $filters['age_class_id']))
                    ->orWhereHas('tournamentTeam.squad', fn (Builder $squadQuery): Builder => $squadQuery->where('age_class_id', $filters['age_class_id']));
            });
        }

        if (filled($filters['squad_id'] ?? null)) {
            $query->where(function (Builder $ownerQuery) use ($filters): void {
                $ownerQuery
                    ->where('squad_id', $filters['squad_id'])
                    ->orWhereHas('tournamentTeam', fn (Builder $teamQuery): Builder => $teamQuery->where('squad_id', $filters['squad_id']));
            });
        }

        return $this->success($this->paginateOrGet($query, $request));
    }

    public function adminSessionFilters(Request $request): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.view');
        $data = $request->validate(['age_class_id' => ['sometimes', 'uuid']]);
        $ageClasses = AgeClass::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->orderBy('age')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'age']);
        $squads = collect();

        if (filled($data['age_class_id'] ?? null)) {
            $squads = Squad::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('age_class_id', $data['age_class_id'])
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'age_class_id', 'code', 'name']);
        }

        return $this->success([
            'age_classes' => $ageClasses,
            'squads' => $squads,
        ]);
    }

    public function adminSession(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.view');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);
        $record->load(['squad.ageClass', 'tournamentTeam.squad.ageClass', 'coachProfile.employee']);

        return $this->success($record->toArray());
    }

    public function adminEmployeeLeaves(Request $request): JsonResponse
    {
        $user = $this->employeePermission($request, 'employee_leave.view');
        $filters = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:submitted,approved,rejected'],
            'role' => ['sometimes', 'nullable', 'in:official,coach'],
            'employee_id' => ['sometimes', 'nullable', 'uuid'],
            'leave_type' => ['sometimes', 'nullable', 'in:' . implode(',', EmployeeLeaveRequest::types())],
            'from' => ['sometimes', 'nullable', 'date'],
            'until' => ['sometimes', 'nullable', 'date', 'after_or_equal:from'],
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
        ]);

        $query = EmployeeLeaveRequest::query()
            ->where('tenant_id', $user->tenant_id)
            ->with('employee.coachProfile')
            ->latest('created_at');

        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        if (($filters['role'] ?? null) === 'coach') {
            $query->whereHas('employee.coachProfile');
        } elseif (($filters['role'] ?? null) === 'official') {
            $query->whereDoesntHave('employee.coachProfile');
        }

        if (filled($filters['employee_id'] ?? null)) {
            $query->where('employee_id', $filters['employee_id']);
        }

        if (filled($filters['leave_type'] ?? null)) {
            $query->where('leave_type', $filters['leave_type']);
        }

        if (filled($filters['from'] ?? null)) {
            $query->whereDate('end_date', '>=', $filters['from']);
        }

        if (filled($filters['until'] ?? null)) {
            $query->whereDate('start_date', '<=', $filters['until']);
        }

        if (filled($filters['search'] ?? null)) {
            $query->whereHas('employee', function (Builder $employeeQuery) use ($filters): void {
                $employeeQuery->where('full_name', 'like', '%' . $filters['search'] . '%')
                    ->orWhere('employee_number', 'like', '%' . $filters['search'] . '%');
            });
        }

        return $this->success($this->adminEmployeeLeavePayload($this->paginateOrGet($query, $request)));
    }

    public function adminEmployeeLeave(Request $request, string $leave): JsonResponse
    {
        $user = $this->employeePermission($request, 'employee_leave.view');
        $record = EmployeeLeaveRequest::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($leave)
            ->with('employee.coachProfile')
            ->first();

        if ($record === null) {
            throw $this->notFound('Izin Official tidak ditemukan');
        }

        return $this->success($this->adminEmployeeLeavePayload($record->toArray()));
    }

    public function approveAdminEmployeeLeave(Request $request, string $leave): JsonResponse
    {
        return $this->reviewAdminEmployeeLeave($request, $leave, true);
    }

    public function rejectAdminEmployeeLeave(Request $request, string $leave): JsonResponse
    {
        return $this->reviewAdminEmployeeLeave($request, $leave, false);
    }

    private function reviewAdminEmployeeLeave(Request $request, string $leave, bool $approve): JsonResponse
    {
        $user = $this->employeePermission($request, $approve ? 'employee_leave.approve' : 'employee_leave.reject');
        $data = $request->validate([
            'review_notes' => $approve
                ? ['sometimes', 'nullable', 'string', 'max:5000']
                : ['required', 'string', 'max:5000'],
        ]);
        $record = EmployeeLeaveRequest::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($leave)
            ->first();

        if ($record === null) {
            throw $this->notFound('Izin Official tidak ditemukan');
        }

        $reviewed = app(ReviewEmployeeLeave::class)($record, $user, $approve, $data['review_notes'] ?? null);
        $reviewed->load('employee.coachProfile');

        return $this->success(
            $this->adminEmployeeLeavePayload($reviewed->toArray()),
            $approve ? 'Izin Official disetujui' : 'Izin Official ditolak',
        );
    }

    private function adminEmployeeLeavePayload(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (array $item): array => $this->adminEmployeeLeaveItemPayload($this->leaveAttachmentUrls($item)),
                $payload['data'],
            );

            return $this->leaveAttachmentUrls($payload);
        }

        if (array_is_list($payload)) {
            return array_map(
                fn (array $item): array => $this->adminEmployeeLeaveItemPayload($this->leaveAttachmentUrls($item)),
                $payload,
            );
        }

        return $this->adminEmployeeLeaveItemPayload($this->leaveAttachmentUrls($payload));
    }

    /** @param array<string, mixed> $payload */
    private function adminEmployeeLeaveItemPayload(array $payload): array
    {
        $employee = $payload['employee'] ?? null;
        $isCoach = is_array($employee) && ($employee['coach_profile'] ?? null) !== null;

        if (is_array($employee)) {
            $payload['employee'] = array_intersect_key($employee, array_flip([
                'id',
                'employee_number',
                'full_name',
            ]));
        }

        $payload['employee_role'] = $isCoach ? 'coach' : 'official';
        $payload['employee_role_label'] = $isCoach ? 'Pelatih' : 'Official';
        $leaveType = is_string($payload['leave_type'] ?? null)
            ? $payload['leave_type']
            : EmployeeLeaveRequest::TYPE_PERMISSION;
        $payload['leave_type'] = $leaveType;
        $payload['leave_type_code'] = $leaveType;
        $payload['leave_type_label'] = EmployeeLeaveRequest::typeLabel($leaveType);
        $payload['attachment_url'] = $payload['attachment_path'] ?? null;
        unset($payload['attachment_path']);

        return $payload;
    }

    public function updateAdminSession(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.update');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);

        $data = $request->validate([
            'session_date' => ['sometimes', 'date'],
            'start_time' => ['sometimes', 'date_format:H:i,H:i:s'],
            'end_time' => ['sometimes', 'date_format:H:i,H:i:s'],
            'location' => ['sometimes', 'nullable', 'string', 'max:150'],
            'training_focus' => ['sometimes', 'nullable', 'string', 'max:150'],
            'training_focus_description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);
        $record = app(TrainingSessionService::class)->update($user, $record, $data);

        return $this->success($record->toArray(), 'Sesi latihan berhasil diperbarui');
    }

    public function rescheduleAdminSession(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.reschedule');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);
        $data = $request->validate([
            'session_date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s'],
        ]);
        $record = app(TrainingSessionService::class)->reschedule($user, $record, $data);

        return $this->success($record->toArray(), 'Sesi berhasil dijadwalkan ulang');
    }

    public function openAdminAttendance(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.attendance.open');
        $record = app(TrainingSessionService::class)->openAttendance(
            $user,
            app(TrainingSessionService::class)->findForWeb($user, $session),
        );

        return $this->success($record->toArray(), 'Absensi sesi berhasil dibuka');
    }

    public function adminAttendanceQr(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.attendance.view');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);

        if ($record->attendance_opened_at === null) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }

        if ($record->attendance_closed_at !== null) {
            throw new ApiException('ATTENDANCE_ALREADY_CLOSED', 'Absensi session sudah ditutup', 422);
        }

        $code = app(AttendanceQrService::class)->issue($record);

        return $this->success([
            'qr_code' => $code,
            'qr_image' => app(AttendanceQrService::class)->imageDataUri($code),
        ]);
    }

    public function downloadAdminAttendanceQr(Request $request, string $session): Response
    {
        $user = $this->employeePermission($request, 'session.attendance.view');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);

        if ($record->attendance_opened_at === null) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }

        if ($record->attendance_closed_at !== null) {
            throw new ApiException('ATTENDANCE_ALREADY_CLOSED', 'Absensi session sudah ditutup', 422);
        }

        $code = app(AttendanceQrService::class)->issue($record);

        return response(app(AttendanceQrService::class)->imageSvg($code), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="qr-absensi-' . $record->id . '.svg"',
        ]);
    }

    public function adminStudentAttendance(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.attendance.view');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);
        $students = $this->sessionStudents($record);
        $entries = StudentAttendanceEntry::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('training_session_id', $record->id)
            ->get()
            ->keyBy('student_id');

        return $this->success($students->map(fn (Student $student): array => [
            'student' => $student->toArray(),
            'attendance' => $entries->get($student->id)?->toArray(),
        ])->values());
    }

    public function updateAdminStudentAttendance(Request $request, string $session, string $student): JsonResponse
    {
        $user = $this->employeePermission($request, 'student_attendance.update');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);
        $studentRecord = $this->sessionStudents($record)->firstWhere('id', $student);

        if (! $studentRecord instanceof Student) {
            throw new ApiException('ATTENDANCE_NOT_ON_ROSTER', 'Siswa tidak terdaftar pada session ini', 422);
        }

        $data = $request->validate([
            'status' => ['required', 'in:hadir,terlambat,izin,sakit,alpa'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);
        $entry = app(TrainingSessionService::class)->recordStudentAttendance($user, $record, $studentRecord, $data);

        return $this->success($entry->toArray(), 'Absensi siswa berhasil diperbarui');
    }

    public function closeAdminAttendance(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.attendance.close');
        $record = app(TrainingSessionService::class)->closeAttendance(
            $user,
            app(TrainingSessionService::class)->findForWeb($user, $session),
        );

        return $this->success($record->toArray(), 'Absensi sesi berhasil ditutup');
    }

    public function completeAdminSession(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.complete');
        $record = app(TrainingSessionService::class)->complete(
            $user,
            app(TrainingSessionService::class)->findForWeb($user, $session),
        );

        return $this->success($record->toArray(), 'Sesi berhasil diselesaikan');
    }

    public function cancelAdminSession(Request $request, string $session): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.cancel');
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $record = app(TrainingSessionService::class)->cancel($user, $record, $data['reason']);

        return $this->success($record->toArray(), 'Sesi berhasil dibatalkan');
    }

    public function adminInjuries(Request $request): JsonResponse
    {
        $user = $this->employeePermission($request, 'injury.view');
        $query = Injury::query()->where('tenant_id', $user->tenant_id)->with(['student', 'reviewedBy']);

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($this->paginateOrGet($query, $request))));
    }

    public function adminInjury(Request $request, string $injury): JsonResponse
    {
        $user = $this->employeePermission($request, 'injury.view');
        $record = Injury::query()->where('tenant_id', $user->tenant_id)->whereKey($injury)->with(['student', 'reviewedBy'])->first();
        if ($record === null) {
            throw $this->notFound('Data cedera tidak ditemukan');
        }

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($record->toArray())));
    }

    public function approveAdminInjury(Request $request, string $injury): JsonResponse
    {
        return $this->reviewAdminInjury($request, $injury, Injury::STATUS_APPROVED);
    }

    public function rejectAdminInjury(Request $request, string $injury): JsonResponse
    {
        return $this->reviewAdminInjury($request, $injury, Injury::STATUS_REJECTED);
    }

    private function reviewAdminInjury(Request $request, string $injury, string $status): JsonResponse
    {
        $user = $this->employeePermission($request, 'injury.update');
        $record = Injury::query()->where('tenant_id', $user->tenant_id)->whereKey($injury)->first();
        if ($record === null) {
            throw $this->notFound('Data cedera tidak ditemukan');
        }
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        $record = app(InjuryService::class)->review($user, $record, $status, $data['note'] ?? null);

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($record->toArray())), 'Status cedera berhasil diperbarui');
    }
}
