<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Actions\Leave\ReviewStudentLeaveByAdmin;
use App\Exceptions\ApiException;
use App\Http\Resources\EmployeeResource;
use App\Http\Resources\StudentTeamMemberResource;
use App\Models\AgeClass;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\EmployeeLeaveRequest;
use App\Models\Squad;
use App\Models\StudentLeaveRequest;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\AttendanceSummaryService;
use App\Services\LeaveSubmissionService;
use App\Services\NotificationService;
use App\Services\TrainingSessionService;
use App\Support\DocumentStorage;
use App\Support\EmailNormalizer;
use App\Support\EmployeePhotoStorage;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

trait EmployeePwaEndpoints
{
    public function employeeMe(Request $request): JsonResponse
    {
        [, $employee] = $this->employeeActor($request);

        return $this->success(new EmployeeResource($employee->loadMissing('user')));
    }

    public function updateActorPassword(Request $request): JsonResponse
    {
        $user = $this->pwaUser($request);

        return $this->changePassword($request, $user);
    }

    public function updateCoachPassword(Request $request): JsonResponse
    {
        [$user] = $this->coachActor($request);

        return $this->changePassword($request, $user);
    }

    public function updateEmployeePassword(Request $request): JsonResponse
    {
        [$user] = $this->employeeOnlyActor($request);

        return $this->changePassword($request, $user);
    }

    private function changePassword(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'current_password:sanctum'], 'password' => ['required', 'confirmed', 'min:8']]);
        $user->update(['password' => Hash::make($data['password'])]);

        return $this->success(null, 'Password berhasil diperbarui');
    }

    public function updateEmployeeMe(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeOnlyActor($request);
        if ($request->has('gender')) {
            $request->merge(['gender' => StudentValueLabel::normalizeGender($request->input('gender'))]);
        }
        if ($request->has('email')) {
            $request->merge(['email' => EmailNormalizer::normalize($request->input('email'))]);
        }
        $data = $request->validate([
            'full_name' => ['sometimes', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string'],
            'email' => ['sometimes', 'nullable', 'email', 'max:150', Rule::unique('users', 'email')->where('tenant_id', $user->tenant_id)->ignore($user->getKey())],
            'birth_date' => ['sometimes', 'nullable', 'date', 'before_or_equal:today'],
            'birth_place' => ['sometimes', 'nullable', 'string', 'max:150'],
            'gender' => ['sometimes', 'nullable', Rule::in(array_keys(StudentValueLabel::genderOptions()))],
            'religion' => ['sometimes', 'nullable', 'in:islam,kristen,katolik,hindu,buddha,konghucu,lainnya'],
        ]);
        $hasEmail = array_key_exists('email', $data);
        $email = $data['email'] ?? null;
        unset($data['email']);
        $employee->update($data);

        if ($hasEmail) {
            $user->update(['email' => $email]);
        }

        return $this->success(new EmployeeResource($employee->refresh()->load('user')));
    }

    public function updateEmployeePhoto(Request $request): JsonResponse
    {
        [, $employee] = $this->employeeOnlyActor($request);
        $request->validate([
            'photo' => ['sometimes', 'nullable', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/gif,image/webp'],
        ]);
        $previousPath = $employee->photo_path;
        $photo = $request->file('photo');
        $newPath = $photo instanceof UploadedFile
            ? EmployeePhotoStorage::store($photo)
            : ($request->exists('photo') ? null : $previousPath);
        $employee->update(['photo_path' => $newPath]);

        if ($previousPath !== $newPath) {
            EmployeePhotoStorage::delete($previousPath);
        }

        return $this->success(new EmployeeResource($employee->refresh()), 'Foto profil employee berhasil diperbarui');
    }

    public function employeeAttendanceToday(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeOnlyActor($request);
        $record = EmployeeAttendanceEntry::query()->where('tenant_id', $user->tenant_id)->where('employee_id', $employee->id)->whereDate('attendance_date', $this->localNow($user)->toDateString())->first();

        return $this->success($record === null ? null : $this->localizeAttendanceTimestamps($record->toArray(), $user));
    }

    public function employeeAttendance(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeOnlyActor($request);
        $query = EmployeeAttendanceEntry::query()->where('tenant_id', $user->tenant_id)->where('employee_id', $employee->id);

        return $this->success($this->localizeAttendanceTimestamps($this->paginateOrGet($query, $request), $user));
    }

    public function employeeAttendanceSummary(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeOnlyActor($request);
        $filters = $request->validate([
            'from' => ['sometimes', 'date'],
            'until' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        return $this->success(app(AttendanceSummaryService::class)->employee($user, $employee, $filters['from'] ?? null, $filters['until'] ?? null));
    }

    public function employeeCheckIn(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeOnlyActor($request);
        $this->ensureEmployeeAttendanceDay($user);
        $date = $this->localNow($user)->toDateString();
        $entry = EmployeeAttendanceEntry::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $date)
            ->first();

        if ($entry?->check_in_at !== null) {
            throw new ApiException('ALREADY_CHECKED_IN', 'Employee sudah check-in hari ini', 409);
        }

        $data = $this->attendanceInput($request);
        $distance = $this->validateLocation($user, $data);
        $entry ??= new EmployeeAttendanceEntry([
            'tenant_id' => $user->tenant_id,
            'employee_id' => $employee->id,
            'attendance_date' => $date,
        ]);
        $entry->fill([
            'status' => $this->attendanceStatus($user),
            'check_in_at' => now(),
            'check_in_latitude' => $data['latitude'],
            'check_in_longitude' => $data['longitude'],
            'check_in_distance_meters' => $distance,
            'check_in_radius_snapshot' => $this->radius($user),
            'check_in_selfie_path' => $this->selfiePath($request),
        ])->save();
        $notifications = app(NotificationService::class);
        $notifications->createForUsers(
            $notifications->employeeAttendanceReviewers((string) $user->tenant_id),
            'employee_check_in',
            ['id' => 'Official check-in · ' . $employee->full_name, 'en' => 'Official check-in · ' . $employee->full_name],
            ['id' => 'Official/Pelatih ' . $employee->full_name . ' berhasil check-in pada ' . $date . '.', 'en' => 'Official/Coach ' . $employee->full_name . ' checked in on ' . $date . '.'],
            [
                'employee_attendance_id' => (string) $entry->id,
                'employee_id' => (string) $employee->id,
                'actor_name' => $employee->full_name,
                'actor_label' => 'Official/Pelatih',
                'attendance_date' => $date,
                'status' => $entry->status,
            ],
            $entry,
        );

        return $this->success($this->localizeAttendanceTimestamps($entry->toArray(), $user));
    }

    public function employeeCheckOut(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeOnlyActor($request);
        $this->ensureEmployeeAttendanceDay($user);
        $date = $this->localNow($user)->toDateString();
        $entry = EmployeeAttendanceEntry::query()->where('tenant_id', $user->tenant_id)->where('employee_id', $employee->id)->whereDate('attendance_date', $date)->first();
        if ($entry === null) {
            throw new ApiException('ATTENDANCE_NOT_STARTED', 'Employee belum check-in', 422);
        }
        if ($entry->check_out_at !== null) {
            throw new ApiException('ALREADY_CHECKED_OUT', 'Employee sudah check-out hari ini', 409);
        }
        $data = $this->attendanceInput($request);
        $distance = $this->validateLocation($user, $data);
        $entry->update(['check_out_at' => now(), 'check_out_latitude' => $data['latitude'], 'check_out_longitude' => $data['longitude'], 'check_out_distance_meters' => $distance, 'check_out_radius_snapshot' => $this->radius($user), 'check_out_selfie_path' => $this->selfiePath($request)]);
        $notifications = app(NotificationService::class);
        $notifications->createForUsers(
            $notifications->employeeAttendanceReviewers((string) $user->tenant_id),
            'employee_check_out',
            ['id' => 'Official check-out · ' . $employee->full_name, 'en' => 'Official check-out · ' . $employee->full_name],
            ['id' => 'Official/Pelatih ' . $employee->full_name . ' berhasil check-out pada ' . $date . '.', 'en' => 'Official/Coach ' . $employee->full_name . ' checked out on ' . $date . '.'],
            [
                'employee_attendance_id' => (string) $entry->id,
                'employee_id' => (string) $employee->id,
                'actor_name' => $employee->full_name,
                'actor_label' => 'Official/Pelatih',
                'attendance_date' => $date,
                'status' => $entry->status,
            ],
            $entry,
        );

        return $this->success($this->localizeAttendanceTimestamps($entry->refresh()->toArray(), $user));
    }

    public function employeeSessions(Request $request): JsonResponse
    {
        [$user] = $this->employeeSessionActor($request);
        $filters = $request->validate([
            'status' => ['sometimes', 'in:' . implode(',', [TrainingSession::STATUS_SCHEDULED, TrainingSession::STATUS_COMPLETED, TrainingSession::STATUS_CANCELLED])],
            'age_class_id' => ['sometimes', 'uuid'],
            'squad_id' => ['sometimes', 'uuid'],
        ]);
        $query = app(TrainingSessionService::class)->queryForWeb($user)
            ->with(['squad.ageClass', 'tournamentTeam.squad.ageClass', 'coachProfile.employee']);

        $this->applyEmployeeSessionFilters($query, $filters);

        return $this->success($this->paginateOrGet($query, $request));
    }

    public function employeeSquadStudents(Request $request, string $squad): JsonResponse
    {
        $user = $this->employeePermission($request, 'session.view');
        $record = Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($squad)
            ->first();

        if ($record === null) {
            throw $this->notFound('Squad tidak ditemukan');
        }

        $students = $record->memberships()
            ->active()
            ->with('student')
            ->get()
            ->pluck('student')
            ->filter()
            ->sortBy('name')
            ->values();

        return $this->success(StudentTeamMemberResource::collection($students)->resolve());
    }

    public function employeeSessionFilters(Request $request): JsonResponse
    {
        [$user] = $this->employeeSessionActor($request);
        $data = $request->validate([
            'age_class_id' => ['sometimes', 'uuid'],
            'squad_id' => ['sometimes', 'uuid'],
        ]);
        $ageClasses = AgeClass::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->orderBy('age')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'age']);
        $squads = Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->when(filled($data['age_class_id'] ?? null), fn (Builder $query): Builder => $query->where('age_class_id', $data['age_class_id']))
            ->when(filled($data['squad_id'] ?? null), fn (Builder $query): Builder => $query->whereKey($data['squad_id']))
            ->orderBy('name')
            ->get(['id', 'age_class_id', 'code', 'name']);

        return $this->success([
            'age_classes' => $ageClasses,
            'squads' => $squads,
        ]);
    }

    public function employeeSession(Request $request, string $session): JsonResponse
    {
        [$user] = $this->employeeSessionActor($request);
        $record = app(TrainingSessionService::class)->findForWeb($user, $session);
        $record->load(['squad.ageClass', 'tournamentTeam.squad.ageClass', 'coachProfile.employee']);

        return $this->success($record->toArray());
    }

    public function employeeLeaves(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeLeaveActor($request);
        $query = EmployeeLeaveRequest::query()->where('tenant_id', $user->tenant_id)->where('employee_id', $employee->id);

        return $this->success($this->employeeLeavePayload($this->leaveAttachmentUrls($this->paginateOrGet($query, $request))));
    }

    public function employeeLeaveTypes(Request $request): JsonResponse
    {
        $this->employeeLeaveActor($request);

        return $this->success(collect(EmployeeLeaveRequest::typeOptions())
            ->map(fn (string $label, string $code): array => [
                'code' => $code,
                'label' => $label,
            ])
            ->values());
    }

    public function storeEmployeeLeave(Request $request): JsonResponse
    {
        [$user, $employee] = $this->employeeLeaveActor($request);
        $data = $request->validate([
            'leave_type' => ['sometimes', 'string', 'in:' . implode(',', EmployeeLeaveRequest::types())],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string'],
            'attachment' => ['nullable', 'file', 'max:' . DocumentStorage::MAX_SIZE_KB, 'mimetypes:' . implode(',', DocumentStorage::acceptedMimeTypes())],
        ]);
        $leave = app(LeaveSubmissionService::class)->submitEmployee($user, $employee, [
            ...$data,
            'employee_id' => $employee->id,
        ]);

        return $this->success($this->employeeLeavePayload($this->leaveAttachmentUrls($leave->toArray())), 'Izin Employee berhasil diajukan', 201);
    }

    public function employeeLeave(Request $request, string $leave): JsonResponse
    {
        [$user, $employee] = $this->employeeLeaveActor($request);
        $record = EmployeeLeaveRequest::query()->where('tenant_id', $user->tenant_id)->where('employee_id', $employee->id)->whereKey($leave)->first();
        if ($record === null) {
            throw $this->notFound('Izin Employee tidak ditemukan');
        }

        return $this->success($this->employeeLeavePayload($this->leaveAttachmentUrls($record->toArray())));
    }

    public function employeeStudentLeaves(Request $request): JsonResponse
    {
        [$user] = $this->employeeStudentLeaveActor($request, 'student_leave.view');
        $query = StudentLeaveRequest::query()
            ->where('tenant_id', $user->tenant_id)
            ->with('student');

        return $this->success($this->leaveAttachmentUrls($this->studentLeavePayload($this->paginateOrGet($query, $request))));
    }

    public function employeeStudentLeave(Request $request, string $leave): JsonResponse
    {
        [$user] = $this->employeeStudentLeaveActor($request, 'student_leave.view');
        $record = StudentLeaveRequest::query()
            ->where('tenant_id', $user->tenant_id)
            ->with('student')
            ->whereKey($leave)
            ->first();

        if ($record === null) {
            throw $this->notFound('Izin siswa tidak ditemukan');
        }

        return $this->success($this->leaveAttachmentUrls($this->studentLeavePayload($record->toArray())));
    }

    public function approveEmployeeStudentLeave(Request $request, string $leave): JsonResponse
    {
        [$user] = $this->employeeStudentLeaveActor($request, 'student_leave.admin_approve');
        $record = $this->findEmployeeStudentLeave($user, $leave);
        $reviewed = app(ReviewStudentLeaveByAdmin::class)($record, $user, true);

        return $this->success($this->leaveAttachmentUrls($reviewed->toArray()), 'Izin siswa disetujui');
    }

    public function rejectEmployeeStudentLeave(Request $request, string $leave): JsonResponse
    {
        [$user] = $this->employeeStudentLeaveActor($request, 'student_leave.admin_reject');
        $record = $this->findEmployeeStudentLeave($user, $leave);
        $reviewed = app(ReviewStudentLeaveByAdmin::class)($record, $user, false);

        return $this->success($this->leaveAttachmentUrls($reviewed->toArray()), 'Izin siswa ditolak');
    }

    /** @return array{0: User, 1: Employee} */
    private function employeeSessionActor(Request $request): array
    {
        [$user, $employee] = $this->employeeOnlyActor($request);

        if (! $user->hasRole('admin') && ! $user->hasPermission('session.view')) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin melihat sesi latihan', 403);
        }

        return [$user, $employee];
    }

    /** @param array<string, mixed> $filters */
    private function applyEmployeeSessionFilters(Builder $query, array $filters): void
    {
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
    }

    /**
     * @return array{0: User, 1: ?Employee}
     */
    private function employeeStudentLeaveActor(Request $request, string $permission): array
    {
        $user = $this->user($request);
        $this->tenant($user);

        if ($user->hasRole('admin')) {
            return [$user, null];
        }

        [$user, $employee] = $this->employeeOnlyActor($request);

        if (! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengelola izin siswa', 403);
        }

        return [$user, $employee];
    }

    private function findEmployeeStudentLeave(User $user, string $leave): StudentLeaveRequest
    {
        $record = StudentLeaveRequest::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($leave)
            ->first();

        if ($record === null) {
            throw $this->notFound('Izin siswa tidak ditemukan');
        }

        return $record;
    }

    protected function employeeLeavePayload(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (array $item): array => $this->employeeLeaveItemPayload($item),
                $payload['data'],
            );

            return $payload;
        }

        if (array_is_list($payload)) {
            return array_map(
                fn (array $item): array => $this->employeeLeaveItemPayload($item),
                $payload,
            );
        }

        return $this->employeeLeaveItemPayload($payload);
    }

    /** @param array<string, mixed> $payload */
    private function employeeLeaveItemPayload(array $payload): array
    {
        $type = is_string($payload['leave_type'] ?? null)
            ? $payload['leave_type']
            : EmployeeLeaveRequest::TYPE_PERMISSION;

        $payload['leave_type'] = $type;
        $payload['leave_type_code'] = $type;
        $payload['leave_type_label'] = EmployeeLeaveRequest::typeLabel($type);

        return $payload;
    }
}
