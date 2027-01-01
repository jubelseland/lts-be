<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Actions\Attendance\CheckInStudentAttendance;
use App\Actions\Attendance\ScanStudentAttendanceQr;
use App\Actions\Finance\CreateFinancePaymentAttempt;
use App\Enums\BtnVaOperationStatus;
use App\Enums\PlatformQrisUsage;
use App\Exceptions\ApiException;
use App\Exceptions\BtnSnapException;
use App\Exceptions\BtnStatusInquiryIdentifierUnavailable;
use App\Exceptions\BtnStatusReconciliationRequired;
use App\Http\Resources\FinanceBillResource;
use App\Http\Resources\FinancePaymentAttemptResource;
use App\Http\Resources\FinancePaymentResource;
use App\Http\Resources\PaymentMethodResource;
use App\Http\Resources\SquadResource;
use App\Http\Resources\StudentTeamMemberResource;
use App\Models\BtnVaOperation;
use App\Models\BtnVirtualAccount;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Injury;
use App\Models\PaymentMethod;
use App\Models\PlatformQris;
use App\Models\PlayerAchievement;
use App\Models\PlayerReport;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentDocument;
use App\Models\StudentLeaveRequest;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\AttendanceSummaryService;
use App\Services\BtnPaymentAmount;
use App\Services\BtnVirtualAccountLifecycle;
use App\Services\FinanceBillReceiptPdfService;
use App\Services\FinanceBillReceiptService;
use App\Services\InjuryService;
use App\Services\LeaveSubmissionService;
use App\Services\PrepareBtnStudentBillPaymentAttempt;
use App\Services\StudentBillPaymentStatus;
use App\Services\StudentBillQrisPaymentService;
use App\Services\StudentDocumentService;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use App\Support\StudentSelfAttendance;
use App\Support\StudentValueLabel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

trait StudentPwaEndpoints
{
    public function studentSsbProfile(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $tenant = $user->tenant()->firstOrFail();

        return $this->success($tenant->only(['id', 'name', 'slug', 'address', 'phone', 'email', 'logo_path']));
    }

    public function studentDocuments(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $query = StudentDocument::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('student_id', $student->id)
            ->orderBy('document_type');

        return $this->success($this->studentDocumentPayload($this->paginateOrGet($query, $request), $student->nationality));
    }

    public function studentDocumentTypes(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $uploadedDocuments = $student->documents()->get(['id', 'document_type'])->keyBy('document_type');

        $types = collect(StudentDocument::documentTypeDefinitions($student->nationality))
            ->map(function (array $definition) use ($uploadedDocuments): array {
                $type = $definition['code'];
                $document = $uploadedDocuments->get($type);

                return [
                    'document_type_code' => $type,
                    'document_type' => $definition['label'],
                    'document_type_labels' => $definition['labels'],
                    'is_required' => $definition['is_required'],
                    'is_uploaded' => $document !== null,
                    'document_id' => $document?->id,
                ];
            })
            ->values()
            ->all();

        return $this->success($types);
    }

    public function studentDocument(Request $request, string $document): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = $this->studentDocumentRecord($student, $document);

        return $this->success($this->studentDocumentRecordPayload($record->toArray(), $student->nationality));
    }

    public function storeStudentDocument(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $data = $request->validate([
            'document_type' => ['required', 'string', Rule::in(array_keys(StudentDocument::documentTypeOptions($student->nationality)))],
            'file' => ['required', 'file', 'max:' . DocumentStorage::MAX_SIZE_KB, 'mimetypes:' . implode(',', DocumentStorage::acceptedMimeTypes())],
        ]);
        $record = app(StudentDocumentService::class)->createForStudent($user, $student, [
            'document_type' => $data['document_type'],
            'file_path' => $data['file'],
        ]);

        return $this->success($this->studentDocumentRecordPayload($record->toArray(), $student->nationality), 'Dokumen siswa berhasil diunggah', 201);
    }

    public function updateStudentDocument(Request $request, string $document): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $record = $this->studentDocumentRecord($student, $document);
        $data = $request->validate([
            'document_type' => ['sometimes', 'required', 'string', Rule::in(array_keys(StudentDocument::documentTypeOptions($student->nationality)))],
            'file' => ['sometimes', 'required', 'file', 'max:' . DocumentStorage::MAX_SIZE_KB, 'mimetypes:' . implode(',', DocumentStorage::acceptedMimeTypes())],
        ]);
        $attributes = [];

        if (array_key_exists('document_type', $data)) {
            $attributes['document_type'] = $data['document_type'];
        }

        if (array_key_exists('file', $data)) {
            $attributes['file_path'] = $data['file'];
        }

        $record = app(StudentDocumentService::class)->updateForStudent($user, $record, $attributes);

        return $this->success($this->studentDocumentRecordPayload($record->toArray(), $student->nationality), 'Dokumen siswa berhasil diperbarui');
    }

    public function downloadStudentDocument(Request $request, string $document): mixed
    {
        [, $student] = $this->studentActor($request);
        $record = $this->studentDocumentRecord($student, $document);

        if (! DocumentStorage::exists($record->file_path)) {
            throw $this->notFound('File dokumen siswa tidak ditemukan');
        }

        return DocumentStorage::download($record->file_path, $record->original_name, $record->mime_type);
    }

    protected function studentDocumentPayload(mixed $payload, ?string $nationality = null): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (array $record): array => $this->studentDocumentRecordPayload($record, $nationality),
                $payload['data'],
            );

            return $payload;
        }

        return array_map(
            fn (array $record): array => $this->studentDocumentRecordPayload($record, $nationality),
            $payload,
        );
    }

    /** @param array<string, mixed> $record */
    protected function studentDocumentRecordPayload(array $record, ?string $nationality = null): array
    {
        $documentType = $record['document_type'] ?? null;
        $record['document_type_code'] = $documentType;
        $record['document_type'] = StudentDocument::documentTypeLabel($documentType, $nationality);
        $record['document_type_labels'] = StudentDocument::documentTypeLabelPayload($documentType, $nationality);
        $record['file_path'] = DocumentStorage::temporaryUrl(
            $record['file_path'] ?? null,
            $record['original_name'] ?? null,
            $record['mime_type'] ?? null,
        );

        return $record;
    }

    protected function studentDocumentRecord(Student $student, string $document): StudentDocument
    {
        $record = StudentDocument::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('student_id', $student->id)
            ->whereKey($document)
            ->first();

        if ($record === null) {
            throw $this->notFound('Dokumen siswa tidak ditemukan');
        }

        return $record;
    }

    public function studentSessions(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $query = $this->studentSessionQuery($student)->with([
            'coachProfile.employee',
            'squad.ageClass',
            'squad.coachAssignments.coachProfile.employee',
            'tournamentTeam',
        ]);

        return $this->success($this->studentSessionPayload($this->paginateOrGet($query, $request)));
    }

    public function studentTeam(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $membership = $student->squadMemberships()->where('status', 'active')->with(['squad.ageClass', 'squad.coachAssignments.coachProfile.employee'])->latest('starts_at')->first();

        if ($membership === null || $membership->squad === null) {
            throw $this->notFound('Siswa belum memiliki tim aktif');
        }

        return $this->success(SquadResource::make($membership->squad)->resolve(), 'Data tim siswa berhasil diambil');
    }

    public function studentTeamStudents(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $membership = $student->squadMemberships()->where('status', 'active')->latest('starts_at')->first();

        if ($membership === null) {
            throw $this->notFound('Siswa belum memiliki tim aktif');
        }

        $students = Student::query()->where('tenant_id', $student->tenant_id)->whereHas('squadMemberships', fn (Builder $query): Builder => $query->where('squad_id', $membership->squad_id)->where('status', 'active'))->orderBy('name')->get();

        return $this->success(StudentTeamMemberResource::collection($students)->resolve(), 'Daftar siswa dalam tim berhasil diambil');
    }

    public function studentSession(Request $request, string $session): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $trainingSession = $this->studentSessionQuery($student)->whereKey($session)->with([
            'coachProfile.employee',
            'squad.ageClass',
            'squad.coachAssignments.coachProfile.employee',
            'tournamentTeam',
        ])->first();

        if ($trainingSession === null) {
            throw $this->notFound('Session tidak ditemukan');
        }

        return $this->success($this->studentSessionPayload($trainingSession->toArray()));
    }

    private function studentSessionPayload(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return StudentValueLabel::payload($payload);
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map($this->normalizeStudentSession(...), $payload['data']);
        } elseif (array_is_list($payload)) {
            $payload = array_map($this->normalizeStudentSession(...), $payload);
        } else {
            $payload = $this->normalizeStudentSession($payload);
        }

        return StudentValueLabel::payload($this->addSessionCoachName($payload));
    }

    /** @param array<string, mixed> $session */
    private function normalizeStudentSession(array $session): array
    {
        if (($session['coach_profile_id'] ?? null) === null) {
            $sessionDate = substr((string) ($session['session_date'] ?? ''), 0, 10);
            $assignment = collect($session['squad']['coach_assignments'] ?? [])
                ->filter(function (mixed $assignment) use ($sessionDate): bool {
                    if (! is_array($assignment) || ($assignment['is_active'] ?? false) !== true) {
                        return false;
                    }

                    $startsAt = substr((string) ($assignment['starts_at'] ?? ''), 0, 10);
                    $endsAt = ($assignment['ends_at'] ?? null) === null ? null : substr((string) $assignment['ends_at'], 0, 10);

                    return ($startsAt === '' || $startsAt <= $sessionDate)
                        && ($endsAt === null || $endsAt >= $sessionDate);
                })
                ->sortBy(fn (array $assignment): int => ($assignment['assignment_type'] ?? null) === 'head' ? 0 : 1)
                ->first();

            if (is_array($assignment) && isset($assignment['coach_profile_id'], $assignment['coach_profile'])) {
                $session['coach_profile_id'] = $assignment['coach_profile_id'];
                $session['coach_profile'] = $assignment['coach_profile'];
            }
        }

        if (($session['coach_profile_id'] ?? null) === null) {
            unset($session['coach_profile_id'], $session['coach_profile']);
        } elseif (($session['coach_profile'] ?? null) === null) {
            unset($session['coach_profile']);
        }

        if (($session['tournament_team_id'] ?? null) === null) {
            unset($session['tournament_team_id'], $session['tournament_team']);
        } elseif (($session['tournament_team'] ?? null) === null) {
            unset($session['tournament_team']);
        }

        return $session;
    }

    public function studentAttendanceScan(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $data = $request->validate(['qr_code' => ['required', 'digits:5']]);
        $entry = app(ScanStudentAttendanceQr::class)($user, $student, $data['qr_code']);

        return $this->studentAttendanceRecorded($entry, $user);
    }

    public function studentAttendanceCheckIn(Request $request, string $session): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $trainingSession = $this->studentSessionQuery($student)->whereKey($session)->first();

        if ($trainingSession === null) {
            throw $this->notFound('Session tidak ditemukan');
        }

        $this->ensureSessionActive($trainingSession);

        if ($trainingSession->attendance_opened_at === null || $trainingSession->attendance_closed_at !== null) {
            throw new ApiException('SESSION_NOT_OPEN', 'Absensi session belum dibuka', 422);
        }

        // Cek awal sebelum validasi lokasi & upload selfie; aturan yang sama
        // diulang di action dengan row lock.
        StudentSelfAttendance::assertCanRecord(StudentAttendanceEntry::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('training_session_id', $trainingSession->id)
            ->where('student_id', $student->id)
            ->first());

        $input = $this->attendanceInput($request);
        $distance = $this->validateLocation($user, $input);
        $entry = app(CheckInStudentAttendance::class)($user, $student, $trainingSession, [
            'latitude' => $input['latitude'],
            'longitude' => $input['longitude'],
            'distance' => $distance,
            'radius' => $this->radius($user),
            'selfie_path' => $this->selfiePath($request),
        ]);

        return $this->studentAttendanceRecorded($entry, $user);
    }

    private function studentAttendanceRecorded(StudentAttendanceEntry $entry, User $user): JsonResponse
    {
        $payload = $this->localizeAttendanceTimestamps($entry->toArray(), $user);
        $payload['overridden_status'] = $entry->overriddenStatus;

        return $this->success(
            StudentValueLabel::payload($payload),
            StudentSelfAttendance::responseMessage($entry),
            $entry->overriddenStatus === null ? 201 : 200,
        );
    }

    public function studentAttendance(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $query = StudentAttendanceEntry::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->with('trainingSession');

        return $this->success(StudentValueLabel::payload($this->localizeAttendanceTimestamps($this->paginateOrGet($query, $request), $user)));
    }

    public function studentAttendanceSummary(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $filters = $request->validate([
            'period' => ['sometimes', Rule::in(['this_month', 'last_2_months', 'last_3_months', 'last_4_months', 'training_period'])],
            'training_period_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date'],
            'until' => ['sometimes', 'date', 'after_or_equal:from'],
            'month' => ['sometimes', 'integer', 'between:1,12', 'required_with:year'],
            'year' => ['sometimes', 'integer', 'between:2000,2100', 'required_with:month'],
        ]);
        $calendarMonth = isset($filters['month'], $filters['year']) && ! isset($filters['from']) && ! isset($filters['until'])
            ? CarbonImmutable::create((int) $filters['year'], (int) $filters['month'], 1)
            : null;

        return $this->success(app(AttendanceSummaryService::class)->student(
            $user,
            $student,
            $filters['from'] ?? $calendarMonth?->toDateString(),
            $filters['until'] ?? $calendarMonth?->endOfMonth()->toDateString(),
            $filters['period'] ?? null,
            $filters['training_period_id'] ?? null,
        ));
    }

    public function studentLeaves(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = StudentLeaveRequest::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id);

        return $this->success($this->leaveAttachmentUrls(StudentValueLabel::payload($this->paginateOrGet($query, $request))));
    }

    public function storeStudentLeave(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $data = $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string'],
            'attachment' => ['nullable', 'file', 'max:' . DocumentStorage::MAX_SIZE_KB, 'mimetypes:' . implode(',', DocumentStorage::acceptedMimeTypes())],
        ]);
        $leave = app(LeaveSubmissionService::class)->submitStudent($user, $student, $data);

        return $this->success($this->leaveAttachmentUrls(StudentValueLabel::payload($leave->toArray())), 'Izin siswa berhasil diajukan', 201);
    }

    public function studentLeave(Request $request, string $leave): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = StudentLeaveRequest::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->whereKey($leave)->first();

        if ($record === null) {
            throw $this->notFound('Izin siswa tidak ditemukan');
        }

        return $this->success($this->leaveAttachmentUrls(StudentValueLabel::payload($record->toArray())));
    }

    protected function studentAchievementPayload(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (array $record): array => $this->studentAchievementRecordPayload($record),
                $payload['data'],
            );

            return $payload;
        }

        return array_is_list($payload)
            ? array_map(fn (array $record): array => $this->studentAchievementRecordPayload($record), $payload)
            : $this->studentAchievementRecordPayload($payload);
    }

    /** @param array<string, mixed> $record */
    protected function studentAchievementRecordPayload(array $record): array
    {
        $payload = StudentValueLabel::payload($record);
        $payload['certificate_path'] = ImageStorage::temporaryUrl($record['certificate_path'] ?? null);

        return $payload;
    }

    public function studentReports(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = PlayerReport::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->with('trainingPeriod');

        return $this->success($this->studentReportPayload($this->paginateOrGet($query, $request)));
    }

    public function studentReport(Request $request, string $report): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = PlayerReport::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->whereKey($report)->first();

        if ($record === null) {
            throw $this->notFound('Rapor tidak ditemukan');
        }

        return $this->success($this->studentReportRecordPayload($record->toArray()));
    }

    protected function studentReportPayload(mixed $payload): mixed
    {
        if (! is_array($payload)) {
            return $payload;
        }

        if (array_key_exists('data', $payload) && is_array($payload['data'])) {
            $payload['data'] = array_map(
                fn (array $record): array => $this->studentReportRecordPayload($record),
                $payload['data'],
            );

            return $payload;
        }

        return array_map(
            fn (array $record): array => $this->studentReportRecordPayload($record),
            $payload,
        );
    }

    /** @param array<string, mixed> $record */
    protected function studentReportRecordPayload(array $record): array
    {
        unset($record['average_score']);
        $record['file_path'] = DocumentStorage::temporaryUrl(
            $record['file_path'] ?? null,
            $record['original_name'] ?? null,
            $record['mime_type'] ?? null,
        );

        return StudentValueLabel::payload($record);
    }

    public function downloadStudentReport(Request $request, string $report): mixed
    {
        [, $student] = $this->studentActor($request);
        $record = PlayerReport::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->whereKey($report)->first();

        if ($record === null || ! DocumentStorage::exists($record->file_path)) {
            throw $this->notFound('File rapor tidak ditemukan');
        }

        return DocumentStorage::download($record->file_path, $record->original_name, $record->mime_type);
    }

    public function studentAchievements(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = PlayerAchievement::query()->where('tenant_id', $student->tenant_id)->where(function (Builder $achievementQuery) use ($student): void {
            $achievementQuery
                ->where('student_id', $student->id)
                ->orWhere(function (Builder $teamQuery) use ($student): void {
                    $teamQuery->where('type', PlayerAchievement::TYPE_TEAM)->whereHas('squad.memberships', function (Builder $membershipQuery) use ($student): void {
                        $membershipQuery
                            ->where('student_id', $student->id)
                            ->whereColumn('student_squad_memberships.starts_at', '<=', 'player_achievements.achievement_date')
                            ->where(function (Builder $dateQuery): void {
                                $dateQuery
                                    ->whereNull('student_squad_memberships.ends_at')
                                    ->orWhereColumn('student_squad_memberships.ends_at', '>=', 'player_achievements.achievement_date');
                            });
                    });
                });
        })->with(['achievementType', 'squad']);

        return $this->success($this->studentAchievementPayload($this->paginateOrGet($query, $request)));
    }

    public function studentAchievement(Request $request, string $achievement): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = PlayerAchievement::query()->where('tenant_id', $student->tenant_id)->whereKey($achievement)->where(function (Builder $achievementQuery) use ($student): void {
            $achievementQuery
                ->where('student_id', $student->id)
                ->orWhere(function (Builder $teamQuery) use ($student): void {
                    $teamQuery->where('type', PlayerAchievement::TYPE_TEAM)->whereHas('squad.memberships', function (Builder $membershipQuery) use ($student): void {
                        $membershipQuery
                            ->where('student_id', $student->id)
                            ->whereColumn('student_squad_memberships.starts_at', '<=', 'player_achievements.achievement_date')
                            ->where(function (Builder $dateQuery): void {
                                $dateQuery
                                    ->whereNull('student_squad_memberships.ends_at')
                                    ->orWhereColumn('student_squad_memberships.ends_at', '>=', 'player_achievements.achievement_date');
                            });
                    });
                });
        })->with(['achievementType', 'squad'])->first();

        if ($record === null) {
            throw $this->notFound('Prestasi tidak ditemukan');
        }

        return $this->success($this->studentAchievementPayload($record->toArray()));
    }

    public function studentTournaments(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = Tournament::query()->where('tenant_id', $student->tenant_id)->whereHas('teams.rosters', fn (Builder $q): Builder => $q->where('student_id', $student->id));

        return $this->success(StudentValueLabel::payload($this->paginateOrGet($query, $request)));
    }

    public function studentTournament(Request $request, string $tournament): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = Tournament::query()->where('tenant_id', $student->tenant_id)->whereKey($tournament)->whereHas('teams.rosters', fn (Builder $q): Builder => $q->where('student_id', $student->id))->with('teams')->first();

        if ($record === null) {
            throw $this->notFound('Turnamen tidak ditemukan');
        }

        return $this->success(StudentValueLabel::payload($record->toArray()));
    }

    public function studentTournamentSessions(Request $request, string $tournament): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = TrainingSession::query()->where('tenant_id', $student->tenant_id)->whereHas('tournamentTeam', fn (Builder $q): Builder => $q->where('tournament_id', $tournament)->whereHas('rosters', fn (Builder $roster): Builder => $roster->where('student_id', $student->id)));

        return $this->success(StudentValueLabel::payload($this->paginateOrGet($query, $request)));
    }

    public function studentTournamentMatches(Request $request, string $tournament): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = TournamentMatch::query()->where('tenant_id', $student->tenant_id)->where('tournament_id', $tournament)->whereHas('tournamentTeam.rosters', fn (Builder $q): Builder => $q->where('student_id', $student->id));

        return $this->success(StudentValueLabel::payload($this->paginateOrGet($query, $request)));
    }

    public function studentInjuries(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = Injury::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->with('reviewedBy');

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($this->paginateOrGet($query, $request))));
    }

    public function studentInjury(Request $request, string $injury): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = Injury::query()->where('tenant_id', $student->tenant_id)->where('student_id', $student->id)->whereKey($injury)->with('reviewedBy')->first();

        if ($record === null) {
            throw $this->notFound('Data cedera tidak ditemukan');
        }

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($record->toArray())));
    }

    public function storeStudentInjury(Request $request): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $data = $request->validate([
            'category' => ['required', 'string', 'max:100'],
            'detail' => ['required', 'string', 'max:5000'],
            'image' => ['nullable', 'file', 'max:' . ImageStorage::MAX_SIZE_KB, 'mimetypes:' . implode(',', ImageStorage::acceptedMimeTypes())],
        ]);
        $record = app(InjuryService::class)->submit($user, $student, $data);

        return $this->success($this->injuryImageUrls(StudentValueLabel::payload($record->load('reviewedBy')->toArray())), 'Laporan cedera berhasil diajukan', 201);
    }

    public function studentBills(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $data = $request->validate(['status' => ['nullable', Rule::in(['issued', 'partially_paid', 'paid', 'overdue', 'cancelled'])]]);
        $query = $this->studentBillsQuery($student)
            ->when($data['status'] ?? null, fn (Builder $billQuery, string $status): Builder => $billQuery->where('status', $status))
            ->with(['student', 'billType'])
            ->withSum('payments', 'amount_paid')
            ->latest('issued_at');

        if ($request->filled('per_page') || $request->filled('page')) {
            $paginator = $query->paginate(min((int) $request->input('per_page', 15), 100));

            return $this->success(
                $this->studentFinanceBillPayloads($paginator->getCollection(), $request),
                'Berhasil',
                200,
                ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
                ['first' => $paginator->url(1), 'last' => $paginator->url($paginator->lastPage()), 'prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl()],
            );
        }

        return $this->success($this->studentFinanceBillPayloads($query->get(), $request));
    }

    public function studentPaymentMethods(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $methods = PaymentMethod::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('is_active', true)
            ->when(! config('finance.offline_payments_enabled'), fn (Builder $query): Builder => $query->whereNotIn('code', ['cash', 'transfer']))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $this->success(PaymentMethodResource::collection($methods)->resolve($request));
    }

    public function studentBillQrisQuote(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        $data = $request->validate(['amount' => ['nullable', 'integer', 'min:1']]);
        $service = app(StudentBillQrisPaymentService::class);
        $service->assertPayable($billRecord);

        $qris = PlatformQris::activeFor(PlatformQrisUsage::StudentBill);

        if ($qris === null) {
            throw new ApiException('QRIS_NOT_AVAILABLE', 'QRIS pembayaran belum tersedia. Silakan hubungi admin SSB.', 503);
        }

        $quote = $service->quote($billRecord, isset($data['amount']) ? (int) $data['amount'] : null);

        return $this->success([
            'bill_id' => (string) $billRecord->getKey(),
            'currency' => 'IDR',
            'outstanding_amount' => $service->outstanding($billRecord),
            'principal_amount' => $quote->breakdown->principalAmount,
            'payer_fee_amount' => $quote->breakdown->payerFeeAmount,
            'total_amount' => $quote->breakdown->grossAmount,
            'qris' => [
                'name' => $qris->name,
                'merchant_name' => $qris->merchant_name,
                'image_url' => $qris->photoUrl(),
                'instructions' => $qris->instructions,
            ],
        ]);
    }

    public function studentBillPaymentProofs(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        $proofs = FinancePaymentAttempt::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('finance_bill_id', $billRecord->getKey())
            ->where('provider', FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS)
            ->latest('created_at')
            ->get();

        return $this->success($proofs->map(fn (FinancePaymentAttempt $attempt): array => $this->studentPaymentProofPayload($attempt))->all());
    }

    public function storeStudentBillPaymentProof(Request $request, string $bill): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        $data = $request->validate([
            'proof_file' => ['required', 'file', 'max:' . ImageStorage::MAX_SIZE_KB, 'mimetypes:image/jpeg,image/png,image/webp'],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $attempt = app(StudentBillQrisPaymentService::class)->submit(
            $user,
            $billRecord,
            $request->file('proof_file'),
            (string) $data['paid_at'],
            isset($data['amount']) ? (int) $data['amount'] : null,
            $data['reference'] ?? null,
            $data['notes'] ?? null,
        );

        return $this->success($this->studentPaymentProofPayload($attempt), 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi', 201);
    }

    /** @return array<string, mixed> */
    private function studentPaymentProofPayload(FinancePaymentAttempt $attempt): array
    {
        return [
            'id' => (string) $attempt->getKey(),
            'bill_id' => (string) $attempt->finance_bill_id,
            'status' => $attempt->status,
            'principal_amount' => $attempt->principalAmount(),
            'payer_fee_amount' => (int) $attempt->payer_fee_amount,
            'total_amount' => $attempt->grossAmount(),
            'paid_at' => $attempt->paid_at?->toIso8601String(),
            'reference' => $attempt->reference,
            'rejection_reason' => $attempt->rejection_reason,
            'submitted_at' => $attempt->created_at?->toIso8601String(),
            'reviewed_at' => $attempt->reviewed_at?->toIso8601String(),
        ];
    }

    public function studentBillsSummary(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $bills = $this->studentBillsQuery($student)->withSum('payments', 'amount_paid')->get(['id', 'amount_due', 'status']);
        $statusCounts = array_fill_keys(['issued', 'partially_paid', 'paid', 'overdue', 'cancelled'], 0);
        $totalAmount = 0.0;
        $totalPaid = 0.0;
        $totalOutstanding = 0.0;

        foreach ($bills as $bill) {
            $status = (string) $bill->status;
            if (array_key_exists($status, $statusCounts)) {
                $statusCounts[$status]++;
            }
            $amountDue = (float) $bill->amount_due;
            $paidAmount = (float) $bill->getAttribute('payments_sum_amount_paid');
            $totalAmount += $amountDue;
            $totalPaid += $paidAmount;
            if (in_array($status, ['issued', 'partially_paid', 'overdue'], true)) {
                $totalOutstanding += max($amountDue - $paidAmount, 0);
            }
        }

        return $this->success([
            'total_bills' => $bills->count(),
            'total_amount' => round($totalAmount, 2),
            'total_paid' => round($totalPaid, 2),
            'total_outstanding' => round($totalOutstanding, 2),
            'status_counts' => $statusCounts,
            'status_labels' => array_combine(
                array_keys($statusCounts),
                array_map(
                    fn (string $status): ?string => StudentValueLabel::status($status),
                    array_keys($statusCounts),
                ),
            ),
        ]);
    }

    public function studentBill(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = $this->studentBillsQuery($student)
            ->whereKey($bill)
            ->with(['student', 'billType', 'payments.paymentAttempt.paymentMethod', 'paymentAttempts.payment', 'paymentAttempts.financeBill', 'paymentAttempts.paymentMethod'])
            ->withSum('payments', 'amount_paid')
            ->first();

        if ($record === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        return $this->success($this->studentFinanceBillPayloads(collect([$record]), $request)[0]);
    }

    public function studentBillPaymentStatus(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)
            ->whereKey($bill)
            ->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        return $this->success(app(StudentBillPaymentStatus::class)->statusFor($billRecord));
    }

    public function startStudentBillPayment(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $request->validate([
            'payment_method' => ['required', 'string', Rule::in(['btn_va'])],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key');
        if (! is_string($idempotencyKey) || preg_match('/^[A-Za-z0-9._:-]{1,120}$/', $idempotencyKey) !== 1) {
            throw new ApiException(
                'IDEMPOTENCY_KEY_REQUIRED',
                'Header Idempotency-Key wajib diisi dengan 1 sampai 120 karakter berupa huruf, angka, titik, garis bawah, titik dua, atau tanda hubung.',
                422,
            );
        }

        $logContext = [
            'bill_id' => $bill,
            'student_id' => $student->getKey(),
            'tenant_id' => $student->tenant_id,
            'idempotency_key_hash' => hash('sha256', $idempotencyKey),
        ];
        Log::info('BTN student bill payment flow started.', $logContext);

        $billRecord = $this->studentBillsQuery($student)
            ->whereKey($bill)
            ->first();

        if ($billRecord === null) {
            Log::warning('BTN student bill payment stopped because bill was not found for student.', $logContext);

            throw $this->notFound('Tagihan tidak ditemukan');
        }

        Log::info('BTN student bill resolved.', $logContext + [
            'bill_status' => $billRecord->status,
            'amount_due' => (string) $billRecord->amount_due,
        ]);

        $clientIdempotencyKey = $idempotencyKey;
        $idempotencyKey = $this->studentBillPaymentIdempotencyKey($billRecord, $clientIdempotencyKey);
        $logContext['idempotency_key_hash'] = hash('sha256', $idempotencyKey);

        $priorOperation = BtnVaOperation::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($priorOperation?->operation === 'inquiry') {
            Log::info('BTN student bill payment is resuming a prior Inquiry operation.', $logContext + [
                'operation_id' => $priorOperation->getKey(),
                'operation_status' => $priorOperation->status->value,
            ]);
            $account = BtnVirtualAccount::query()
                ->where('tenant_id', $student->tenant_id)
                ->whereKey($priorOperation->btn_va_lifecycle_account_id)
                ->where('finance_bill_id', $billRecord->getKey())
                ->first();

            if (! $account instanceof BtnVirtualAccount) {
                throw new ApiException('PAYMENT_STATUS_REVIEW_REQUIRED', 'Data Inquiry Virtual Account tidak sesuai dengan tagihan yang diminta.', 409);
            }

            try {
                $operation = app(BtnVirtualAccountLifecycle::class)->refreshPaymentStatus($account, $idempotencyKey);
            } catch (BtnSnapException $exception) {
                Log::warning('BTN prior Inquiry reconciliation failed.', $logContext + [
                    'operation_id' => $priorOperation->getKey(),
                    'exception' => $exception::class,
                    'exception_message' => $exception->getMessage(),
                    'provider_http_status' => $exception->httpStatus,
                    'provider_response_code' => $exception->responseCode,
                ]);

                return $this->error(
                    'Pemeriksaan status pembayaran belum dapat diselesaikan. Silakan coba kembali beberapa saat lagi.',
                    'BTN_INQUIRY_VA_RECONCILIATION_REQUIRED',
                    409,
                    [
                        'payment_attempt_status' => FinancePaymentAttempt::query()
                            ->where('tenant_id', $student->tenant_id)
                            ->where('finance_bill_id', $billRecord->getKey())
                            ->latest('created_at')
                            ->value('status') ?? 'pending',
                        'inquiry_request_sent' => false,
                    ],
                );
            }

            return $this->studentBillBtnInquiryResponse($billRecord, $operation);
        }

        if ($priorOperation?->operation === 'status') {
            Log::info('BTN student bill payment is resuming a prior Status operation.', $logContext + [
                'operation_id' => $priorOperation->getKey(),
                'operation_status' => $priorOperation->status->value,
            ]);
            $account = BtnVirtualAccount::query()
                ->where('tenant_id', $student->tenant_id)
                ->whereKey($priorOperation->btn_va_lifecycle_account_id)
                ->where('finance_bill_id', $billRecord->getKey())
                ->first();

            if (! $account instanceof BtnVirtualAccount) {
                throw new ApiException('PAYMENT_STATUS_REVIEW_REQUIRED', 'Data status pembayaran tidak sesuai dengan tagihan yang diminta.', 409);
            }

            try {
                $operation = app(BtnVirtualAccountLifecycle::class)->checkPaymentStatus($account, $idempotencyKey);
            } catch (BtnStatusInquiryIdentifierUnavailable) {
                return $this->studentBillInquiryIdentifierUnavailableResponse($billRecord);
            }

            return $this->studentBillBtnStatusResponse($billRecord, $operation);
        }

        $previousActiveAccount = BtnVirtualAccount::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('status', 'active')
            ->where('finance_bill_id', '!=', $billRecord->getKey())
            ->whereHas('payerIdentity', fn (Builder $query): Builder => $query
                ->where('payer_type', 'student')
                ->where('payer_id', $student->getKey()))
            ->latest('updated_at')
            ->first();

        if ($previousActiveAccount instanceof BtnVirtualAccount) {
            $previousBill = FinanceBill::query()
                ->where('tenant_id', $student->tenant_id)
                ->whereKey($previousActiveAccount->finance_bill_id)
                ->first();
            $previousAttempt = $previousActiveAccount->finance_payment_attempt_id === null
                ? null
                : FinancePaymentAttempt::query()
                    ->where('tenant_id', $student->tenant_id)
                    ->where('finance_bill_id', $previousActiveAccount->finance_bill_id)
                    ->whereKey($previousActiveAccount->finance_payment_attempt_id)
                    ->first();
            $previousInvoiceIsPaid = $previousBill instanceof FinanceBill
                && $previousBill->status === 'paid'
                && $previousBill->payments()->exists()
                && $previousAttempt instanceof FinancePaymentAttempt
                && $previousAttempt->status === 'paid'
                && $previousAttempt->payment()->exists();

            Log::info('BTN previous active VA found for student.', $logContext + [
                'previous_bill_id' => $previousActiveAccount->finance_bill_id,
                'previous_va_id' => $previousActiveAccount->getKey(),
                'previous_va_status' => $previousActiveAccount->status->value,
                'previous_bill_status' => $previousBill?->status,
                'previous_attempt_id' => $previousAttempt?->getKey(),
                'previous_attempt_status' => $previousAttempt?->status,
                'previous_invoice_already_paid' => $previousInvoiceIsPaid,
            ]);

            if (! $previousInvoiceIsPaid) {
                $inquiryKey = $this->studentBillPreviousVaInquiryKey($idempotencyKey, $previousActiveAccount);

                try {
                    $previousInquiry = app(BtnVirtualAccountLifecycle::class)
                        ->refreshPaymentStatus($previousActiveAccount, $inquiryKey);
                } catch (BtnSnapException $exception) {
                    Log::warning('BTN previous VA Inquiry threw an exception.', $logContext + [
                        'previous_bill_id' => $previousActiveAccount->finance_bill_id,
                        'previous_va_id' => $previousActiveAccount->getKey(),
                        'exception' => $exception::class,
                        'exception_message' => $exception->getMessage(),
                        'provider_http_status' => $exception->httpStatus,
                        'provider_response_code' => $exception->responseCode,
                    ]);

                    return $this->error(
                        'Status tagihan sebelumnya belum dapat diverifikasi. Tagihan baru belum dapat diproses.',
                        'BTN_PREVIOUS_INVOICE_CHECK_FAILED',
                        409,
                        [
                            'blocking_invoice_id' => $previousActiveAccount->finance_bill_id,
                            'payment_attempt_status' => $previousAttempt?->refresh()->status,
                            'inquiry_request_sent' => false,
                        ],
                    );
                }

                $previousBill?->refresh();
                $previousAttempt?->refresh();
                $previousInvoiceIsPaid = $previousBill instanceof FinanceBill
                    && $previousBill->status === 'paid'
                    && $previousBill->payments()->exists()
                    && $previousAttempt?->status === 'paid';

                $previousProviderData = $previousInquiry->response_payload_encrypted['virtualAccountData'] ?? [];
                $previousAdditionalInfo = is_array($previousProviderData) ? ($previousProviderData['additionalInfo'] ?? null) : null;
                $previousPaidBill = is_array($previousProviderData)
                    ? ($previousProviderData['paidBill'] ?? (is_array($previousAdditionalInfo) ? ($previousAdditionalInfo['paidBill'] ?? null) : null))
                    : null;
                Log::info('BTN previous VA Inquiry completed.', $logContext + [
                    'previous_bill_id' => $previousActiveAccount->finance_bill_id,
                    'previous_va_id' => $previousActiveAccount->getKey(),
                    'inquiry_operation_id' => $previousInquiry->getKey(),
                    'inquiry_operation_status' => $previousInquiry->status->value,
                    'inquiry_response_code' => $previousInquiry->response_code,
                    'provider_paid_amount' => is_scalar($previousPaidBill) ? (string) $previousPaidBill : null,
                    'expected_amount' => (string) $previousActiveAccount->total_amount,
                    'updated_attempt_status' => $previousAttempt?->status,
                    'updated_bill_status' => $previousBill?->status,
                ]);

                if (! $previousInvoiceIsPaid) {
                    $previousPaidCents = is_string($previousPaidBill) ? BtnPaymentAmount::cents($previousPaidBill) : null;
                    $previousAmountCents = BtnPaymentAmount::cents((string) $previousActiveAccount->total_amount);
                    $isFullPayment = $previousInquiry->status === BtnVaOperationStatus::Succeeded
                        && $previousPaidCents !== null
                        && $previousAmountCents !== null
                        && $previousPaidCents === $previousAmountCents;
                    $isConfirmedUnpaid = $previousInquiry->status === BtnVaOperationStatus::Succeeded
                        && $previousPaidCents === 0
                        && $previousAmountCents !== null
                        && $previousAmountCents > 0;
                    $errorCode = $isFullPayment
                        ? 'BTN_PREVIOUS_INVOICE_RECONCILIATION_REQUIRED'
                        : ($isConfirmedUnpaid ? 'BTN_PREVIOUS_INVOICE_UNPAID' : 'BTN_PREVIOUS_INVOICE_STATUS_REVIEW_REQUIRED');
                    $message = match ($errorCode) {
                        'BTN_PREVIOUS_INVOICE_RECONCILIATION_REQUIRED' => 'Pembayaran pada tagihan sebelumnya terdeteksi, tetapi pencatatannya belum selesai. Tagihan baru belum dapat diproses.',
                        'BTN_PREVIOUS_INVOICE_UNPAID' => 'VA lama terkonfirmasi belum menerima pembayaran dan akan diperbarui untuk tagihan baru.',
                        default => 'Status tagihan sebelumnya belum dapat dipastikan. Tagihan baru belum dapat diproses.',
                    };

                    if ($isConfirmedUnpaid) {
                        Log::info('BTN previous VA is confirmed unpaid; continuing with Update VA for the new invoice.', $logContext + [
                            'previous_bill_id' => $previousActiveAccount->finance_bill_id,
                            'previous_va_id' => $previousActiveAccount->getKey(),
                            'target_bill_id' => $billRecord->getKey(),
                            'inquiry_operation_id' => $previousInquiry->getKey(),
                            'provider_paid_amount' => $previousPaidBill,
                            'expected_amount' => (string) $previousActiveAccount->total_amount,
                        ]);
                    } else {
                        Log::warning('BTN previous VA blocked checkout for new invoice.', $logContext + [
                            'blocking_bill_id' => $previousActiveAccount->finance_bill_id,
                            'error_code' => $errorCode,
                            'inquiry_operation_status' => $previousInquiry->status->value,
                            'inquiry_response_code' => $previousInquiry->response_code,
                            'provider_paid_amount' => is_scalar($previousPaidBill) ? (string) $previousPaidBill : null,
                            'expected_amount' => (string) $previousActiveAccount->total_amount,
                            'attempt_status' => $previousAttempt?->status,
                        ]);

                        return $this->error(
                            $message,
                            $errorCode,
                            409,
                            [
                                'blocking_invoice_id' => $previousActiveAccount->finance_bill_id,
                                'payment_attempt_status' => $previousAttempt?->status,
                                'provider_paid_amount' => $previousPaidBill,
                                'inquiry_operation_status' => $previousInquiry->status->value,
                                'inquiry_response_code' => $previousInquiry->response_code,
                            ],
                        );
                    }
                }
            }
        }

        $existingActiveAccount = BtnVirtualAccount::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('finance_bill_id', $billRecord->getKey())
            ->where('status', 'active')
            ->first();

        $attempt = null;

        try {
            $attempt = app(PrepareBtnStudentBillPaymentAttempt::class)->prepare(
                $billRecord,
                $idempotencyKey,
                $clientIdempotencyKey,
            );
            Log::info('BTN Finance payment attempt prepared.', $logContext + [
                'payment_attempt_id' => $attempt->getKey(),
                'attempt_status' => $attempt->status,
                'attempt_amount' => (string) $attempt->amount,
                'existing_va_id' => $existingActiveAccount?->getKey(),
            ]);
            app(BtnVirtualAccountLifecycle::class)->createStudentBill($billRecord, $idempotencyKey, $attempt);
        } catch (BtnSnapException $exception) {
            Log::error('BTN VA create or update flow failed.', $logContext + [
                'payment_attempt_id' => $attempt?->getKey(),
                'exception' => $exception::class,
                'exception_message' => $exception->getMessage(),
                'provider_http_status' => $exception->httpStatus,
                'provider_response_code' => $exception->responseCode,
            ]);
            if ($attempt instanceof FinancePaymentAttempt) {
                $operation = BtnVaOperation::query()
                    ->where('tenant_id', $student->tenant_id)
                    ->where('finance_bill_id', $billRecord->getKey())
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($operation === null || $operation->status === BtnVaOperationStatus::Rejected) {
                    FinancePaymentAttempt::query()
                        ->where('tenant_id', $student->tenant_id)
                        ->whereKey($attempt->getKey())
                        ->where('status', 'pending')
                        ->whereDoesntHave('payment')
                        ->update(['status' => 'failed']);
                }
            }

            throw new ApiException(
                'PAYMENT_NOT_AVAILABLE',
                'Pembayaran belum dapat diproses saat ini. Periksa status tagihan atau coba kembali beberapa saat lagi.',
                409,
            );
        }

        $paymentStatus = app(StudentBillPaymentStatus::class)->statusFor($billRecord->refresh());
        Log::info('BTN payment status after create or update flow.', $logContext + [
            'payment_attempt_id' => $attempt?->getKey(),
            'payment_status' => $paymentStatus['payment_status'],
            'payment_attempt_status' => $paymentStatus['payment_attempt_status'],
            'latest_operation' => $paymentStatus['latest_operation'],
            'latest_operation_status' => $paymentStatus['latest_operation_status'],
            'provider_response_code' => $paymentStatus['provider_response_code'],
        ]);
        if ($paymentStatus['payment_status'] === 'rejected') {
            $errorCode = match ($paymentStatus['latest_operation']) {
                'update' => 'BTN_UPDATE_REJECTED',
                'delete' => 'BTN_DELETE_REJECTED',
                default => 'BTN_CREATE_REJECTED',
            };

            return $this->error(
                'Permintaan Virtual Account belum dapat diproses oleh penyedia pembayaran.',
                $errorCode,
                502,
                [
                    'payment_status' => 'rejected',
                    'operation' => $paymentStatus['latest_operation'],
                    'provider_response_code' => $paymentStatus['provider_response_code'],
                    'provider_response_message' => $paymentStatus['provider_response_message'],
                    'retry_requires_new_idempotency_key' => true,
                ],
            );
        }

        if (in_array($paymentStatus['payment_status'], ['processing', 'unknown'], true)) {
            return $this->success($paymentStatus, 'Permintaan pembayaran sedang diproses. Silakan periksa kembali statusnya beberapa saat lagi.', 202);
        }

        if ($paymentStatus['payment_status'] !== 'active') {
            throw new ApiException('PAYMENT_STATUS_REVIEW_REQUIRED', 'Status pembayaran belum dapat dipastikan. Silakan periksa kembali sebelum melanjutkan.', 409);
        }

        $operationForKey = BtnVaOperation::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existingActiveAccount instanceof BtnVirtualAccount && $operationForKey === null) {
            try {
                $inquiryOperation = app(BtnVirtualAccountLifecycle::class)->refreshPaymentStatus($existingActiveAccount, $idempotencyKey);
            } catch (BtnStatusReconciliationRequired) {
                return $this->error(
                    'Pemeriksaan status pembayaran belum dapat diselesaikan. Silakan coba kembali beberapa saat lagi.',
                    'BTN_INQUIRY_VA_RECONCILIATION_REQUIRED',
                    409,
                    [
                        'payment_attempt_status' => $attempt?->refresh()->status ?? 'pending',
                        'inquiry_request_sent' => false,
                    ],
                );
            } catch (BtnSnapException) {
                $hasUnresolvedInquiry = BtnVaOperation::query()
                    ->where('tenant_id', $student->tenant_id)
                    ->where('btn_va_lifecycle_account_id', $existingActiveAccount->getKey())
                    ->where('operation', 'inquiry')
                    ->whereIn('status', [
                        BtnVaOperationStatus::Prepared,
                        BtnVaOperationStatus::Sending,
                        BtnVaOperationStatus::Unknown,
                    ])
                    ->exists();
                if ($hasUnresolvedInquiry) {
                    return $this->error(
                        'Pemeriksaan status pembayaran belum dapat diselesaikan. Silakan coba kembali beberapa saat lagi.',
                        'BTN_INQUIRY_VA_RECONCILIATION_REQUIRED',
                        409,
                        [
                            'payment_attempt_status' => $attempt?->refresh()->status ?? 'pending',
                            'inquiry_request_sent' => false,
                        ],
                    );
                }

                return $this->error(
                    'Status pembayaran belum dapat diperiksa saat ini. Pembayaran tetap menunggu konfirmasi.',
                    'BTN_INQUIRY_VA_CHECK_FAILED',
                    502,
                    ['payment_attempt_status' => $attempt?->refresh()->status ?? 'pending'],
                );
            }

            return $this->studentBillBtnInquiryResponse($billRecord, $inquiryOperation);
        }

        return $this->success($paymentStatus, 'Virtual Account berhasil disiapkan.');
    }

    private function studentBillBtnStatusResponse(FinanceBill $bill, BtnVaOperation $operation): JsonResponse
    {
        $paymentStatus = app(StudentBillPaymentStatus::class)->statusFor($bill->refresh());
        $providerData = $operation->response_payload_encrypted['virtualAccountData'] ?? [];
        $flag = is_array($providerData) && is_string($providerData['paymentFlagStatus'] ?? null)
            ? $providerData['paymentFlagStatus']
            : null;
        $reason = is_array($providerData) && is_array($providerData['paymentFlagReason'] ?? null)
            ? $providerData['paymentFlagReason']
            : null;
        $providerPaymentStatus = $paymentStatus['payment_attempt_status'] === 'paid'
            ? 'paid'
            : ($flag === '01' ? 'pending' : ($operation->status === BtnVaOperationStatus::Succeeded ? 'review_required' : 'unknown'));

        return $this->success([
            ...$paymentStatus,
            'provider_payment_status' => $providerPaymentStatus,
            'provider_payment_flag' => $flag,
            'provider_payment_reason' => $reason,
            'provider_paid_amount' => is_array($providerData) ? ($providerData['paidAmount'] ?? null) : null,
            'provider_total_amount' => is_array($providerData) ? ($providerData['totalAmount'] ?? null) : null,
            'status_operation_status' => $operation->status->value,
            'status_response_code' => $operation->response_code,
            'status_response_message' => $operation->response_message,
        ], 'Status pembayaran berhasil diperiksa.');
    }

    private function studentBillBtnInquiryResponse(FinanceBill $bill, BtnVaOperation $operation): JsonResponse
    {
        $paymentStatus = app(StudentBillPaymentStatus::class)->statusFor($bill->refresh());
        $providerData = $operation->response_payload_encrypted['virtualAccountData'] ?? [];
        $inquirySucceeded = $operation->status === BtnVaOperationStatus::Succeeded;
        $additionalInfo = is_array($providerData) ? ($providerData['additionalInfo'] ?? null) : null;
        $paidBill = $inquirySucceeded && is_array($providerData)
            ? ($providerData['paidBill'] ?? (is_array($additionalInfo) ? ($additionalInfo['paidBill'] ?? null) : null))
            : null;
        $totalAmount = $inquirySucceeded && is_array($providerData) ? ($providerData['totalAmount'] ?? null) : null;
        $paidCents = is_string($paidBill) ? BtnPaymentAmount::cents($paidBill) : null;
        $providerPaymentStatus = $paymentStatus['payment_attempt_status'] === 'paid'
            ? 'paid'
            : ($inquirySucceeded && $paidCents === 0
                ? 'pending'
                : 'review_required');

        $message = $operation->status === BtnVaOperationStatus::Rejected
            ? 'Pemeriksaan status pembayaran belum berhasil. Status pembayaran belum dapat dipastikan.'
            : 'Pemeriksaan status pembayaran berhasil.';

        return $this->success([
            ...$paymentStatus,
            'provider_payment_status' => $providerPaymentStatus,
            'provider_paid_amount' => $paidBill,
            'provider_total_amount' => $totalAmount,
            'inquiry_operation_status' => $operation->status->value,
            'inquiry_response_code' => $operation->response_code,
            'inquiry_response_message' => $operation->response_message,
        ], $message);
    }

    private function studentBillInquiryIdentifierUnavailableResponse(FinanceBill $bill): JsonResponse
    {
        $paymentStatus = app(StudentBillPaymentStatus::class)->statusFor($bill->refresh());

        return $this->error(
            'Status pembayaran belum dapat diperiksa karena referensi transaksi belum tersedia. Pembayaran tetap menunggu konfirmasi.',
            'BTN_INQUIRY_IDENTIFIER_UNAVAILABLE',
            409,
            [
                'payment_status' => $paymentStatus['payment_status'],
                'payment_attempt_status' => $paymentStatus['payment_attempt_status'],
                'status_request_sent' => false,
            ],
        );
    }

    private function studentBillPreviousVaInquiryKey(string $idempotencyKey, BtnVirtualAccount $account): string
    {
        return 'prior-va-inquiry:' . hash('sha256', $idempotencyKey . '|' . $account->getKey());
    }

    private function studentBillPaymentIdempotencyKey(FinanceBill $bill, string $clientIdempotencyKey): string
    {
        $legacyOperation = BtnVaOperation::query()
            ->where('tenant_id', $bill->tenant_id)
            ->where('idempotency_key', $clientIdempotencyKey)
            ->first();

        if ($legacyOperation !== null
            && (string) $legacyOperation->finance_bill_id === (string) $bill->getKey()) {
            return $clientIdempotencyKey;
        }

        return 'student-bill:' . $bill->getKey() . ':' . hash('sha256', $clientIdempotencyKey);
    }

    public function studentBillPayments(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        $query = FinancePayment::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('finance_bill_id', $billRecord->id)
            ->with(['paymentAttempt.paymentMethod', 'financeBill'])
            ->latest('paid_at');

        return $this->financePaymentsResponse($query, $request);
    }

    public function studentPaymentHistory(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = FinancePayment::query()
            ->where('tenant_id', $student->tenant_id)
            ->whereHas('financeBill', fn (Builder $billQuery): Builder => $billQuery->where('student_id', $student->id))
            ->with(['paymentAttempt.paymentMethod', 'financeBill'])
            ->latest('paid_at');

        return $this->financePaymentsResponse($query, $request);
    }

    public function studentBillReceipt(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        if ($billRecord->status !== 'paid') {
            throw new ApiException('RECEIPT_NOT_AVAILABLE', 'Kwitansi tersedia setelah tagihan lunas', 422);
        }

        $receiptService = app(FinanceBillReceiptService::class);
        $receipt = app(FinanceBillReceiptPdfService::class)->issue($billRecord);

        return $this->success([
            'invoice_number' => $receiptService->invoiceNumber($billRecord),
            'receipt_number' => $receipt->receipt_number,
            'issued_at' => $receipt->issued_at?->toIso8601String(),
            'bill' => (new FinanceBillResource($billRecord->loadSum('payments', 'amount_paid')))->resolve($request),
            'amounts' => $receiptService->paidAmounts($billRecord),
            'logo_url' => $receiptService->viewData($billRecord, $receipt)['logoUrl'],
            'receipt_url' => route('api.student.bills.receipt.pdf', ['bill' => $billRecord->id]),
            'download_url' => route('api.student.bills.receipt.pdf', ['bill' => $billRecord->id]),
            'download_format' => 'pdf',
            'download_note' => 'Kwitansi diterbitkan sekali saat tagihan lunas dan isinya tidak berubah.',
        ]);
    }

    public function downloadStudentBillReceipt(Request $request, string $bill): Response
    {
        [, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        if ($billRecord->status !== 'paid') {
            throw new ApiException('RECEIPT_NOT_AVAILABLE', 'Kwitansi tersedia setelah tagihan lunas', 422);
        }

        return app(FinanceBillReceiptPdfService::class)->download($billRecord);
    }

    public function storeBillPaymentAttempt(Request $request, string $bill): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => [
                'required',
                'uuid',
                Rule::exists('payment_methods', 'id')
                    ->where('tenant_id', $student->tenant_id)
                    ->where('is_active', true),
            ],
        ]);
        $attempt = app(CreateFinancePaymentAttempt::class)($user, $billRecord, $data);
        $attempt->load(['financeBill', 'paymentMethod']);

        return $this->success((new FinancePaymentAttemptResource($attempt))->resolve($request), 'Permintaan pembayaran berhasil dibuat', 201);
    }

    /** @return Builder<FinanceBill> */
    protected function studentBillsQuery(Student $student): Builder
    {
        return FinanceBill::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('student_id', $student->id)
            ->whereIn('status', ['issued', 'partially_paid', 'paid', 'overdue', 'cancelled']);
    }

    /**
     * @param  Collection<int, FinanceBill>  $bills
     * @return array<int, array<string, mixed>>
     */
    private function studentFinanceBillPayloads(Collection $bills, Request $request): array
    {
        $payloads = FinanceBillResource::collection($bills)->resolve($request);
        $paymentStatuses = app(StudentBillPaymentStatus::class)->summaries($bills);

        foreach ($bills->values() as $index => $bill) {
            $payloads[$index]['billing_cycle'] = $bill->billType?->billing_cycle;
            $payloads[$index] = [...$payloads[$index], ...$paymentStatuses[(string) $bill->getKey()]];
        }

        return $payloads;
    }

    /** @param Builder<FinancePayment> $query */
    protected function financePaymentsResponse(Builder $query, Request $request): JsonResponse
    {
        if ($request->filled('per_page') || $request->filled('page')) {
            $paginator = $query->paginate(min((int) $request->input('per_page', 15), 100));

            return $this->success(
                FinancePaymentResource::collection($paginator)->resolve($request),
                'Berhasil',
                200,
                ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
                ['first' => $paginator->url(1), 'last' => $paginator->url($paginator->lastPage()), 'prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl()],
            );
        }

        return $this->success(FinancePaymentResource::collection($query->get())->resolve($request));
    }
}
