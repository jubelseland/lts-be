<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\CoachAttendanceEntry;
use App\Models\CoachProfile;
use App\Models\Employee;
use App\Models\EmployeeAttendanceEntry;
use App\Models\EmployeeLeaveRequest;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentAttendanceEntry;
use App\Models\StudentLeaveRequest;
use App\Models\StudentSquadMembership;
use App\Models\TrainingPeriod;
use App\Models\TrainingSession;
use App\Models\User;
use App\Support\TenantTimezone;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

final class AttendanceSummaryService
{
    public function __construct(
        private readonly CalendarAvailabilityService $calendar,
    ) {}

    /** @return array<string, mixed> */
    public function student(
        User $user,
        Student $student,
        ?string $from = null,
        ?string $until = null,
        ?string $period = null,
        ?string $trainingPeriodId = null,
        bool $includeLate = false,
        bool $includeFormatted = false,
    ): array {
        $range = $this->range($user, $from, $until, $period, $trainingPeriodId);
        $blockedDates = $this->calendar->trainingBlockedDates(
            (string) $student->tenant_id,
            $range['from'],
            $range['until'],
        );
        $sessions = TrainingSession::query()
            ->where('tenant_id', $student->tenant_id)
            ->whereDate('session_date', '>=', $range['from']->toDateString())
            ->whereDate('session_date', '<=', $range['until']->toDateString())
            ->where('status', '!=', TrainingSession::STATUS_CANCELLED)
            ->when($range['training_period_id'] !== null, fn (Builder $query): Builder => $query->where('training_period_id', $range['training_period_id']))
            ->where(function (Builder $query) use ($student): void {
                $query
                    ->whereHas('squad.memberships', fn (Builder $membership): Builder => $membership
                        ->where('student_id', $student->id)
                        ->whereColumn('student_squad_memberships.starts_at', '<=', 'training_sessions.session_date')
                        ->where(function (Builder $membershipDates): void {
                            $membershipDates
                                ->whereNull('student_squad_memberships.ends_at')
                                ->orWhereColumn('student_squad_memberships.ends_at', '>=', 'training_sessions.session_date');
                        }))
                    ->orWhereHas('tournamentTeam.rosters', fn (Builder $roster): Builder => $roster
                        ->where('student_id', $student->id));
            })
            ->get(['id', 'session_date'])
            ->reject(fn (TrainingSession $session): bool => isset($blockedDates[$session->session_date->toDateString()]))
            ->values();
        $sessionIds = $sessions->pluck('id');
        $statuses = StudentAttendanceEntry::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('student_id', $student->id)
            ->whereIn('training_session_id', $sessionIds)
            ->pluck('status', 'training_session_id');

        $approvedLeaves = StudentLeaveRequest::query()
            ->where('tenant_id', $student->tenant_id)
            ->where('student_id', $student->id)
            ->whereIn('status', ['approved', 'auto_approved'])
            ->whereDate('start_date', '<=', $range['until']->toDateString())
            ->whereDate('end_date', '>=', $range['from']->toDateString())
            ->get(['start_date', 'end_date']);

        foreach ($sessions as $session) {
            $sessionId = (string) $session->id;
            $date = $session->session_date->toDateString();

            if ($statuses->has($sessionId) || ! $approvedLeaves->contains(
                fn (StudentLeaveRequest $leave): bool => $date >= $leave->start_date->toDateString()
                    && $date <= $leave->end_date->toDateString(),
            )) {
                continue;
            }

            $statuses->put($sessionId, 'izin');
        }

        return $this->summary($range, $sessions->count(), $this->statusValues($statuses->values()->all()), [
            'present' => ['hadir'],
            'late' => ['terlambat'],
            'excused' => ['izin', 'sakit'],
            'absent' => ['alpa'],
        ], $sessions->count() - $statuses->count(), includeLate: $includeLate, includeFormatted: $includeFormatted);
    }

    /** @return array<string, mixed> */
    public function coach(User $user, CoachProfile $coach, ?string $from = null, ?string $until = null, ?string $period = null, ?string $trainingPeriodId = null): array
    {
        $range = $this->range($user, $from, $until, $period, $trainingPeriodId);
        $blockedDates = $this->calendar->trainingBlockedDates(
            (string) $coach->tenant_id,
            $range['from'],
            $range['until'],
        );
        $sessions = TrainingSession::query()
            ->where('tenant_id', $coach->tenant_id)
            ->whereDate('session_date', '>=', $range['from']->toDateString())
            ->whereDate('session_date', '<=', $range['until']->toDateString())
            ->where('status', '!=', TrainingSession::STATUS_CANCELLED)
            ->when($range['training_period_id'] !== null, fn (Builder $query): Builder => $query->where('training_period_id', $range['training_period_id']))
            ->where(function (Builder $query) use ($coach): void {
                $query
                    ->where('coach_profile_id', $coach->id)
                    ->orWhereHas('squad.coachAssignments', fn (Builder $assignment): Builder => $assignment
                        ->where('coach_profile_id', $coach->id)
                        ->where('is_active', true))
                    ->orWhereHas('tournamentTeam.squad.coachAssignments', fn (Builder $assignment): Builder => $assignment
                        ->where('coach_profile_id', $coach->id)
                        ->where('is_active', true));
            })
            ->get(['id', 'session_date'])
            ->reject(fn (TrainingSession $session): bool => isset($blockedDates[$session->session_date->toDateString()]))
            ->values();
        $sessionIds = $sessions->pluck('id');
        $statuses = CoachAttendanceEntry::query()
            ->where('tenant_id', $coach->tenant_id)
            ->where('coach_profile_id', $coach->id)
            ->whereIn('training_session_id', $sessionIds)
            ->pluck('status', 'training_session_id');

        $approvedLeaves = EmployeeLeaveRequest::query()
            ->where('tenant_id', $coach->tenant_id)
            ->when(
                $coach->employee?->getKey() !== null,
                fn (Builder $query): Builder => $query->where('employee_id', $coach->employee?->getKey()),
                fn (Builder $query): Builder => $query->whereKey('__no_employee__'),
            )
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $range['until']->toDateString())
            ->whereDate('end_date', '>=', $range['from']->toDateString())
            ->get(['start_date', 'end_date']);

        foreach ($sessions as $session) {
            $sessionId = (string) $session->id;
            $date = $session->session_date->toDateString();

            if ($statuses->has($sessionId) || ! $approvedLeaves->contains(
                fn (EmployeeLeaveRequest $leave): bool => $date >= $leave->start_date->toDateString()
                    && $date <= $leave->end_date->toDateString(),
            )) {
                continue;
            }

            $statuses->put($sessionId, 'excused');
        }

        return $this->summary($range, $sessions->count(), $this->statusValues($statuses->values()->all()), [
            'present' => ['present'],
            'late' => ['late'],
            'excused' => ['excused'],
            'absent' => ['absent'],
        ], $sessions->count() - $statuses->count());
    }

    /** @return array<string, mixed> */
    public function coachSquad(User $user, Squad $squad, ?string $date = null): array
    {
        $timezone = TenantTimezone::forUser($user);
        $attendanceDate = filled($date)
            ? CarbonImmutable::parse($date, $timezone)->startOfDay()
            : CarbonImmutable::now($timezone)->startOfDay();
        $studentIds = StudentSquadMembership::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('squad_id', $squad->id)
            ->where('status', StudentSquadMembership::STATUS_ACTIVE)
            ->distinct()
            ->pluck('student_id');
        $totalStudents = $studentIds->count();
        $session = TrainingSession::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('squad_id', $squad->id)
            ->whereDate('session_date', $attendanceDate->toDateString())
            ->where('status', '!=', TrainingSession::STATUS_CANCELLED)
            ->orderBy('start_time')
            ->first();
        $breakdown = array_fill_keys(StudentAttendanceEntry::statuses(), 0);

        if ($session === null) {
            return [
                'squad_id' => (string) $squad->id,
                'date' => $attendanceDate->toDateString(),
                'session_id' => null,
                'attendance_available' => false,
                'total_students' => $totalStudents,
                'present' => 0,
                'absent' => 0,
                'percentage' => 0.0,
                'percentage_formatted' => '0.0%',
                'breakdown' => [...$breakdown, 'unrecorded' => 0],
            ];
        }

        $entries = StudentAttendanceEntry::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('training_session_id', $session->id)
            ->whereIn('student_id', $studentIds)
            ->get(['student_id', 'status'])
            ->keyBy('student_id');

        foreach ($entries as $entry) {
            if (array_key_exists($entry->status, $breakdown)) {
                $breakdown[$entry->status]++;
            }
        }

        $present = $breakdown['hadir'] + $breakdown['terlambat'];
        $absent = max(0, $totalStudents - $present);
        $percentage = $totalStudents > 0 ? round(($present / $totalStudents) * 100, 1) : 0.0;

        return [
            'squad_id' => (string) $squad->id,
            'date' => $attendanceDate->toDateString(),
            'session_id' => (string) $session->id,
            'attendance_available' => true,
            'total_students' => $totalStudents,
            'present' => $present,
            'absent' => $absent,
            'percentage' => $percentage,
            'percentage_formatted' => number_format($percentage, 1, '.', '') . '%',
            'breakdown' => [...$breakdown, 'unrecorded' => max(0, $totalStudents - $entries->count())],
        ];
    }

    /** @return array<string, mixed> */
    public function employee(User $user, Employee $employee, ?string $from = null, ?string $until = null): array
    {
        $range = $this->range($user, $from, $until);
        $effectiveFrom = $range['from'];
        if ($employee->join_date !== null) {
            $joinDate = CarbonImmutable::parse($employee->join_date->toDateString(), $effectiveFrom->getTimezone());
            if ($joinDate->greaterThan($effectiveFrom)) {
                $effectiveFrom = $joinDate;
            }
        }

        $nonWorkingDates = $this->calendar->nonWorkingDates(
            (string) $employee->tenant_id,
            $effectiveFrom,
            $range['until'],
        );
        $entries = EmployeeAttendanceEntry::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->whereDate('attendance_date', '>=', $effectiveFrom->toDateString())
            ->whereDate('attendance_date', '<=', $range['until']->toDateString())
            ->get(['attendance_date', 'status'])
            ->keyBy(fn (EmployeeAttendanceEntry $entry): string => $entry->attendance_date->toDateString());
        $approvedLeaves = EmployeeLeaveRequest::query()
            ->where('tenant_id', $employee->tenant_id)
            ->where('employee_id', $employee->id)
            ->where('status', 'approved')
            ->whereDate('start_date', '<=', $range['until']->toDateString())
            ->whereDate('end_date', '>=', $effectiveFrom->toDateString())
            ->get(['start_date', 'end_date', 'leave_type']);
        $leaveCounts = array_fill_keys(array_keys(EmployeeLeaveRequest::typeOptions()), 0);
        $present = 0;
        $late = 0;
        $absent = 0;
        $cursor = $effectiveFrom;

        while ($cursor->lessThanOrEqualTo($range['until'])) {
            if (! isset($nonWorkingDates[$cursor->toDateString()])) {
                $date = $cursor->toDateString();
                $entry = $entries->get($date);

                if ($entry !== null) {
                    match ($entry->status) {
                        'present' => $present++,
                        'late' => $late++,
                        'excused' => $leaveCounts[EmployeeLeaveRequest::TYPE_PERMISSION]++,
                        default => $absent++,
                    };
                } elseif ($approvedLeaves->contains(
                    fn (EmployeeLeaveRequest $leave): bool => $date >= $leave->start_date->toDateString()
                        && $date <= $leave->end_date->toDateString()
                )) {
                    $leave = $approvedLeaves->first(
                        fn (EmployeeLeaveRequest $leave): bool => $date >= $leave->start_date->toDateString()
                            && $date <= $leave->end_date->toDateString(),
                    );
                    $leaveType = $leave?->leave_type ?? EmployeeLeaveRequest::TYPE_PERMISSION;
                    if (! array_key_exists($leaveType, $leaveCounts)) {
                        $leaveType = EmployeeLeaveRequest::TYPE_PERMISSION;
                    }
                    $leaveCounts[$leaveType] = ($leaveCounts[$leaveType] ?? 0) + 1;
                } else {
                    $absent++;
                }
            }

            $cursor = $cursor->addDay();
        }

        return $this->employeeSummary([
            'from' => $effectiveFrom,
            'until' => $range['until'],
            'type' => 'custom',
            'name' => null,
            'training_period_id' => null,
        ], $present, $late, $leaveCounts, $absent);
    }

    /**
     * @param  array{from: CarbonImmutable, until: CarbonImmutable, type: string, name: ?string, training_period_id: ?string}  $range
     * @param  array<string, int>  $leaveCounts
     * @return array<string, mixed>
     */
    private function employeeSummary(array $range, int $present, int $late, array $leaveCounts, int $absent): array
    {
        $total = $present + $late + $absent + array_sum($leaveCounts);
        $excused = array_sum($leaveCounts);
        $attended = $present + $late;
        $eligible = max(0, $total - $excused);
        $percentage = $eligible > 0 ? round(($attended / $eligible) * 100, 1) : 0.0;
        $attendancePercentage = $total > 0 ? round(($attended / $total) * 100, 1) : 0.0;
        $formatPercentage = fn (float $value): string => number_format($value, 1, '.', '') . '%';
        $leaveBreakdown = [];

        foreach (EmployeeLeaveRequest::typeOptions() as $type => $label) {
            $leaveBreakdown[$type] = [
                'label' => $label,
                'sessions' => $leaveCounts[$type] ?? 0,
            ];
        }

        return [
            'period' => [
                'type' => $range['type'],
                'name' => $range['name'],
                'training_period_id' => $range['training_period_id'],
                'from' => $range['from']->toDateString(),
                'until' => $range['until']->toDateString(),
            ],
            'percentage' => $percentage,
            'attendance_percentage' => $attendancePercentage,
            'effective_percentage' => $percentage,
            'total' => $total,
            'total_sessions' => $total,
            'total_workdays' => $total,
            'eligible' => $eligible,
            'attended' => $attended,
            'attended_sessions' => $attended,
            'attended_workdays' => $attended,
            'present' => $present,
            'present_sessions' => $present,
            'present_workdays' => $present,
            'late' => $late,
            'late_sessions' => $late,
            'late_workdays' => $late,
            'excused' => $excused,
            'excused_sessions' => $excused,
            'excused_workdays' => $excused,
            'leave_breakdown' => $leaveBreakdown,
            'permission_sessions' => $leaveCounts[EmployeeLeaveRequest::TYPE_PERMISSION] ?? 0,
            'permission_workdays' => $leaveCounts[EmployeeLeaveRequest::TYPE_PERMISSION] ?? 0,
            'sick_sessions' => $leaveCounts[EmployeeLeaveRequest::TYPE_SICK] ?? 0,
            'sick_workdays' => $leaveCounts[EmployeeLeaveRequest::TYPE_SICK] ?? 0,
            'annual_leave_sessions' => $leaveCounts[EmployeeLeaveRequest::TYPE_ANNUAL_LEAVE] ?? 0,
            'annual_leave_workdays' => $leaveCounts[EmployeeLeaveRequest::TYPE_ANNUAL_LEAVE] ?? 0,
            'absent' => $absent,
            'absent_sessions' => $absent,
            'absent_workdays' => $absent,
            'absent_percentage' => $this->percentage($absent, $total),
            'percentage_formatted' => $formatPercentage($percentage),
            'attendance_percentage_formatted' => $formatPercentage($attendancePercentage),
            'effective_percentage_formatted' => $formatPercentage($percentage),
            'absent_percentage_formatted' => $formatPercentage($this->percentage($absent, $total)),
        ];
    }

    /** @return array{from: CarbonImmutable, until: CarbonImmutable, type: string, name: ?string, training_period_id: ?string} */
    private function range(User $user, ?string $from, ?string $until, ?string $period = null, ?string $trainingPeriodId = null): array
    {
        $timezone = TenantTimezone::forUser($user);
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $selectedPeriod = $period ?? (filled($trainingPeriodId) ? 'training_period' : null);
        $periodName = null;
        $resolvedTrainingPeriodId = null;
        $trainingPeriodFrom = null;
        $trainingPeriodUntil = null;

        if ($selectedPeriod === 'training_period' || filled($trainingPeriodId)) {
            $trainingPeriodQuery = TrainingPeriod::query()->where('tenant_id', $user->tenant_id);

            if (filled($trainingPeriodId)) {
                $trainingPeriodQuery->whereKey($trainingPeriodId);
            } else {
                $trainingPeriodQuery->where('is_active', true)->orderByDesc('start_date');
            }

            $trainingPeriod = $trainingPeriodQuery->first();

            if ($trainingPeriod === null) {
                throw new ApiException('TRAINING_PERIOD_NOT_FOUND', 'Periode latihan tidak ditemukan', 422);
            }

            $trainingPeriodFrom = CarbonImmutable::parse($trainingPeriod->start_date->toDateString(), $timezone)->startOfDay();
            $trainingPeriodUntil = CarbonImmutable::parse($trainingPeriod->end_date->toDateString(), $timezone)->startOfDay();
            $periodName = $trainingPeriod->name;
            $resolvedTrainingPeriodId = (string) $trainingPeriod->id;
        }

        if ($selectedPeriod === 'training_period') {
            $rangeFrom = $trainingPeriodFrom;
            $rangeUntil = $trainingPeriodUntil;

            if (filled($from)) {
                $selectedFrom = CarbonImmutable::parse($from, $timezone)->startOfDay();
                $rangeFrom = $selectedFrom->greaterThan($rangeFrom) ? $selectedFrom : $rangeFrom;
            }

            if (filled($until)) {
                $selectedUntil = CarbonImmutable::parse($until, $timezone)->startOfDay();
                $rangeUntil = $selectedUntil->lessThan($rangeUntil) ? $selectedUntil : $rangeUntil;
            }
        } elseif ($trainingPeriodFrom !== null && $trainingPeriodUntil !== null && ! filled($from) && ! filled($until)) {
            $monthCount = match ($selectedPeriod) {
                'this_month' => 1,
                'last_2_months' => 2,
                'last_3_months' => 3,
                'last_4_months' => 4,
                default => null,
            };

            if ($monthCount !== null) {
                $rangeFrom = $trainingPeriodFrom->startOfMonth();
                $rangeUntil = $rangeFrom->addMonthsNoOverflow($monthCount - 1)->endOfMonth();
                $rangeFrom = $rangeFrom->lessThan($trainingPeriodFrom) ? $trainingPeriodFrom : $rangeFrom;
                $rangeUntil = $rangeUntil->greaterThan($trainingPeriodUntil) ? $trainingPeriodUntil : $rangeUntil;
            } else {
                $rangeFrom = $today->startOfMonth();
                $rangeUntil = $today;
            }
        } else {
            $rangeFrom = filled($from)
                ? CarbonImmutable::parse($from, $timezone)->startOfDay()
                : match ($selectedPeriod) {
                    'last_2_months' => $today->startOfMonth()->subMonths(1),
                    'last_3_months' => $today->startOfMonth()->subMonths(2),
                    'last_4_months' => $today->startOfMonth()->subMonths(3),
                    default => $today->startOfMonth(),
                };
            $rangeUntil = filled($until)
                ? CarbonImmutable::parse($until, $timezone)->startOfDay()
                : $today;

            if ($trainingPeriodFrom !== null && $trainingPeriodUntil !== null) {
                $rangeFrom = $rangeFrom->lessThan($trainingPeriodFrom) ? $trainingPeriodFrom : $rangeFrom;
                $rangeUntil = $rangeUntil->greaterThan($trainingPeriodUntil) ? $trainingPeriodUntil : $rangeUntil;
            }
        }

        $type = $selectedPeriod ?? (filled($from) || filled($until) ? 'custom' : 'this_month');

        $resolvedUntil = $trainingPeriodFrom !== null && $trainingPeriodUntil !== null
            ? $rangeUntil
            : ($rangeUntil->greaterThan($today) ? $today : $rangeUntil);

        return [
            'from' => $rangeFrom,
            'until' => $resolvedUntil,
            'type' => $type,
            'name' => $periodName,
            'training_period_id' => $resolvedTrainingPeriodId,
        ];
    }

    /**
     * @param  array{from: CarbonImmutable, until: CarbonImmutable, type: string, name: ?string, training_period_id: ?string}  $range
     * @param  list<string>  $statuses
     * @param  array{present: list<string>, late: list<string>, excused: list<string>, absent: list<string>}  $statusMap
     * @return array<string, mixed>
     */
    private function summary(
        array $range,
        int $total,
        array $statuses,
        array $statusMap,
        int $missing = 0,
        bool $includeLate = true,
        bool $includeFormatted = true,
    ): array {
        $present = $this->countStatuses($statuses, $statusMap['present']);
        $late = $this->countStatuses($statuses, $statusMap['late']);
        $excused = $this->countStatuses($statuses, $statusMap['excused']);
        $alpha = $this->countStatuses($statuses, $statusMap['absent']);
        $unrecorded = max(0, $missing);
        $absent = $alpha + $unrecorded;
        $attended = $present + $late;
        $eligible = max(0, $total - $excused);
        $percentage = $eligible > 0 ? round(($attended / $eligible) * 100, 1) : 0.0;
        $attendancePercentage = $total > 0 ? round(($attended / $total) * 100, 1) : 0.0;
        $permission = $this->countStatuses($statuses, ['izin']);
        $sick = $this->countStatuses($statuses, ['sakit']);
        $permissionPercentage = $this->percentage($permission, $total);
        $sickPercentage = $this->percentage($sick, $total);
        $alphaPercentage = $this->percentage($alpha, $total);
        $unrecordedPercentage = $this->percentage($unrecorded, $total);

        $summary = [
            'period' => [
                'type' => $range['type'],
                'name' => $range['name'],
                'training_period_id' => $range['training_period_id'],
                'from' => $range['from']->toDateString(),
                'until' => $range['until']->toDateString(),
            ],
            'percentage' => $percentage,
            'attendance_percentage' => $attendancePercentage,
            'effective_percentage' => $percentage,
            'total' => $total,
            'total_sessions' => $total,
            'eligible' => $eligible,
            'attended' => $attended,
            'attended_sessions' => $attended,
            'present' => $present,
            'present_sessions' => $present,
            'excused' => $excused,
            'excused_sessions' => $excused,
            'permission_sessions' => $permission,
            'permission_percentage' => $permissionPercentage,
            'sick_sessions' => $sick,
            'sick_percentage' => $sickPercentage,
            'absent' => $absent,
            'alpha_sessions' => $alpha,
            'alpha_percentage' => $alphaPercentage,
            'unrecorded_sessions' => $unrecorded,
            'unrecorded_percentage' => $unrecordedPercentage,
        ];

        if ($includeLate) {
            $summary['late'] = $late;
            $summary['late_sessions'] = $late;
        }

        if ($includeFormatted) {
            $summary['percentage_formatted'] = $this->formatPercentage($percentage);
            $summary['attendance_percentage_formatted'] = $this->formatPercentage($attendancePercentage);
            $summary['effective_percentage_formatted'] = $this->formatPercentage($percentage);
            $summary['permission_percentage_formatted'] = $this->formatPercentage($permissionPercentage);
            $summary['sick_percentage_formatted'] = $this->formatPercentage($sickPercentage);
            $summary['alpha_percentage_formatted'] = $this->formatPercentage($alphaPercentage);
            $summary['unrecorded_percentage_formatted'] = $this->formatPercentage($unrecordedPercentage);
        }

        return $summary;
    }

    /**
     * @param  list<string>  $statuses
     * @param  list<string>  $expected
     */
    private function countStatuses(array $statuses, array $expected): int
    {
        return count(array_filter($statuses, static fn (string $status): bool => in_array($status, $expected, true)));
    }

    /**
     * @param  array<int, mixed>  $statuses
     * @return list<string>
     */
    private function statusValues(array $statuses): array
    {
        $values = [];

        foreach ($statuses as $status) {
            $values[] = (string) $status;
        }

        return $values;
    }

    private function percentage(int $count, int $total): float
    {
        return $total > 0 ? round(($count / $total) * 100, 1) : 0.0;
    }

    private function formatPercentage(float $percentage): string
    {
        return number_format($percentage, 1, '.', '') . '%';
    }
}
