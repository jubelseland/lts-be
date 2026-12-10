<?php

namespace App\Queries;

use App\Models\Announcement;
use App\Models\CoachAttendanceEntry;
use App\Models\EmployeeAttendanceEntry;
use App\Models\EmployeeLeaveRequest;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\MarketplaceOrder;
use App\Models\Notification;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Services\PublicStudentRegistrationQuota;
use App\Support\TenantTimezone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class TenantDashboardQuery
{
    /**
     * @return array{range: string, rangeLabel: string, periodLabel: string, metrics: list<array{label: string, value: string, description: string, color: string}>, attendance: array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>}, officialAttendance: array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>}, coachAttendance: array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>}, sessionAnalytics: array{total: int, trend: list<array{label: string, total: int}>, statuses: list<array{label: string, value: int, color: string}>}, finance: array{outstanding: string, outstandingCount: string, overdueCount: string, payments: string}, schedule: list<array{date: string, time: string, group: string, coach: string, field: string, status: string}>, scheduleDate: string, attention: list<array{type: string, label: string, count: string, description: string, color: string}>, activities: list<array{title: string, detail: string, time: string, color: string}>}
     */
    public function for(User $user, string $range = 'month'): array
    {
        $range = $this->normalizeRange($range);
        $tenantId = $user->tenant_id;

        if ($tenantId === null) {
            return $this->emptyState($range);
        }

        $today = TenantTimezone::todayForUser($user);
        [$startDate, $endDate, $rangeLabel, $periodLabel] = $this->dateWindow($tenantId, $range, $today);
        $tenant = Tenant::query()->with('cmsProfile')->find($tenantId);
        $registrationQuota = $tenant instanceof Tenant
            ? app(PublicStudentRegistrationQuota::class)->summarize($tenant, $tenant->cmsProfile)
            : ['total' => null, 'applicants' => 0, 'remaining' => null, 'is_full' => false];
        $upcomingSessions = TrainingSession::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('session_date', '>=', $today->toDateString())
            ->whereDate('session_date', '<=', $today->copy()->addDays(6)->toDateString())
            ->where('status', '!=', TrainingSession::STATUS_CANCELLED)
            ->select([
                'id',
                'squad_id',
                'coach_profile_id',
                'session_date',
                'start_time',
                'end_time',
                'location',
                'status',
            ])
            ->with([
                'squad:id,name',
                'coachProfile:id,employee_id',
                'coachProfile.employee:id,full_name',
            ])
            ->orderBy('session_date')
            ->orderBy('start_time')
            ->limit(10)
            ->get();

        $attendance = $this->attendanceSummary($tenantId, $startDate, $endDate, $range);
        $officialAttendance = $this->officialAttendanceSummary($tenantId, $startDate, $endDate, $range);
        $coachAttendance = $this->coachAttendanceSummary($tenantId, $startDate, $endDate, $range);
        $sessionAnalytics = $this->sessionAnalytics($tenantId, $startDate, $endDate, $range);
        $outstandingBills = FinanceBill::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->withSum('payments', 'amount_paid')
            ->get(['id', 'status', 'amount_due', 'due_date']);
        $outstandingAmount = $outstandingBills->sum(fn (FinanceBill $bill): float => max((float) $bill->amount_due - (float) ($bill->payments_sum_amount_paid ?? 0), 0));
        $outstandingCount = $outstandingBills->count();
        $overdueCount = $outstandingBills->filter(fn (FinanceBill $bill): bool => $bill->status === 'overdue'
            || ($bill->due_date !== null && $bill->due_date->toDateString() < $today->toDateString()))->count();
        $payments = FinancePayment::query()
            ->where('tenant_id', $tenantId)
            ->whereBetween('paid_at', [
                $startDate->copy()->startOfDay()->utc(),
                $endDate->copy()->endOfDay()->utc(),
            ])
            ->sum('amount_paid');
        $activeStudents = Student::query()
            ->where('tenant_id', $tenantId)
            ->where('registration_status', 'accepted')
            ->where('player_status', 'active')
            ->count();
        $activeSquads = Squad::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->count();
        $sessionCount = $sessionAnalytics['total'];
        $pendingRegistrationCount = Student::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('registration_status', ['submitted', 'under_review', 'waitlisted'])
            ->count();
        $pendingStudentLeaveCount = StudentLeaveRequest::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['submitted', 'coach_approved'])
            ->count();
        $pendingEmployeeLeaveCount = EmployeeLeaveRequest::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'submitted')
            ->count();
        $pendingAttendanceCount = TrainingSession::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('session_date', '>=', $today->copy()->subDays(7)->toDateString())
            ->whereDate('session_date', '<=', $today->copy()->subDay()->toDateString())
            ->where('status', TrainingSession::STATUS_COMPLETED)
            ->whereDoesntHave('studentAttendanceEntries')
            ->count();

        return [
            'range' => $range,
            'rangeLabel' => $rangeLabel,
            'periodLabel' => $periodLabel,
            'registrationQuota' => $registrationQuota,
            'metrics' => [
                ['label' => 'Siswa aktif', 'value' => number_format($activeStudents, 0, ',', '.'), 'description' => 'Peserta yang aktif mengikuti program', 'color' => 'primary'],
                ['label' => 'Tim aktif', 'value' => number_format($activeSquads, 0, ',', '.'), 'description' => 'Tim yang sedang berjalan', 'color' => 'info'],
                ['label' => 'Tingkat kehadiran siswa', 'value' => $attendance['rate'], 'description' => sprintf('%d catatan absensi siswa pada %s', $attendance['total'], $rangeLabel), 'color' => $attendance['total'] === 0 ? 'info' : (($attendance['present'] + $attendance['late']) / $attendance['total'] >= 0.75 ? 'success' : 'warning')],
                ['label' => 'Tingkat kehadiran official', 'value' => $officialAttendance['rate'], 'description' => sprintf('%d catatan absensi official pada %s', $officialAttendance['total'], $rangeLabel), 'color' => $officialAttendance['total'] === 0 ? 'info' : (($officialAttendance['present'] + $officialAttendance['late']) / $officialAttendance['total'] >= 0.75 ? 'success' : 'warning')],
                ['label' => 'Tingkat kehadiran pelatih', 'value' => $coachAttendance['rate'], 'description' => sprintf('%d catatan absensi pelatih pada %s', $coachAttendance['total'], $rangeLabel), 'color' => $coachAttendance['total'] === 0 ? 'info' : (($coachAttendance['present'] + $coachAttendance['late']) / $coachAttendance['total'] >= 0.75 ? 'success' : 'warning')],
                ['label' => 'Sesi latihan', 'value' => number_format($sessionCount, 0, ',', '.'), 'description' => sprintf('Sesi aktif pada %s', $rangeLabel), 'color' => $sessionCount === 0 ? 'info' : 'success'],
            ],
            'attendance' => $attendance,
            'officialAttendance' => $officialAttendance,
            'coachAttendance' => $coachAttendance,
            'sessionAnalytics' => $sessionAnalytics,
            'finance' => [
                'outstanding' => $this->formatRupiah($outstandingAmount),
                'outstandingCount' => number_format($outstandingCount, 0, ',', '.'),
                'overdueCount' => number_format($overdueCount, 0, ',', '.'),
                'payments' => $this->formatRupiah((float) $payments),
            ],
            'schedule' => $upcomingSessions->map(fn (TrainingSession $session): array => [
                'date' => $session->session_date?->toDateString() === $today->toDateString() ? 'Hari ini' : ($session->session_date?->translatedFormat('D, d M') ?? '-'),
                'time' => $this->formatTimeRange($session),
                'group' => $session->squad?->name ?? 'Tim belum ditentukan',
                'coach' => $session->coachProfile?->employee?->full_name ?? 'Belum ditentukan',
                'field' => $session->location ?: 'Belum ditentukan',
                'status' => $session->status === TrainingSession::STATUS_COMPLETED ? 'Selesai' : 'Terjadwal',
            ])->values()->all(),
            'scheduleDate' => $today->translatedFormat('d M Y'),
            'attention' => [
                ['type' => 'registrations', 'label' => 'Pendaftaran siswa', 'count' => number_format($pendingRegistrationCount, 0, ',', '.'), 'description' => 'Menunggu review penerimaan', 'color' => $pendingRegistrationCount > 0 ? 'warning' : 'success'],
                ['type' => 'student_leaves', 'label' => 'Izin siswa', 'count' => number_format($pendingStudentLeaveCount, 0, ',', '.'), 'description' => 'Menunggu persetujuan', 'color' => $pendingStudentLeaveCount > 0 ? 'warning' : 'success'],
                ['type' => 'employee_leaves', 'label' => 'Izin Official/pelatih', 'count' => number_format($pendingEmployeeLeaveCount, 0, ',', '.'), 'description' => 'Menunggu review admin', 'color' => $pendingEmployeeLeaveCount > 0 ? 'warning' : 'success'],
                ['type' => 'attendance', 'label' => 'Absensi sesi tertunda', 'count' => number_format($pendingAttendanceCount, 0, ',', '.'), 'description' => 'Sesi selesai tanpa catatan absensi siswa', 'color' => $pendingAttendanceCount > 0 ? 'warning' : 'success'],
                ['type' => 'bills', 'label' => 'Tagihan melewati jatuh tempo', 'count' => number_format($overdueCount, 0, ',', '.'), 'description' => 'Perlu ditindaklanjuti oleh keuangan', 'color' => $overdueCount > 0 ? 'danger' : 'success'],
            ],
            'activities' => $this->dashboardActivities($user, $tenantId),
        ];
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string, 3: string} */
    private function dateWindow(string $tenantId, string $range, Carbon $today): array
    {
        if ($range === '7d') {
            return [$today->copy()->subDays(6), $today->copy(), '7 hari terakhir', 'Rentang 7 hari'];
        }

        if ($range === 'period') {
            $period = TrainingPeriod::query()
                ->where('tenant_id', $tenantId)
                ->whereDate('start_date', '<=', $today)
                ->whereDate('end_date', '>=', $today)
                ->orderByDesc('start_date')
                ->first();

            $periodStart = $period?->start_date?->toDateString();

            return [
                $periodStart === null ? $today->copy()->subMonths(3) : Carbon::parse($periodStart, $today->getTimezone()),
                $today->copy(),
                'periode akademik',
                $period?->name ?? '4 bulan berjalan',
            ];
        }

        return [$today->copy()->startOfMonth(), $today->copy(), 'bulan ini', 'Bulan berjalan'];
    }

    /** @return array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>} */
    private function attendanceSummary(string $tenantId, Carbon $startDate, Carbon $endDate, string $range): array
    {
        $entries = StudentAttendanceEntry::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('trainingSession', fn (Builder $query): Builder => $query
                ->whereDate('session_date', '>=', $startDate->toDateString())
                ->whereDate('session_date', '<=', $endDate->toDateString())
                ->where('status', '!=', TrainingSession::STATUS_CANCELLED))
            ->with('trainingSession:id,session_date')
            ->get(['training_session_id', 'status']);
        $total = $entries->count();
        $present = $entries->where('status', 'hadir')->count();
        $late = $entries->where('status', 'terlambat')->count();
        $absent = $entries->whereIn('status', ['izin', 'sakit', 'alpa'])->count();
        $rate = $total > 0 ? round((($present + $late) / $total) * 100, 1) : 0;
        $stepDays = $range === 'period' ? 7 : 1;
        $trend = [];
        $cursor = $startDate->copy()->startOfDay();

        while ($cursor->lte($endDate)) {
            $bucketEnd = $cursor->copy()->addDays($stepDays - 1)->endOfDay()->min($endDate->copy()->endOfDay());
            $bucketEntries = $entries->filter(function (StudentAttendanceEntry $entry) use ($cursor, $bucketEnd): bool {
                $sessionDate = $entry->trainingSession?->session_date?->toDateString();

                return $sessionDate !== null
                    && $sessionDate >= $cursor->toDateString()
                    && $sessionDate <= $bucketEnd->toDateString();
            });
            $bucketTotal = $bucketEntries->count();
            $bucketPresent = $bucketEntries->where('status', 'hadir')->count();
            $bucketLate = $bucketEntries->where('status', 'terlambat')->count();
            $bucketAbsent = $bucketEntries->whereIn('status', ['izin', 'sakit', 'alpa'])->count();
            $bucketRate = $bucketTotal > 0 ? round((($bucketPresent + $bucketLate) / $bucketTotal) * 100, 1) : 0;

            $trend[] = [
                'label' => $stepDays === 1 ? $cursor->translatedFormat('d M') : $cursor->translatedFormat('d M') . '-' . $bucketEnd->translatedFormat('d M'),
                'total' => $bucketTotal,
                'present' => $bucketPresent,
                'late' => $bucketLate,
                'absent' => $bucketAbsent,
                'rate' => $bucketTotal > 0 ? number_format($bucketRate, 1, ',', '.') . '%' : '—',
            ];
            $cursor = $bucketEnd->copy()->addDay()->startOfDay();
        }

        return [
            'rate' => $total > 0 ? number_format($rate, 1, ',', '.') . '%' : '—',
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'trend' => $trend,
        ];
    }

    /** @return array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>} */
    private function officialAttendanceSummary(string $tenantId, Carbon $startDate, Carbon $endDate, string $range): array
    {
        $entries = EmployeeAttendanceEntry::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('attendance_date', '>=', $startDate->toDateString())
            ->whereDate('attendance_date', '<=', $endDate->toDateString())
            ->get(['attendance_date', 'status']);

        return $this->personnelAttendanceSummary($entries, fn (EmployeeAttendanceEntry $entry): ?string => $entry->attendance_date?->toDateString(), $startDate, $endDate, $range);
    }

    /** @return array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>} */
    private function coachAttendanceSummary(string $tenantId, Carbon $startDate, Carbon $endDate, string $range): array
    {
        $entries = CoachAttendanceEntry::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('trainingSession', fn (Builder $query): Builder => $query
                ->whereDate('session_date', '>=', $startDate->toDateString())
                ->whereDate('session_date', '<=', $endDate->toDateString())
                ->where('status', '!=', TrainingSession::STATUS_CANCELLED))
            ->with('trainingSession:id,session_date')
            ->get(['training_session_id', 'status']);

        return $this->personnelAttendanceSummary($entries, fn (CoachAttendanceEntry $entry): ?string => $entry->trainingSession?->session_date?->toDateString(), $startDate, $endDate, $range);
    }

    /**
     * @param  Collection<int, EmployeeAttendanceEntry|CoachAttendanceEntry>  $entries
     * @param  callable(EmployeeAttendanceEntry|CoachAttendanceEntry): ?string  $dateResolver
     * @return array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>}
     */
    private function personnelAttendanceSummary(Collection $entries, callable $dateResolver, Carbon $startDate, Carbon $endDate, string $range): array
    {
        $total = $entries->count();
        $present = $entries->where('status', 'present')->count();
        $late = $entries->where('status', 'late')->count();
        $absent = $entries->whereIn('status', ['absent', 'excused'])->count();
        $rate = $total > 0 ? (($present + $late) / $total) * 100 : 0;
        $stepDays = $range === 'period' ? 7 : 1;
        $trend = [];
        $cursor = $startDate->copy()->startOfDay();

        while ($cursor->lte($endDate)) {
            $bucketEnd = $cursor->copy()->addDays($stepDays - 1)->endOfDay()->min($endDate->copy()->endOfDay());
            $bucketEntries = $entries->filter(function (EmployeeAttendanceEntry | CoachAttendanceEntry $entry) use ($dateResolver, $cursor, $bucketEnd): bool {
                $entryDate = $dateResolver($entry);

                return $entryDate !== null
                    && $entryDate >= $cursor->toDateString()
                    && $entryDate <= $bucketEnd->toDateString();
            });
            $bucketTotal = $bucketEntries->count();
            $bucketPresent = $bucketEntries->where('status', 'present')->count();
            $bucketLate = $bucketEntries->where('status', 'late')->count();
            $bucketAbsent = $bucketEntries->whereIn('status', ['absent', 'excused'])->count();
            $bucketRate = $bucketTotal > 0 ? (($bucketPresent + $bucketLate) / $bucketTotal) * 100 : 0;

            $trend[] = [
                'label' => $stepDays === 1 ? $cursor->translatedFormat('d M') : $cursor->translatedFormat('d M') . '-' . $bucketEnd->translatedFormat('d M'),
                'total' => $bucketTotal,
                'present' => $bucketPresent,
                'late' => $bucketLate,
                'absent' => $bucketAbsent,
                'rate' => $bucketTotal > 0 ? number_format($bucketRate, 1, ',', '.') . '%' : '—',
            ];
            $cursor = $bucketEnd->copy()->addDay()->startOfDay();
        }

        return [
            'rate' => $total > 0 ? number_format($rate, 1, ',', '.') . '%' : '—',
            'total' => $total,
            'present' => $present,
            'late' => $late,
            'absent' => $absent,
            'trend' => $trend,
        ];
    }

    /** @return array{total: int, trend: list<array{label: string, total: int}>, statuses: list<array{label: string, value: int, color: string}>} */
    private function sessionAnalytics(string $tenantId, Carbon $startDate, Carbon $endDate, string $range): array
    {
        $sessions = TrainingSession::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('session_date', '>=', $startDate->toDateString())
            ->whereDate('session_date', '<=', $endDate->toDateString())
            ->get(['session_date', 'status']);
        $stepDays = $range === 'period' ? 7 : 1;
        $trend = [];
        $cursor = $startDate->copy()->startOfDay();

        while ($cursor->lte($endDate)) {
            $bucketEnd = $cursor->copy()->addDays($stepDays - 1)->endOfDay()->min($endDate->copy()->endOfDay());
            $bucketSessions = $sessions->filter(function (TrainingSession $session) use ($cursor, $bucketEnd): bool {
                $sessionDate = $session->session_date?->toDateString();

                return $sessionDate !== null
                    && $sessionDate >= $cursor->toDateString()
                    && $sessionDate <= $bucketEnd->toDateString();
            });

            $trend[] = [
                'label' => $stepDays === 1 ? $cursor->translatedFormat('d M') : $cursor->translatedFormat('d M') . '-' . $bucketEnd->translatedFormat('d M'),
                'total' => $bucketSessions->where('status', '!=', TrainingSession::STATUS_CANCELLED)->count(),
            ];
            $cursor = $bucketEnd->copy()->addDay()->startOfDay();
        }

        $statusDefinitions = [
            [TrainingSession::STATUS_COMPLETED, 'Selesai', '#22c55e'],
            [TrainingSession::STATUS_SCHEDULED, 'Terjadwal', '#2563eb'],
            [TrainingSession::STATUS_CANCELLED, 'Dibatalkan', '#cbd5e1'],
        ];

        return [
            'total' => $sessions->where('status', '!=', TrainingSession::STATUS_CANCELLED)->count(),
            'trend' => $trend,
            'statuses' => collect($statusDefinitions)->map(fn (array $definition): array => [
                'label' => $definition[1],
                'value' => $sessions->where('status', $definition[0])->count(),
                'color' => $definition[2],
            ])->all(),
        ];
    }

    private function formatRupiah(float $amount): string
    {
        return 'Rp' . number_format($amount, 0, ',', '.');
    }

    private function formatTimeRange(TrainingSession $session): string
    {
        return sprintf('%s-%s', Carbon::parse($session->start_time)->format('H:i'), Carbon::parse($session->end_time)->format('H:i'));
    }

    /** @return list<array{title: string, detail: string, time: string, color: string}> */
    private function dashboardActivities(User $user, string $tenantId): array
    {
        $notificationActivities = $this->notificationActivities($user);

        if (count($notificationActivities) >= 6) {
            return $notificationActivities;
        }

        return collect($notificationActivities)
            ->merge($this->recentActivities($tenantId))
            ->unique(fn (array $activity): string => $activity['title'] . '|' . $activity['detail'])
            ->take(6)
            ->values()
            ->all();
    }

    /** @return list<array{title: string, detail: string, time: string, color: string}> */
    private function notificationActivities(User $user): array
    {
        return Notification::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('user_id', $user->id)
            ->latest('created_at')
            ->latest('id')
            ->limit(30)
            ->get(['id', 'type', 'source_id', 'data', 'title', 'message', 'created_at'])
            ->unique(fn (Notification $notification): string => implode('|', [
                $notification->type,
                (string) $notification->source_id,
                is_array($notification->data) ? (string) json_encode($notification->data) : '',
            ]))
            ->take(6)
            ->map(fn (Notification $notification): array => [
                'title' => $this->plainText($notification->title_id) ?: 'Pembaruan data',
                'detail' => $this->plainText($notification->message_id),
                'time' => $notification->created_at?->diffForHumans() ?? '-',
                'color' => $this->notificationActivityColor($notification),
            ])
            ->values()
            ->all();
    }

    private function notificationActivityColor(Notification $notification): string
    {
        $data = is_array($notification->data) ? $notification->data : [];
        $action = (string) ($data['action'] ?? '');
        $status = (string) ($data['status'] ?? '');

        return match (true) {
            $action === 'cancelled', in_array($status, ['cancelled', 'rejected'], true), str_contains($notification->type, 'rejected'), str_contains($notification->type, 'cancelled') => 'danger',
            $action === 'completed', in_array($status, ['approved', 'coach_approved', 'completed', 'paid'], true), str_contains($notification->type, 'approved'), str_contains($notification->type, 'completed'), str_contains($notification->type, 'settled') => 'success',
            $action === 'attendance_opened', in_array($status, ['pending', 'submitted'], true), str_contains($notification->type, 'submitted'), str_contains($notification->type, 'pending') => 'warning',
            $notification->type === 'announcement', str_starts_with($notification->type, 'training_schedule_') => 'primary',
            default => 'info',
        };
    }

    /** @return list<array{title: string, detail: string, time: string, color: string}> */
    private function recentActivities(string $tenantId): array
    {
        $activities = collect();
        $student = Student::query()
            ->where('tenant_id', $tenantId)
            ->latest('created_at')
            ->first(['name', 'registration_status', 'created_at']);
        if ($student?->created_at !== null) {
            $activities->push(['title' => 'Siswa baru terdaftar', 'detail' => sprintf('%s · %s', $student->name, $this->statusLabel((string) $student->registration_status)), 'color' => 'success', 'occurred_at' => $student->created_at]);
        }

        $leave = StudentLeaveRequest::query()
            ->where('tenant_id', $tenantId)
            ->with('student:id,name')
            ->latest('created_at')
            ->first(['student_id', 'status', 'created_at']);
        if ($leave?->created_at !== null) {
            $activities->push(['title' => 'Pengajuan izin siswa', 'detail' => sprintf('%s · %s', $leave->student?->name ?? 'Siswa', $this->statusLabel($leave->status)), 'color' => 'warning', 'occurred_at' => $leave->created_at]);
        }

        $bill = FinanceBill::query()
            ->where('tenant_id', $tenantId)
            ->with('student:id,name')
            ->latest('created_at')
            ->first(['student_id', 'title', 'created_at']);
        if ($bill?->created_at !== null) {
            $activities->push(['title' => 'Tagihan siswa dibuat', 'detail' => sprintf('%s · %s', $bill->student?->name ?? 'Siswa', $bill->title_id), 'color' => 'info', 'occurred_at' => $bill->created_at]);
        }

        $payment = FinancePayment::query()
            ->where('tenant_id', $tenantId)
            ->with('financeBill:id,title')
            ->latest('paid_at')
            ->first(['finance_bill_id', 'amount_paid', 'paid_at', 'created_at']);
        if ($payment?->created_at !== null) {
            $activities->push(['title' => 'Pembayaran diterima', 'detail' => sprintf('%s · %s', $payment->financeBill?->title_id ?? 'Tagihan', $this->formatRupiah((float) $payment->amount_paid)), 'color' => 'success', 'occurred_at' => $payment->paid_at ?? $payment->created_at]);
        }

        $announcement = Announcement::query()
            ->where('tenant_id', $tenantId)
            ->latest('created_at')
            ->first(['title', 'created_at']);
        if ($announcement?->created_at !== null) {
            $activities->push(['title' => 'Pengumuman diperbarui', 'detail' => $this->plainText($announcement->translated('title')), 'color' => 'primary', 'occurred_at' => $announcement->created_at]);
        }

        $order = MarketplaceOrder::query()
            ->where('tenant_id', $tenantId)
            ->latest('created_at')
            ->first(['order_number', 'status', 'created_at']);
        if ($order?->created_at !== null) {
            $activities->push(['title' => 'Pesanan merchandise dibuat', 'detail' => sprintf('%s · %s', $order->order_number, $this->statusLabel($order->status)), 'color' => 'primary', 'occurred_at' => $order->created_at]);
        }

        return $activities
            ->sortByDesc('occurred_at')
            ->take(6)
            ->map(fn (array $activity): array => [
                'title' => $activity['title'],
                'detail' => $activity['detail'],
                'time' => $activity['occurred_at']->diffForHumans(),
                'color' => $activity['color'],
            ])
            ->values()
            ->all();
    }

    private function plainText(?string $value): string
    {
        if (blank($value)) {
            return '';
        }

        $decodedValue = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $valueWithSeparators = preg_replace('/<\s*\/?(?:br|p|div|h[1-6]|li|blockquote)[^>]*>/iu', "\n", $decodedValue) ?? $decodedValue;

        return Str::of(strip_tags($valueWithSeparators))->squish()->toString();
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'submitted' => 'Diajukan',
            'under_review' => 'Sedang ditinjau',
            'waitlisted' => 'Daftar tunggu',
            'coach_approved' => 'Disetujui pelatih',
            'pending' => 'Menunggu',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => str($status)->replace('_', ' ')->headline()->toString(),
        };
    }

    private function normalizeRange(string $range): string
    {
        return in_array($range, ['7d', 'month', 'period'], true) ? $range : 'month';
    }

    /** @return array{range: string, rangeLabel: string, periodLabel: string, metrics: list<array{label: string, value: string, description: string, color: string}>, attendance: array{rate: string, total: int, present: int, late: int, absent: int, trend: list<array{label: string, total: int, present: int, late: int, absent: int, rate: string}>}, sessionAnalytics: array{total: int, trend: list<array{label: string, total: int}>, statuses: list<array{label: string, value: int, color: string}>}, finance: array{outstanding: string, outstandingCount: string, overdueCount: string, payments: string}, schedule: list<array{date: string, time: string, group: string, coach: string, field: string, status: string}>, scheduleDate: string, attention: list<array{type: string, label: string, count: string, description: string, color: string}>, activities: list<array{title: string, detail: string, time: string, color: string}>} */
    private function emptyState(string $range): array
    {
        return [
            'range' => $range,
            'rangeLabel' => $range === '7d' ? '7 hari terakhir' : ($range === 'period' ? 'periode akademik' : 'bulan ini'),
            'periodLabel' => 'Belum tersedia',
            'registrationQuota' => ['total' => null, 'applicants' => 0, 'remaining' => null, 'is_full' => false],
            'metrics' => [
                ['label' => 'Siswa aktif', 'value' => '0', 'description' => 'Belum ada data siswa', 'color' => 'info'],
                ['label' => 'Tim aktif', 'value' => '0', 'description' => 'Belum ada data tim', 'color' => 'info'],
                ['label' => 'Tingkat kehadiran siswa', 'value' => '—', 'description' => 'Belum ada catatan absensi siswa', 'color' => 'info'],
                ['label' => 'Tingkat kehadiran official', 'value' => '—', 'description' => 'Belum ada catatan absensi official', 'color' => 'info'],
                ['label' => 'Tingkat kehadiran pelatih', 'value' => '—', 'description' => 'Belum ada catatan absensi pelatih', 'color' => 'info'],
                ['label' => 'Sesi latihan', 'value' => '0', 'description' => 'Belum ada sesi latihan', 'color' => 'info'],
            ],
            'attendance' => ['rate' => '—', 'total' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'trend' => []],
            'officialAttendance' => ['rate' => '—', 'total' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'trend' => []],
            'coachAttendance' => ['rate' => '—', 'total' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'trend' => []],
            'sessionAnalytics' => ['total' => 0, 'trend' => [], 'statuses' => [
                ['label' => 'Selesai', 'value' => 0, 'color' => '#22c55e'],
                ['label' => 'Terjadwal', 'value' => 0, 'color' => '#2563eb'],
                ['label' => 'Dibatalkan', 'value' => 0, 'color' => '#cbd5e1'],
            ]],
            'finance' => ['outstanding' => 'Rp0', 'outstandingCount' => '0', 'overdueCount' => '0', 'payments' => 'Rp0'],
            'schedule' => [],
            'scheduleDate' => Carbon::today(TenantTimezone::DEFAULT)->translatedFormat('d M Y'),
            'attention' => [],
            'activities' => [],
        ];
    }
}
