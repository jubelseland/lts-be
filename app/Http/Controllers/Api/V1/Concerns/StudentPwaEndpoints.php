<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Actions\Attendance\ScanStudentAttendanceQr;
use App\Actions\Finance\CreateFinancePaymentAttempt;
use App\Exceptions\ApiException;
use App\Http\Resources\FinanceBillResource;
use App\Http\Resources\FinancePaymentAttemptResource;
use App\Http\Resources\FinancePaymentResource;
use App\Http\Resources\SquadResource;
use App\Http\Resources\StudentTeamMemberResource;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\Injury;
use App\Models\PlayerAchievement;
use App\Models\PlayerReport;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentDocument;
use App\Models\StudentLeaveRequest;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TrainingSession;
use App\Services\AttendanceSummaryService;
use App\Services\FinanceBillReceiptService;
use App\Services\InjuryService;
use App\Services\LeaveSubmissionService;
use App\Services\StudentDocumentService;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use App\Support\StudentValueLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
        [, $student] = $this->studentActor($request);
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

        return $this->success(StudentValueLabel::payload($this->localizeAttendanceTimestamps($entry->toArray(), $user)), 'Absensi berhasil dicatat', 201);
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
        ]);

        return $this->success(app(AttendanceSummaryService::class)->student(
            $user,
            $student,
            $filters['from'] ?? null,
            $filters['until'] ?? null,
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
                FinanceBillResource::collection($paginator)->resolve($request),
                'Berhasil',
                200,
                ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
                ['first' => $paginator->url(1), 'last' => $paginator->url($paginator->lastPage()), 'prev' => $paginator->previousPageUrl(), 'next' => $paginator->nextPageUrl()],
            );
        }

        return $this->success(FinanceBillResource::collection($query->get())->resolve($request));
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
            $paidAmount = (float) $bill->payments_sum_amount_paid;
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
        ]);
    }

    public function studentBill(Request $request, string $bill): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $record = $this->studentBillsQuery($student)
            ->whereKey($bill)
            ->with(['student', 'billType', 'payments.paymentAttempt', 'paymentAttempts.payment'])
            ->withSum('payments', 'amount_paid')
            ->first();

        if ($record === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        return $this->success((new FinanceBillResource($record))->resolve($request));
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
            ->with('paymentAttempt')
            ->latest('paid_at');

        return $this->financePaymentsResponse($query, $request);
    }

    public function studentPaymentHistory(Request $request): JsonResponse
    {
        [, $student] = $this->studentActor($request);
        $query = FinancePayment::query()
            ->where('tenant_id', $student->tenant_id)
            ->whereHas('financeBill', fn (Builder $billQuery): Builder => $billQuery->where('student_id', $student->id))
            ->with(['paymentAttempt', 'financeBill'])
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

        return $this->success([
            'receipt_number' => app(FinanceBillReceiptService::class)->receiptNumber($billRecord),
            'bill' => (new FinanceBillResource($billRecord->loadSum('payments', 'amount_paid')))->resolve($request),
            'receipt_url' => route('api.student.bills.receipt', ['bill' => $billRecord->id]),
            'download_url' => route('api.student.bills.receipt.download', ['bill' => $billRecord->id]),
            'download_format' => 'html',
            'download_note' => 'File HTML siap cetak ke PDF dari browser.',
        ]);
    }

    public function downloadStudentBillReceipt(Request $request, string $bill): Response
    {
        [$user, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        if ($billRecord->status !== 'paid') {
            throw new ApiException('RECEIPT_NOT_AVAILABLE', 'Kwitansi tersedia setelah tagihan lunas', 422);
        }

        $html = view('finance.bills.receipt', app(FinanceBillReceiptService::class)->viewData($billRecord, $user))->render();

        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('Content-Disposition', 'attachment; filename="kwitansi-' . app(FinanceBillReceiptService::class)->receiptNumber($billRecord) . '.html"');
    }

    public function storeBillPaymentAttempt(Request $request, string $bill): JsonResponse
    {
        [$user, $student] = $this->studentActor($request);
        $billRecord = $this->studentBillsQuery($student)->whereKey($bill)->first();

        if ($billRecord === null) {
            throw $this->notFound('Tagihan tidak ditemukan');
        }

        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0'], 'channel' => ['required', 'string', 'max:30'], 'idempotency_key' => ['required', 'string', 'max:120']]);
        $attempt = app(CreateFinancePaymentAttempt::class)($user, $billRecord, $data);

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
