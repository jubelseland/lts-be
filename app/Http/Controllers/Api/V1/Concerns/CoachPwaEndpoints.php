<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Actions\Leave\ReviewStudentLeaveByCoach;
use App\Exceptions\ApiException;
use App\Http\Resources\StudentTeamMemberResource;
use App\Models\CoachAttendanceEntry;
use App\Models\Injury;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentTeam;
use App\Services\AttendanceQrService;
use App\Services\AttendanceSummaryService;
use App\Services\InjuryService;
use App\Services\NotificationService;
use App\Services\TrainingSessionService;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

trait CoachPwaEndpoints
{
    public function coachInjuries(Request $request): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = Injury::query()->where('tenant_id', $user->tenant_id)->whereHas('student.squadMemberships', fn (Builder $membership): Builder => $membership->where('status', 'active')->whereHas('squad.coachAssignments', fn (Builder $assignment): Builder => $assignment->where('coach_profile_id', $coach->id)->where('is_active', true)))->with(['student', 'reviewedBy']);

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($this->paginateOrGet($query, $request))));
    }

    public function coachInjury(Request $request, string $injury): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = Injury::query()->where('tenant_id', $user->tenant_id)->whereKey($injury)->with(['student', 'reviewedBy'])->first();
        if ($record === null) {
            throw $this->notFound('Data cedera tidak ditemukan');
        }
        app(InjuryService::class)->ensureCoachCanAccess($user, $record, $coach);

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($record->toArray())));
    }

    public function reviewCoachInjury(Request $request, string $injury, string $status): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = Injury::query()->where('tenant_id', $user->tenant_id)->whereKey($injury)->first();
        if ($record === null) {
            throw $this->notFound('Data cedera tidak ditemukan');
        }
        app(InjuryService::class)->ensureCoachCanAccess($user, $record, $coach);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:5000']]);
        $record = app(InjuryService::class)->review($user, $record, $status, $data['note'] ?? null);

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($record->toArray())), 'Status cedera berhasil diperbarui');
    }

    public function approveCoachInjury(Request $request, string $injury): JsonResponse
    {
        return $this->reviewCoachInjury($request, $injury, Injury::STATUS_APPROVED);
    }

    public function rejectCoachInjury(Request $request, string $injury): JsonResponse
    {
        return $this->reviewCoachInjury($request, $injury, Injury::STATUS_REJECTED);
    }

    public function coachSessions(Request $request): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = $this->coachSessionQuery($user, $coach)->with('coachProfile.employee');

        return $this->success($this->addSessionCoachName($this->paginateOrGet($query, $request)));
    }

    public function coachSession(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->coachSessionQuery($user, $coach)->whereKey($session)->with(['squad', 'tournamentTeam', 'coachProfile.employee'])->first();
        if ($record === null) {
            throw $this->notFound('Session tidak ditemukan');
        }

        return $this->success($this->addSessionCoachName($record->toArray()));
    }

    public function updateCoachSession(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $data = $request->validate([
            'training_focus' => ['sometimes', 'nullable', 'string', 'max:150'],
            'training_focus_description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);
        $record = app(TrainingSessionService::class)->update($user, $record, $data);

        return $this->success($record->toArray(), 'Sesi latihan berhasil diperbarui');
    }

    public function coachCheckIn(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);
        $entry = CoachAttendanceEntry::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('training_session_id', $record->id)
            ->where('coach_profile_id', $coach->id)
            ->first();

        if ($entry?->check_in_at !== null) {
            throw new ApiException('ALREADY_CHECKED_IN', 'Coach sudah check-in untuk session ini', 409);
        }

        $data = $this->attendanceInput($request);
        $distance = $this->validateLocation($user, $data);
        $entry ??= new CoachAttendanceEntry([
            'tenant_id' => $user->tenant_id,
            'training_session_id' => $record->id,
            'coach_profile_id' => $coach->id,
        ]);
        $entry->fill([
            'check_in_at' => now(),
            'check_in_latitude' => $data['latitude'],
            'check_in_longitude' => $data['longitude'],
            'check_in_distance_meters' => $distance,
            'check_in_radius_snapshot' => $this->radius($user),
            'check_in_selfie_path' => $this->selfiePath($request),
            'status' => $this->attendanceStatus($user),
        ])->save();
        $notifications = app(NotificationService::class);
        $coachName = $coach->employee?->full_name ?? $user->getFilamentName();
        $sessionContext = $notifications->trainingSessionContext($record);
        $notifications->createForUsers(
            $notifications->coachAttendanceReviewers((string) $user->tenant_id),
            'coach_check_in',
            ['id' => 'Coach check-in · ' . $coachName, 'en' => 'Coach check-in · ' . $coachName],
            ['id' => 'Coach ' . $coachName . ' berhasil check-in untuk sesi latihan. ' . $sessionContext['summary'], 'en' => 'Coach ' . $coachName . ' checked in for the training session. ' . $sessionContext['summary']],
            [
                'training_session_id' => (string) $record->id,
                'coach_attendance_id' => (string) $entry->id,
                'actor_name' => $coachName,
                'actor_label' => 'Coach',
                ...$sessionContext,
            ],
            $entry,
        );

        return $this->success($this->localizeAttendanceTimestamps($entry->toArray(), $user), 'Check-in Coach berhasil');
    }

    public function coachCheckOut(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);
        $entry = CoachAttendanceEntry::query()->where('tenant_id', $user->tenant_id)->where('training_session_id', $record->id)->where('coach_profile_id', $coach->id)->first();
        if ($entry === null || $entry->check_in_at === null) {
            throw new ApiException('ATTENDANCE_NOT_STARTED', 'Coach belum check-in', 422);
        }
        if ($entry->check_out_at !== null) {
            throw new ApiException('ALREADY_CHECKED_OUT', 'Coach sudah check-out untuk session ini', 409);
        }
        $data = $this->attendanceInput($request);
        $distance = $this->validateLocation($user, $data);
        $entry->update(['check_out_at' => now(), 'check_out_latitude' => $data['latitude'], 'check_out_longitude' => $data['longitude'], 'check_out_distance_meters' => $distance, 'check_out_radius_snapshot' => $this->radius($user), 'check_out_selfie_path' => $this->selfiePath($request)]);
        $notifications = app(NotificationService::class);
        $coachName = $coach->employee?->full_name ?? $user->getFilamentName();
        $sessionContext = $notifications->trainingSessionContext($record);
        $notifications->createForUsers(
            $notifications->coachAttendanceReviewers((string) $user->tenant_id),
            'coach_check_out',
            ['id' => 'Coach check-out · ' . $coachName, 'en' => 'Coach check-out · ' . $coachName],
            ['id' => 'Coach ' . $coachName . ' berhasil check-out dari sesi latihan. ' . $sessionContext['summary'], 'en' => 'Coach ' . $coachName . ' checked out from the training session. ' . $sessionContext['summary']],
            [
                'training_session_id' => (string) $record->id,
                'coach_attendance_id' => (string) $entry->id,
                'actor_name' => $coachName,
                'actor_label' => 'Coach',
                ...$sessionContext,
            ],
            $entry,
        );

        return $this->success($this->localizeAttendanceTimestamps($entry->refresh()->toArray(), $user), 'Check-out Coach berhasil');
    }

    public function coachAttendance(Request $request): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = CoachAttendanceEntry::query()->where('tenant_id', $user->tenant_id)->where('coach_profile_id', $coach->id)->with('trainingSession');

        return $this->success($this->localizeAttendanceTimestamps($this->paginateOrGet($query, $request), $user));
    }

    public function coachAttendanceSummary(Request $request): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $filters = $request->validate([
            'period' => ['sometimes', Rule::in(['this_month', 'last_2_months', 'last_3_months', 'training_period'])],
            'training_period_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date'],
            'until' => ['sometimes', 'date', 'after_or_equal:from'],
        ]);

        return $this->success(app(AttendanceSummaryService::class)->coach(
            $user,
            $coach,
            $filters['from'] ?? null,
            $filters['until'] ?? null,
            $filters['period'] ?? null,
            $filters['training_period_id'] ?? null,
        ));
    }

    public function openStudentAttendance(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);
        $checkedIn = CoachAttendanceEntry::query()->where('tenant_id', $user->tenant_id)->where('training_session_id', $record->id)->where('coach_profile_id', $coach->id)->whereNotNull('check_in_at')->exists();
        if (! $checkedIn) {
            throw new ApiException('COACH_ATTENDANCE_REQUIRED', 'Coach harus check-in sebelum membuka absensi siswa', 422);
        }
        $record = app(TrainingSessionService::class)->openAttendance($user, $record);

        return $this->success($record->refresh()->toArray(), 'Absensi siswa dibuka');
    }

    public function studentAttendanceQr(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);
        if ($record->attendance_opened_at === null) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }

        $qrCode = $this->encodeQr($record);

        return $this->success([
            'qr_code' => $qrCode,
            'qr_image' => app(AttendanceQrService::class)->imageDataUri($qrCode),
        ]);
    }

    public function downloadStudentAttendanceQr(Request $request, string $session): Response
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);

        if ($record->attendance_opened_at === null) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }

        $code = $this->encodeQr($record);

        return response(app(AttendanceQrService::class)->imageSvg($code), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="qr-absensi-' . $record->id . '.svg"',
        ]);
    }

    public function coachStudentAttendance(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $students = $this->sessionStudents($record);
        $entries = StudentAttendanceEntry::query()->where('tenant_id', $user->tenant_id)->where('training_session_id', $record->id)->get()->keyBy('student_id');

        return $this->success($students->map(fn (Student $student): array => ['student' => $student->toArray(), 'attendance' => $entries->get($student->id)?->toArray()])->values());
    }

    public function updateCoachStudentAttendance(Request $request, string $session, string $student): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);
        $studentRecord = $this->sessionStudents($record)->firstWhere('id', $student);
        if ($studentRecord === null) {
            throw new ApiException('ATTENDANCE_NOT_ON_ROSTER', 'Siswa tidak terdaftar pada session ini', 422);
        }
        $data = $request->validate(['status' => ['required', 'in:hadir,terlambat,izin,sakit,alpa'], 'notes' => ['nullable', 'string']]);
        $entry = app(TrainingSessionService::class)->recordStudentAttendance($user, $record, $studentRecord, $data);

        return $this->success($entry->toArray());
    }

    public function closeStudentAttendance(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);
        if ($record->attendance_opened_at === null) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }
        $record = app(TrainingSessionService::class)->closeAttendance($user, $record);

        return $this->success($record->refresh()->toArray(), 'Absensi siswa ditutup');
    }

    public function completeCoachSession(Request $request, string $session): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = $this->resolveCoachSession($user, $coach, $session);
        $this->ensureSessionActive($record);
        $record = app(TrainingSessionService::class)->complete($user, $record);

        return $this->success($record->refresh()->toArray(), 'Session berhasil diselesaikan');
    }

    public function coachSquads(Request $request): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = Squad::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereHas('coachAssignments', fn (Builder $q): Builder => $q->where('coach_profile_id', $coach->id)->where('is_active', true))
            ->with('ageClass:id,name');

        return $this->success($this->formatCoachSquads($this->paginateOrGet($query, $request)));
    }

    public function coachSquad(Request $request, string $squad): JsonResponse
    {
        $record = $this->coachSquadRecord($request, $squad);
        $record->load('ageClass:id,name');

        return $this->success($this->formatCoachSquad($record->toArray()));
    }

    public function coachSquadStudents(Request $request, string $squad): JsonResponse
    {
        $record = $this->coachSquadRecord($request, $squad);
        $students = $record->memberships()
            ->where('status', 'active')
            ->with('student')
            ->get()
            ->pluck('student')
            ->filter()
            ->values();

        return $this->success(StudentTeamMemberResource::collection($students)->resolve());
    }

    public function coachSquadAttendanceSummary(Request $request, string $squad): JsonResponse
    {
        [$user] = $this->coachActor($request);
        $record = $this->coachSquadRecord($request, $squad);
        $filters = $request->validate([
            'date' => ['sometimes', 'date'],
        ]);

        return $this->success(app(AttendanceSummaryService::class)->coachSquad($user, $record, $filters['date'] ?? null));
    }

    public function coachStudentLeaves(Request $request): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = StudentLeaveRequest::query()->where('tenant_id', $user->tenant_id)->whereHas('student.squadMemberships', fn (Builder $q): Builder => $q->where('status', 'active')->whereHas('squad.coachAssignments', fn (Builder $a): Builder => $a->where('coach_profile_id', $coach->id)->where('is_active', true)))->with('student');

        return $this->success($this->leaveAttachmentUrls($this->studentLeavePayload($this->paginateOrGet($query, $request))));
    }

    public function coachStudentLeave(Request $request, string $leave): JsonResponse
    {
        $record = $this->coachLeaveRecord($request, $leave)->load('student');

        return $this->success($this->leaveAttachmentUrls($this->studentLeavePayload($record->toArray())));
    }

    public function approveStudentLeave(Request $request, string $leave): JsonResponse
    {
        [$user] = $this->coachActor($request);
        $record = app(ReviewStudentLeaveByCoach::class)($this->coachLeaveRecord($request, $leave), $user, true);

        return $this->success($this->leaveAttachmentUrls($record->refresh()->toArray()));
    }

    public function rejectStudentLeave(Request $request, string $leave): JsonResponse
    {
        [$user] = $this->coachActor($request);
        $record = app(ReviewStudentLeaveByCoach::class)($this->coachLeaveRecord($request, $leave), $user, false);

        return $this->success($this->leaveAttachmentUrls($record->refresh()->toArray()));
    }

    public function coachTournaments(Request $request): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = Tournament::query()->where('tenant_id', $user->tenant_id)->whereHas('teams.squad.coachAssignments', fn (Builder $q): Builder => $q->where('coach_profile_id', $coach->id)->where('is_active', true));

        return $this->success($this->paginateOrGet($query, $request));
    }

    public function coachTournament(Request $request, string $tournament): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $record = Tournament::query()->where('tenant_id', $user->tenant_id)->whereKey($tournament)->whereHas('teams.squad.coachAssignments', fn (Builder $q): Builder => $q->where('coach_profile_id', $coach->id)->where('is_active', true))->with('teams')->first();
        if ($record === null) {
            throw $this->notFound('Turnamen tidak ditemukan');
        }

        return $this->success($record->toArray());
    }

    public function coachTournamentTeams(Request $request, string $tournament): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = TournamentTeam::query()->where('tenant_id', $user->tenant_id)->where('tournament_id', $tournament)->whereHas('squad.coachAssignments', fn (Builder $q): Builder => $q->where('coach_profile_id', $coach->id)->where('is_active', true));

        return $this->success($this->paginateOrGet($query, $request));
    }

    public function coachTournamentMatches(Request $request, string $tournament): JsonResponse
    {
        [$user, $coach] = $this->coachActor($request);
        $query = TournamentMatch::query()->where('tenant_id', $user->tenant_id)->where('tournament_id', $tournament)->whereHas('tournamentTeam.squad.coachAssignments', fn (Builder $q): Builder => $q->where('coach_profile_id', $coach->id)->where('is_active', true));

        return $this->success($this->paginateOrGet($query, $request));
    }

    /**
     * @param  array<int|string, mixed>|array<string, mixed>  $squads
     * @return array<int|string, mixed>|array<string, mixed>
     */
    private function formatCoachSquads(array $squads): array
    {
        if (array_key_exists('data', $squads) && is_array($squads['data'])) {
            $squads['data'] = array_map(
                fn (array $squad): array => $this->formatCoachSquad($squad),
                $squads['data'],
            );

            return $squads;
        }

        return array_map(
            fn (array $squad): array => $this->formatCoachSquad($squad),
            $squads,
        );
    }

    /** @param array<string, mixed> $squad */
    private function formatCoachSquad(array $squad): array
    {
        $ageClass = $squad['age_class'] ?? null;

        $squad['age_class'] = is_array($ageClass) && array_key_exists('name', $ageClass)
            ? ['name' => $ageClass['name']]
            : null;

        return $squad;
    }
}
