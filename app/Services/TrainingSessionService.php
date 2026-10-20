<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CoachProfile;
use App\Models\CoachSquadAssignment;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\TournamentTeam;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

final class TrainingSessionService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(User $user, array $data): TrainingSession
    {
        $this->ensureTenant($user);
        $this->ensurePermission($user, 'session.create');
        $data = $this->normalizeTranslatedAttributes($data);

        $owner = $this->validatedOwner($user, $data);
        $data = $this->applyActivePeriod($user, $owner, $data);
        $this->validatedReferences($user, $data);
        $this->assertExistingSessionForDate($user, $data);
        $this->assertActualConflict($user, $data);
        $coachProfileId = $data['coach_profile_id'] ?? $this->activeCoachForSquad($owner['squad_id'], (string) $data['session_date']);

        $session = TrainingSession::query()->create([
            'tenant_id' => $user->tenant_id,
            'schedule_template_id' => null,
            'training_period_id' => $data['training_period_id'] ?? null,
            'squad_id' => $owner['squad_id'],
            'tournament_team_id' => $owner['tournament_team_id'],
            'coach_profile_id' => $coachProfileId,
            'session_date' => $data['session_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'location' => $data['location'] ?? null,
            'training_focus' => $data['training_focus'] ?? null,
            'training_focus_description' => $data['training_focus_description'] ?? null,
            'status' => TrainingSession::STATUS_SCHEDULED,
            'notes' => $data['notes'] ?? null,
        ]);

        $this->notifications->notifyTrainingSessionChange($session, 'extra', $user);

        return $session;
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, TrainingSession $session, array $data): TrainingSession
    {
        $this->ensureSessionAccess($user, $session, 'session.update');
        $this->ensureMutable($session);
        $data = $this->normalizeTranslatedAttributes($data);

        $attributes = array_intersect_key($data, array_flip([
            'session_date', 'start_time', 'end_time', 'location', 'training_focus', 'training_focus_description', 'notes', 'training_period_id',
        ]));
        $this->validatedReferences($user, $attributes);
        $this->assertActualConflict($user, array_merge($session->toArray(), $attributes), $session->id);
        $session->update($attributes);

        if ($session->wasChanged(['session_date', 'start_time', 'end_time', 'location', 'training_focus', 'training_focus_description', 'notes'])) {
            $this->notifications->notifyTrainingSessionChange($session, 'updated', $user);
        }

        return $session->refresh();
    }

    /** @param array<string, mixed> $data */
    public function reschedule(User $user, TrainingSession $session, array $data): TrainingSession
    {
        $this->ensureSessionAccess($user, $session, 'session.reschedule');
        $this->ensureMutable($session);

        $attributes = [
            'session_date' => $data['session_date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
        ];
        $this->assertActualConflict($user, array_merge($session->toArray(), $attributes), $session->id);
        $session->update($attributes);
        $this->notifications->notifyTrainingSessionChange($session, 'updated', $user);

        return $session->refresh();
    }

    public function changeCoach(User $user, TrainingSession $session, ?string $coachProfileId): TrainingSession
    {
        $this->ensureSessionAccess($user, $session, 'session.change_coach');
        $this->ensureMutable($session);

        if ($coachProfileId !== null && ! CoachProfile::query()->where('tenant_id', $user->tenant_id)->whereKey($coachProfileId)->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Coach tidak ditemukan', 404);
        }

        $attributes = array_merge($session->toArray(), ['coach_profile_id' => $coachProfileId]);
        $this->assertActualConflict($user, $attributes, $session->id);
        $session->update(['coach_profile_id' => $coachProfileId]);

        if ($session->wasChanged('coach_profile_id')) {
            $this->notifications->notifyTrainingSessionChange($session, 'updated', $user);
        }

        return $session->refresh();
    }

    public function queryForWeb(User $user): Builder
    {
        $this->ensureTenant($user);
        $this->ensurePermission($user, 'session.view');

        $query = TrainingSession::query()->where('tenant_id', $user->tenant_id);
        $activePeriodId = TrainingPeriod::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->value('id');

        if ($activePeriodId !== null) {
            $query->where(function (Builder $periodQuery) use ($activePeriodId): void {
                $periodQuery
                    ->whereNull('training_period_id')
                    ->orWhere('training_period_id', $activePeriodId);
            });
        }

        if ($user->hasRole('pelatih') && ! $user->hasRole('admin')) {
            $coachProfileId = $user->coachProfile?->getKey();

            if ($coachProfileId === null) {
                return $query->whereKey('__no_coach_scope__');
            }

            $query->where(function (Builder $sessionQuery) use ($coachProfileId): void {
                $sessionQuery
                    ->where('coach_profile_id', $coachProfileId)
                    ->orWhereHas('squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                        ->active()
                        ->where('coach_profile_id', $coachProfileId))
                    ->orWhereHas('tournamentTeam.squad.coachAssignments', fn (Builder $assignmentQuery): Builder => $assignmentQuery
                        ->active()
                        ->where('coach_profile_id', $coachProfileId));
            });
        }

        return $query;
    }

    public function complete(User $user, TrainingSession $session): TrainingSession
    {
        $this->ensureSessionAccess($user, $session, 'session.complete');

        if ($session->status !== TrainingSession::STATUS_SCHEDULED) {
            throw new ApiException('SESSION_INVALID_STATE', 'Session hanya dapat diselesaikan dari status scheduled', 422);
        }

        $session->update(['status' => TrainingSession::STATUS_COMPLETED]);
        $this->notifications->notifyTrainingSessionChange($session, 'completed', $user);

        return $session->refresh();
    }

    public function cancel(User $user, TrainingSession $session, ?string $reason = null): TrainingSession
    {
        $this->ensureSessionAccess($user, $session, 'session.cancel');

        if ($session->status !== TrainingSession::STATUS_SCHEDULED) {
            throw new ApiException('SESSION_INVALID_STATE', 'Session hanya dapat dibatalkan dari status scheduled', 422);
        }

        $session->update([
            'status' => TrainingSession::STATUS_CANCELLED,
            'notes' => $reason ?: $session->notes,
        ]);
        $this->notifications->notifyTrainingSessionChange($session, 'cancelled', $user);

        return $session->refresh();
    }

    public function openAttendance(User $user, TrainingSession $session): TrainingSession
    {
        $this->ensureSessionAccess($user, $session, 'session.attendance.open');

        if ($session->status !== TrainingSession::STATUS_SCHEDULED) {
            throw new ApiException('SESSION_INVALID_STATE', 'Absensi hanya dapat dibuka untuk session scheduled', 422);
        }

        if ($session->attendance_closed_at !== null) {
            throw new ApiException('ATTENDANCE_ALREADY_CLOSED', 'Absensi session sudah ditutup', 422);
        }

        $wasAttendanceOpened = $session->attendance_opened_at === null;
        $session->update([
            'attendance_opened_at' => $session->attendance_opened_at ?: now(),
            'attendance_opened_by' => $session->attendance_opened_by ?: $user->id,
        ]);

        if ($wasAttendanceOpened) {
            $this->notifications->notifyTrainingSessionChange($session, 'attendance_opened', $user);
        }

        return $session->refresh();
    }

    public function closeAttendance(User $user, TrainingSession $session): TrainingSession
    {
        $this->ensureSessionAccess($user, $session, 'session.attendance.close');

        if ($session->attendance_opened_at === null) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }

        $wasAttendanceClosed = $session->attendance_closed_at === null;
        $session->update(['attendance_closed_at' => $session->attendance_closed_at ?: now()]);

        if ($wasAttendanceClosed) {
            $this->notifications->notifyTrainingSessionChange($session, 'attendance_closed', $user);
        }

        return $session->refresh();
    }

    public function recordStudentAttendance(User $user, TrainingSession $session, Student $student, array $data): StudentAttendanceEntry
    {
        $existing = StudentAttendanceEntry::query()
            ->where('tenant_id', $session->tenant_id)
            ->where('training_session_id', $session->id)
            ->where('student_id', $student->id)
            ->first();
        $previousStatus = $existing?->status;
        $isOverride = $user->hasRole('admin') || $user->hasPermission('student_attendance.override');

        $this->ensureSessionAccess(
            $user,
            $session,
            $existing === null ? 'student_attendance.create' : 'student_attendance.update',
        );

        if ($session->attendance_closed_at !== null) {
            throw new ApiException('ATTENDANCE_ALREADY_CLOSED', 'Absensi session sudah ditutup', 422);
        }

        if ($session->attendance_opened_at === null || $session->status !== TrainingSession::STATUS_SCHEDULED) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }

        if ($student->tenant_id !== $session->tenant_id || ! $this->studentBelongsToSession($student, $session)) {
            throw new ApiException('ATTENDANCE_NOT_ON_ROSTER', 'Siswa tidak terdaftar pada session ini', 422);
        }

        if ($existing?->source === StudentAttendanceEntry::SOURCE_QR && ! $isOverride) {
            throw new ApiException('ATTENDANCE_OVERRIDE_REQUIRED', 'Absensi QR membutuhkan izin override untuk diubah', 403);
        }

        $existing ??= new StudentAttendanceEntry([
            'tenant_id' => $session->tenant_id,
            'training_session_id' => $session->id,
            'student_id' => $student->id,
        ]);
        $existing->fill([
            'status' => $data['status'],
            'source' => StudentAttendanceEntry::SOURCE_MANUAL,
            'checked_at' => $data['checked_at'] ?? now(),
            'recorded_by' => $user->id,
            'notes' => $data['notes'] ?? null,
        ])->save();

        if ($existing->wasRecentlyCreated || $previousStatus !== $existing->status) {
            $student->loadMissing('user');
            if ($student->user instanceof User) {
                $this->notifications->create(
                    $student->user,
                    'student_attendance_recorded',
                    ['id' => 'Absensi siswa diperbarui', 'en' => 'Student attendance updated'],
                    ['id' => 'Absensi Anda tercatat dengan status ' . $existing->status . '.', 'en' => 'Your attendance was recorded with status ' . $existing->status . '.'],
                    ['student_attendance_id' => (string) $existing->id, 'training_session_id' => (string) $session->id, 'status' => $existing->status],
                    $existing,
                );
            }
        }

        return $existing->refresh();
    }

    public function findForWeb(User $user, string $id): TrainingSession
    {
        $session = $this->queryForWeb($user)->whereKey($id)->first();

        if ($session === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Session tidak ditemukan', 404);
        }

        return $session;
    }

    /** @return array{squad_id: ?string, tournament_team_id: ?string} */
    private function validatedOwner(User $user, array $data): array
    {
        $squadId = $data['squad_id'] ?? null;
        $tournamentTeamId = $data['tournament_team_id'] ?? null;

        if (($squadId === null) === ($tournamentTeamId === null)) {
            throw new ApiException('SESSION_OWNER_INVALID', 'Session harus memiliki tepat satu Squad atau Tournament Team', 422);
        }

        if ($squadId !== null && ! Squad::query()->where('tenant_id', $user->tenant_id)->whereKey($squadId)->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Squad session tidak ditemukan', 404);
        }

        if ($tournamentTeamId !== null && ! TournamentTeam::query()->where('tenant_id', $user->tenant_id)->whereKey($tournamentTeamId)->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Tournament Team session tidak ditemukan', 404);
        }

        return ['squad_id' => $squadId, 'tournament_team_id' => $tournamentTeamId];
    }

    /** @param array<string, mixed> $data */
    private function validatedReferences(User $user, array $data): void
    {
        if (array_key_exists('training_period_id', $data) && $data['training_period_id'] !== null) {
            $period = TrainingPeriod::query()
                ->where('tenant_id', $user->tenant_id)
                ->whereKey($data['training_period_id'])
                ->first();

            if ($period === null) {
                throw new ApiException('RESOURCE_NOT_FOUND', 'Periode akademik sesi tidak ditemukan', 404);
            }

            if (isset($data['session_date']) && ! Carbon::parse((string) $data['session_date'])->betweenIncluded($period->start_date, $period->end_date)) {
                throw new ApiException('SESSION_OUTSIDE_PERIOD', 'Tanggal sesi berada di luar periode akademik', 422);
            }
        }

        if (array_key_exists('coach_profile_id', $data) && $data['coach_profile_id'] !== null && ! CoachProfile::query()->where('tenant_id', $user->tenant_id)->whereKey($data['coach_profile_id'])->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Coach session tidak ditemukan', 404);
        }
    }

    /**
     * @param  array{squad_id: ?string, tournament_team_id: ?string}  $owner
     * @param  array<string, mixed>  $data
     */
    private function applyActivePeriod(User $user, array $owner, array $data): array
    {
        if ($owner['squad_id'] === null || ($data['training_period_id'] ?? null) !== null) {
            return $data;
        }

        $periodId = TrainingPeriod::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('is_active', true)
            ->value('id');

        if ($periodId === null) {
            throw new ApiException('TRAINING_PERIOD_ACTIVE_NOT_FOUND', 'Belum ada periode akademik aktif untuk sesi ini', 422);
        }

        $data['training_period_id'] = $periodId;

        return $data;
    }

    private function ensureMutable(TrainingSession $session): void
    {
        if ($session->status !== TrainingSession::STATUS_SCHEDULED || $session->attendance_opened_at !== null) {
            throw new ApiException('SESSION_NOT_MUTABLE', 'Session hanya dapat diubah sebelum attendance dibuka', 422);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertActualConflict(User $user, array $data, ?string $except = null): void
    {
        $this->assertDateTimeRange($data);
        $ownerColumn = ($data['tournament_team_id'] ?? null) !== null ? 'tournament_team_id' : 'squad_id';
        $ownerId = $data[$ownerColumn] ?? null;

        if ($ownerId === null) {
            return;
        }

        $query = TrainingSession::query()
            ->where('tenant_id', $user->tenant_id)
            ->where($ownerColumn, $ownerId)
            ->whereDate('session_date', $data['session_date'])
            ->where('start_time', '<', $data['end_time'])
            ->where('end_time', '>', $data['start_time'])
            ->where('status', TrainingSession::STATUS_SCHEDULED);

        if ($except !== null) {
            $query->where('id', '!=', $except);
        }

        if ($query->exists()) {
            throw new ApiException('SESSION_OVERLAP', 'Session Squad atau Tournament Team overlap', 422);
        }

        if (($data['coach_profile_id'] ?? null) !== null) {
            $coachQuery = TrainingSession::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('coach_profile_id', $data['coach_profile_id'])
                ->whereDate('session_date', $data['session_date'])
                ->where('start_time', '<', $data['end_time'])
                ->where('end_time', '>', $data['start_time'])
                ->where('status', TrainingSession::STATUS_SCHEDULED);

            if ($except !== null) {
                $coachQuery->where('id', '!=', $except);
            }

            if ($coachQuery->exists()) {
                throw new ApiException('SESSION_COACH_OVERLAP', 'Jadwal Coach overlap', 422);
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function assertExistingSessionForDate(User $user, array $data): void
    {
        $ownerColumn = ($data['tournament_team_id'] ?? null) !== null ? 'tournament_team_id' : 'squad_id';
        $ownerId = $data[$ownerColumn] ?? null;

        if ($ownerId === null || ! isset($data['session_date'])) {
            return;
        }

        $exists = TrainingSession::query()
            ->where('tenant_id', $user->tenant_id)
            ->where($ownerColumn, $ownerId)
            ->whereDate('session_date', $data['session_date'])
            ->where('status', TrainingSession::STATUS_SCHEDULED)
            ->exists();

        if ($exists) {
            throw new ApiException('SESSION_ALREADY_SCHEDULED', 'Sesi untuk Tim pada tanggal tersebut sudah dibuat.', 422);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertDateTimeRange(array $data): void
    {
        $start = Carbon::parse((string) $data['start_time']);
        $end = Carbon::parse((string) $data['end_time']);

        if ($end->lessThanOrEqualTo($start)) {
            throw new ApiException('SESSION_INVALID_TIME', 'Jam selesai harus setelah jam mulai', 422);
        }
    }

    private function studentBelongsToSession(Student $student, TrainingSession $session): bool
    {
        if ($session->squad_id !== null && $student->squadMemberships()
            ->where('squad_id', $session->squad_id)
            ->active()
            ->exists()) {
            return true;
        }

        return $session->tournament_team_id !== null
            && $student->tournamentRosters()->where('tournament_team_id', $session->tournament_team_id)->exists();
    }

    private function ensureSessionAccess(User $user, TrainingSession $session, string $permission): void
    {
        $this->ensureTenant($user);
        $this->ensurePermission($user, $permission);

        if ((string) $session->tenant_id !== (string) $user->tenant_id) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Session tidak ditemukan', 404);
        }

        if ($user->hasRole('pelatih') && ! $this->queryForWeb($user)->whereKey($session->id)->exists()) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Session tidak ditemukan', 404);
        }
    }

    private function ensurePermission(User $user, string $permission): void
    {
        if (! $user->hasRole('admin') && ! $user->hasPermission($permission)) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin mengakses session', 403);
        }
    }

    private function ensureTenant(User $user): void
    {
        if ($user->tenant_id === null) {
            throw new ApiException('FORBIDDEN_ROLE', 'Akun belum terhubung ke SSB', 403);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeTranslatedAttributes(array $data): array
    {
        foreach (['training_focus', 'training_focus_description', 'notes'] as $attribute) {
            $localizedAttribute = $attribute . '_id';

            if (array_key_exists($localizedAttribute, $data) && ! array_key_exists($attribute, $data)) {
                $data[$attribute] = $data[$localizedAttribute];
            }

            unset($data[$localizedAttribute]);
        }

        return $data;
    }

    private function activeCoachForSquad(?string $squadId, string $date): ?string
    {
        if ($squadId === null) {
            return null;
        }

        $assignment = CoachSquadAssignment::query()
            ->where('squad_id', $squadId)
            ->orderByDesc('assignment_type')
            ->active()
            ->whereDate('starts_at', '<=', $date)
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('ends_at')->orWhereDate('ends_at', '>=', $date);
            })
            ->first();

        return $assignment?->coach_profile_id;
    }
}
