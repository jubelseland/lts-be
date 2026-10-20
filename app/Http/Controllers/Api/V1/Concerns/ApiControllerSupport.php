<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Exceptions\ApiException;
use App\Models\AttendanceSetting;
use App\Models\Employee;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentLeaveRequest;
use App\Models\TenantLocation;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\ActorContextResolver;
use App\Services\AttendanceLocationService;
use App\Services\AttendanceQrService;
use App\Services\AttendanceStatusService;
use App\Services\MarketplaceOrderService;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use App\Support\StudentAge;
use App\Support\StudentValueLabel;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

trait ApiControllerSupport
{
    protected function actorContextResolver(): ActorContextResolver
    {
        return app(ActorContextResolver::class);
    }

    protected function attendanceLocationService(): AttendanceLocationService
    {
        return app(AttendanceLocationService::class);
    }

    protected function attendanceQrService(): AttendanceQrService
    {
        return app(AttendanceQrService::class);
    }

    protected function attendanceStatusService(): AttendanceStatusService
    {
        return app(AttendanceStatusService::class);
    }

    protected function studentActor(Request $request): array
    {
        $user = $this->pwaUser($request);
        $this->assertActiveActor($request, $user, 'student');
        if (! $user->hasRole('siswa')) {
            throw new ApiException('FORBIDDEN_ROLE', 'Endpoint ini hanya untuk akun siswa', 403);
        }
        $student = Student::query()->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->first();
        if ($student === null) {
            throw $this->notFound('Data siswa tidak ditemukan');
        }

        return [$user, $student];
    }

    protected function coachActor(Request $request): array
    {
        $user = $this->pwaUser($request);
        $this->assertActiveActor($request, $user, 'coach');
        $employee = Employee::query()->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->first();
        $coach = $employee === null ? null : $employee->coachProfile()->where('tenant_id', $user->tenant_id)->first();
        if (! $user->hasRole('pelatih') || $coach === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Endpoint ini hanya untuk akun Coach', 403);
        }

        return [$user, $coach];
    }

    protected function employeeActor(Request $request): array
    {
        $user = $this->pwaUser($request);
        $activeActor = $this->requestedActiveActor($request);
        $contexts = $this->actorContexts($user);

        if ($activeActor === null && count($contexts) > 1) {
            throw new ApiException('ACTIVE_ACTOR_REQUIRED', 'Pilih active actor terlebih dahulu', 422);
        }

        if ($activeActor !== null && ! in_array($activeActor, ['coach', 'employee'], true)) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Endpoint Employee tidak sesuai active actor', 422);
        }

        if ($activeActor === 'employee' && ! in_array('employee', $contexts, true)) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Actor employee tidak dimiliki user', 422);
        }

        if ($activeActor === 'coach' && ! in_array('coach', $contexts, true)) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Actor coach tidak dimiliki user', 422);
        }

        $employee = Employee::query()->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->first();
        if ($employee === null || (! $user->hasRole('admin') && ! $user->hasRole('pelatih') && ! $user->roles()->where('roles.is_system', false)->exists())) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun bukan Employee PWA', 403);
        }

        return [$user, $employee];
    }

    /**
     * Resolve an Employee PWA actor without allowing a Coach-only context.
     *
     * A user that has both contexts must send X-Active-Actor: employee.
     *
     * @return array{0: User, 1: Employee}
     */
    protected function employeeOnlyActor(Request $request): array
    {
        [$user, $employee] = $this->employeeActor($request);

        if (! in_array('employee', $this->actorContexts($user), true)
            || $this->requestedActiveActor($request) === 'coach') {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Endpoint ini hanya untuk active actor employee', 422);
        }

        return [$user, $employee];
    }

    /**
     * Resolve the shared Employee identity used by Employee and Coach leave flows.
     *
     * @return array{0: User, 1: Employee}
     */
    protected function employeeLeaveActor(Request $request): array
    {
        [$user, $employee] = $this->employeeActor($request);

        if (! in_array($this->requestedActiveActor($request), ['coach', 'employee', null], true)) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Endpoint izin tidak sesuai active actor', 422);
        }

        return [$user, $employee];
    }

    protected function employeePermission(Request $request, string $permission): User
    {
        $user = $this->user($request);
        $this->tenant($user);

        [$user] = $this->employeeOnlyActor($request);

        if ($user->hasRole('admin')) {
            return $user;
        }

        if (! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin untuk aksi ini', 403);
        }

        return $user;
    }

    protected function buyer(Request $request): User
    {
        $user = $this->pwaUser($request);
        $activeActor = $this->requestedActiveActor($request);
        if ($activeActor !== null && ! in_array($activeActor, ['student', 'coach'], true)) {
            throw new ApiException('INVALID_ACTOR_CONTEXT', 'Actor context tidak valid untuk Marketplace', 422);
        }
        if ($activeActor === null && count($this->actorContexts($user)) > 1) {
            throw new ApiException('ACTIVE_ACTOR_REQUIRED', 'Pilih active actor terlebih dahulu', 422);
        }
        $hasStudent = $user->hasRole('siswa') && Student::query()->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->exists();
        $hasCoach = $user->hasRole('pelatih') && Employee::query()->where('tenant_id', $user->tenant_id)->where('user_id', $user->id)->whereHas('coachProfile')->exists();
        if (($activeActor === 'student' && ! $hasStudent) || ($activeActor === 'coach' && ! $hasCoach) || (! in_array(true, [$hasStudent, $hasCoach], true))) {
            throw new ApiException('FORBIDDEN_ROLE', 'Buyer Marketplace tidak valid', 403);
        }

        return $user;
    }

    protected function pwaUser(Request $request): User
    {
        $user = $this->user($request);
        $this->tenant($user);

        if ($user->hasRole('admin') && ! in_array('employee', $this->actorContexts($user), true)) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun admin harus memiliki profile Employee untuk mengakses PWA', 403);
        }

        $this->requestedActiveActor($request);

        return $user;
    }

    protected function requestedActiveActor(Request $request): ?string
    {
        return $this->actorContextResolver()->requestedActiveActor($request);
    }

    protected function assertActiveActor(Request $request, User $user, string $actor): void
    {
        $this->actorContextResolver()->assertActiveActor($request, $user, $actor);
    }

    protected function admin(Request $request, string $permission): User
    {
        $user = $this->user($request);
        $this->tenant($user);
        if (! $user->hasRole('admin') && ! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin untuk aksi ini', 403);
        }

        return $user;
    }

    protected function user(Request $request): User
    {
        return $this->actorContextResolver()->user($request);
    }

    protected function tenant(User $user): string
    {
        return $this->actorContextResolver()->tenantId($user);
    }

    protected function sameTenant(string $modelClass, User $user, string $id): Model
    {
        $record = $modelClass::query()->where('tenant_id', $user->tenant_id)->whereKey($id)->first();
        if ($record === null) {
            throw $this->notFound('Resource terkait tidak ditemukan');
        }

        return $record;
    }

    protected function actorContexts(User $user): array
    {
        return $this->actorContextResolver()->contexts($user);
    }

    protected function studentSessionQuery(Student $student): Builder
    {
        return TrainingSession::query()->where('tenant_id', $student->tenant_id)->where(function (Builder $q) use ($student): void {
            $q->whereHas('squad.memberships', fn (Builder $membership): Builder => $membership
                ->where('student_id', $student->id)
                ->whereColumn('student_squad_memberships.starts_at', '<=', 'training_sessions.session_date')
                ->where(function (Builder $membershipDates): void {
                    $membershipDates
                        ->whereNull('student_squad_memberships.ends_at')
                        ->orWhereColumn('student_squad_memberships.ends_at', '>=', 'training_sessions.session_date');
                }))
                ->orWhereHas('tournamentTeam.rosters', fn (Builder $roster): Builder => $roster->where('student_id', $student->id));
        });
    }

    protected function coachSessionQuery(User $user, Model $coach): Builder
    {
        return TrainingSession::query()->where('tenant_id', $user->tenant_id)->where(function (Builder $q) use ($coach): void {
            $q->where('coach_profile_id', $coach->id)->orWhereHas('squad.coachAssignments', fn (Builder $assignment): Builder => $assignment->where('coach_profile_id', $coach->id)->active())->orWhereHas('tournamentTeam.squad.coachAssignments', fn (Builder $assignment): Builder => $assignment->where('coach_profile_id', $coach->id)->active());
        });
    }

    protected function resolveCoachSession(Model $coachUser, Model $coach, string $id): TrainingSession
    {
        $session = $this->coachSessionQuery($coachUser, $coach)->whereKey($id)->first();
        if ($session === null) {
            throw $this->notFound('Session tidak ditemukan');
        }

        return $session;
    }

    protected function coachSquadRecord(Request $request, string $id): Squad
    {
        [$user, $coach] = $this->coachActor($request);

        if (! Str::isUuid($id)) {
            throw $this->notFound('Squad tidak ditemukan');
        }

        $squad = Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($id)->whereHas('coachAssignments', fn (Builder $q): Builder => $q->where('coach_profile_id', $coach->id)->where('is_active', true))->first();
        if ($squad === null) {
            throw $this->notFound('Squad tidak ditemukan');
        }

        return $squad;
    }

    protected function coachLeaveRecord(Request $request, string $id, bool $lock = false): StudentLeaveRequest
    {
        [$user, $coach] = $this->coachActor($request);
        $query = StudentLeaveRequest::query()->where('tenant_id', $user->tenant_id)->whereKey($id)->whereHas('student.squadMemberships', fn (Builder $q): Builder => $q->where('status', 'active')->whereHas('squad.coachAssignments', fn (Builder $a): Builder => $a->where('coach_profile_id', $coach->id)->where('is_active', true)));
        if ($lock) {
            $query->lockForUpdate();
        }
        $record = $query->first();
        if ($record === null) {
            throw $this->notFound('Izin siswa tidak ditemukan');
        }

        return $record;
    }

    protected function ensureSessionActive(TrainingSession $session): void
    {
        if ($session->status !== TrainingSession::STATUS_SCHEDULED) {
            throw new ApiException('SESSION_NOT_ACTIVE', 'Session tidak sedang aktif', 422);
        }
    }

    protected function sessionStudents(TrainingSession $session)
    {
        $students = collect();
        if ($session->squad_id !== null) {
            $students = Student::query()->where('tenant_id', $session->tenant_id)->whereHas('squadMemberships', fn (Builder $q): Builder => $q->where('squad_id', $session->squad_id)->where('status', 'active'))->get();
        }
        if ($session->tournament_team_id !== null) {
            $students = $students->merge(Student::query()->where('tenant_id', $session->tenant_id)->whereHas('tournamentRosters', fn (Builder $q): Builder => $q->where('tournament_team_id', $session->tournament_team_id))->get());
        }

        return $students->unique('id')->values();
    }

    protected function studentEligibleForSession(Student $student, TrainingSession $session): bool
    {
        return $this->sessionStudents($session)->contains('id', $student->id);
    }

    protected function attendanceInput(Request $request): array
    {
        return $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'selfie' => ['nullable', 'file', 'image', 'max:' . ImageStorage::MAX_SIZE_KB, 'mimetypes:' . implode(',', ImageStorage::acceptedMimeTypes())],
        ]);
    }

    protected function validateLocation(User $user, array $data): float
    {
        $setting = AttendanceSetting::query()->where('tenant_id', $user->tenant_id)->first();
        if ($setting === null) {
            throw new ApiException('ATTENDANCE_LOCATION_NOT_CONFIGURED', 'Lokasi absensi belum dikonfigurasi', 422);
        }

        $locations = $user->tenant?->locations()
            ->whereNotNull('maps_latitude')
            ->whereNotNull('maps_longitude')
            ->get(['maps_latitude', 'maps_longitude'])
            ->map(fn (TenantLocation $location): array => [
                'maps_latitude' => $location->maps_latitude,
                'maps_longitude' => $location->maps_longitude,
            ]) ?? collect();

        if ($locations === null || $locations->isEmpty()) {
            $locations = collect([[
                'maps_latitude' => $setting->latitude,
                'maps_longitude' => $setting->longitude,
            ]]);
        }

        $locations = $locations->filter(fn (array $location): bool => $location['maps_latitude'] !== null && $location['maps_longitude'] !== null);

        if ($locations->isEmpty()) {
            throw new ApiException('ATTENDANCE_LOCATION_NOT_CONFIGURED', 'Lokasi absensi belum dikonfigurasi', 422);
        }

        $distance = $locations->min(fn (array $location): float => $this->distance(
            (float) $location['maps_latitude'],
            (float) $location['maps_longitude'],
            (float) $data['latitude'],
            (float) $data['longitude'],
        ));

        if ($distance === null || $distance > $setting->radius_meters) {
            throw new ApiException('ATTENDANCE_OUTSIDE_RADIUS', 'Lokasi berada di luar radius absensi', 422);
        }

        return $distance;
    }

    protected function radius(User $user): int
    {
        return (int) AttendanceSetting::query()->where('tenant_id', $user->tenant_id)->value('radius_meters');
    }

    protected function attendanceStatus(User $user): string
    {
        $setting = AttendanceSetting::query()->where('tenant_id', $user->tenant_id)->first();

        if ($setting === null) {
            return 'present';
        }

        return $this->attendanceStatusService()->resolve($setting, $this->localNow($user));
    }

    protected function studentAttendanceStatus(User $user): string
    {
        return $this->attendanceStatus($user) === 'late' ? 'terlambat' : 'hadir';
    }

    protected function selfiePath(Request $request): ?string
    {
        $setting = AttendanceSetting::query()->where('tenant_id', $request->user()->tenant_id)->first();
        if ($setting?->require_selfie && ! $request->hasFile('selfie')) {
            throw new ApiException('SELFIE_REQUIRED', 'Selfie wajib diunggah', 422);
        }

        return $request->hasFile('selfie')
            ? ImageStorage::storeWithVisibility($request->file('selfie'), 'attendance/selfies', 'private')
            : null;
    }

    protected function ensureEmployeeAttendanceDay(User $user): void
    {
        if ($this->localNow($user)->isSunday()) {
            throw new ApiException('ATTENDANCE_WEEKDAY_ONLY', 'Absensi Official hanya dapat dilakukan Senin sampai Sabtu', 422);
        }
    }

    protected function localNow(User $user): CarbonImmutable
    {
        return CarbonImmutable::now(TenantTimezone::forUser($user));
    }

    /**
     * Convert attendance timestamps from the UTC API representation to the tenant timezone.
     *
     * @param  array<string, mixed>|list<array<string, mixed>>  $payload
     * @param  list<string>  $keys
     * @return array<string, mixed>|list<array<string, mixed>>
     */
    protected function localizeAttendanceTimestamps(array $payload, User $user, array $keys = ['checked_at', 'check_in_at', 'check_out_at']): array
    {
        $timezone = TenantTimezone::forUser($user);

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (mixed $row): mixed => is_array($row) ? $this->localizeAttendanceTimestamps($row, $user, $keys) : $row,
                $payload['data'],
            );

            return $payload;
        }

        if (array_is_list($payload)) {
            return array_map(
                fn (mixed $row): mixed => is_array($row) ? $this->localizeAttendanceTimestamps($row, $user, $keys) : $row,
                $payload,
            );
        }

        foreach ($keys as $key) {
            if (! array_key_exists($key, $payload) || $payload[$key] === null) {
                continue;
            }

            try {
                $payload[$key] = CarbonImmutable::parse((string) $payload[$key], 'UTC')
                    ->setTimezone($timezone)
                    ->toIso8601String();
            } catch (Throwable) {
                // Keep malformed or non-date values unchanged for backwards compatibility.
            }
        }

        return $payload;
    }

    protected function distance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        return $this->attendanceLocationService()->distance($lat1, $lon1, $lat2, $lon2);
    }

    protected function encodeQr(TrainingSession $session): string
    {
        return $this->attendanceQrService()->issue($session);
    }

    protected function decodeQr(string $token): array
    {
        return $this->attendanceQrService()->verify($token);
    }

    protected function orderNumber(string $tenantId): string
    {
        return app(MarketplaceOrderService::class)->nextNumber($tenantId);
    }

    protected function leaveAttachmentUrls(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        $payload = array_map($this->leaveAttachmentUrls(...), $payload);

        if (array_key_exists('attachment_path', $payload)) {
            $path = $payload['attachment_path'];
            $payload['attachment_path'] = is_string($path) && filled($path)
                ? (Str::startsWith($path, ['http://', 'https://', 'data:']) ? $path : DocumentStorage::temporaryUrl($path))
                : null;
        }

        return $payload;
    }

    protected function studentLeavePayload(mixed $payload): mixed
    {
        return $this->addStudentAge(StudentValueLabel::payload($payload));
    }

    protected function addStudentAge(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        $payload = array_map($this->addStudentAge(...), $payload);

        if (is_array($payload['student'] ?? null)) {
            $birthDate = $payload['student']['birth_date'] ?? null;
            $payload['student']['age'] = filled($birthDate)
                ? StudentAge::fromBirthDate(CarbonImmutable::parse((string) $birthDate))
                : null;
        }

        return $payload;
    }

    protected function injuryImageUrls(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        $payload = array_map($this->injuryImageUrls(...), $payload);

        if (array_key_exists('image_path', $payload)) {
            $path = $payload['image_path'];
            $payload['image_url'] = is_string($path) && filled($path)
                ? ImageStorage::temporaryUrl($path)
                : null;
            unset($payload['image_path']);
        }

        return $payload;
    }

    protected function paginateOrGet(Builder $query, Request $request): mixed
    {
        return $request->filled('per_page') || $request->filled('page') ? $query->paginate(min((int) $request->input('per_page', 15), 100))->toArray() : $query->get()->toArray();
    }

    /**
     * Add the employee's display name to training-session payloads without exposing the coach profile.
     *
     * @param  array<string|int, mixed>  $payload
     * @return array<string|int, mixed>
     */
    protected function addSessionCoachName(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map($this->addSessionCoachName(...), $payload['data']);

            return $payload;
        }

        if (array_is_list($payload)) {
            return array_map($this->addSessionCoachName(...), $payload);
        }

        $coachName = data_get($payload, 'coach_profile.employee.full_name');

        if (filled($coachName)) {
            $payload['coach_name'] = $coachName;
        } else {
            unset($payload['coach_name']);
        }

        return $payload;
    }

    protected function notFound(string $message): ApiException
    {
        return new ApiException('RESOURCE_NOT_FOUND', $message, 404);
    }
}
