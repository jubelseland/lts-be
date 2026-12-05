<?php

namespace App\Services;

use App\Actions\Finance\CreateFinanceBill;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class RecurringFinanceBillIssuer
{
    public function __construct(private readonly CreateFinanceBill $createFinanceBill) {}

    public function issueForTenant(string $tenantId): int
    {
        return $this->issueForTenantAndBillType($tenantId);
    }

    /** @param array<int, int|string> $excludedStudentIds */
    public function syncBillType(BillType $billType, array $excludedStudentIds = []): int
    {
        return $this->issueForTenantAndBillType((string) $billType->tenant_id, $billType, $excludedStudentIds);
    }

    /**
     * @return array<int, array{student_id: string, student_name: string, class_name: string, status: string}>
     */
    public function previewBillTypeSync(BillType $billType): array
    {
        return array_map(function (array $candidate): array {
            /** @var Student $student */
            $student = $candidate['student'];
            $classNames = $student->squadMemberships
                ->map(function (StudentSquadMembership $membership): ?string {
                    $squad = $membership->squad;

                    if ($squad === null) {
                        return null;
                    }

                    $ageClassName = $squad->ageClass?->name;

                    return filled($ageClassName)
                        ? "{$squad->name} ({$ageClassName})"
                        : $squad->name;
                })
                ->filter(fn (mixed $name): bool => filled($name))
                ->unique()
                ->values()
                ->implode(', ');

            return [
                'student_id' => (string) $student->getKey(),
                'student_name' => (string) $student->name,
                'class_name' => $classNames !== '' ? $classNames : '-',
                'status' => 'Belum di-assign',
            ];
        }, $this->syncCandidates((string) $billType->tenant_id, $billType));
    }

    /** @param array<int, int|string> $excludedStudentIds */
    private function issueForTenantAndBillType(string $tenantId, ?BillType $onlyBillType = null, array $excludedStudentIds = []): int
    {
        $excludedStudentIds = array_values(array_unique(array_map(
            static fn (int | string $studentId): string => (string) $studentId,
            array_filter($excludedStudentIds, static fn (mixed $studentId): bool => is_int($studentId) || is_string($studentId)),
        )));
        $created = 0;

        foreach ($this->syncCandidates($tenantId, $onlyBillType) as $candidate) {
            /** @var Student $student */
            $student = $candidate['student'];
            $billType = $candidate['bill_type'];

            if (in_array((string) $student->getKey(), $excludedStudentIds, true)) {
                continue;
            }

            $bill = $this->createFinanceBill->createRecurringForStudent(
                $billType,
                $student,
                $candidate['period_key'],
                $candidate['due_date'],
                $candidate['training_period'],
                $candidate['title'],
            );

            if ($bill->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    /**
     * @return array<int, array{bill_type: BillType, student: Student, period_key: string, due_date: string, training_period: ?TrainingPeriod, title: string}>
     */
    private function syncCandidates(string $tenantId, ?BillType $onlyBillType = null): array
    {
        $tenant = Tenant::query()->whereKey($tenantId)->where('status', 'active')->first();

        if ($tenant === null) {
            return [];
        }

        $billTypes = BillType::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->whereIn('billing_cycle', BillType::RECURRING_CYCLES)
            ->orderBy('recurring_slot')
            ->get();

        if ($billTypes->isEmpty()) {
            return [];
        }

        $students = Student::query()
            ->where('tenant_id', $tenantId)
            ->where('registration_status', 'accepted')
            ->where('player_status', 'active')
            ->orderBy('name')
            ->with(['squadMemberships' => fn ($query) => $query
                ->where('status', StudentSquadMembership::STATUS_ACTIVE)
                ->with('squad:id,age_class_id,name', 'squad.ageClass:id,name')])
            ->get();
        $candidates = [];

        foreach ($students as $student) {
            $matches = $billTypes
                ->filter(fn (BillType $billType): bool => $this->matchesStudent($billType, $student))
                ->sortByDesc(fn (BillType $billType): int => $this->scopePriority($billType->recipient_type));

            if ($matches->isEmpty()) {
                continue;
            }

            $highestPriority = $this->scopePriority($matches->first()->recipient_type);
            $selectedTypes = $matches
                ->filter(fn (BillType $billType): bool => $this->scopePriority($billType->recipient_type) === $highestPriority)
                ->sortBy('recurring_slot');

            if ($selectedTypes->count() !== 1) {
                Log::warning('Siswa cocok dengan beberapa jenis tagihan siklus pada tingkat cakupan yang sama.', [
                    'tenant_id' => $tenantId,
                    'student_id' => $student->getKey(),
                    'bill_type_ids' => $selectedTypes->modelKeys(),
                    'selected_bill_type_id' => $selectedTypes->first()->getKey(),
                ]);
            }

            $billType = $selectedTypes->first();
            if ($onlyBillType !== null && (string) $billType->getKey() !== (string) $onlyBillType->getKey()) {
                continue;
            }

            if ($onlyBillType === null && FinanceBill::query()
                ->where('tenant_id', $tenantId)
                ->where('student_id', $student->getKey())
                ->where('bill_type_id', $billType->getKey())
                ->where('status', '!=', 'cancelled')
                ->doesntExist()) {
                continue;
            }

            $cycle = $this->cycleDetailsForStudent($billType, $student);

            if ($cycle === null) {
                continue;
            }

            $dueDate = $cycle['due_date'];
            $override = $this->activeOverride($tenantId, $billType, $student, $dueDate);

            if ($billType->cycle_mode === BillType::CYCLE_MODE_CALENDAR && $billType->due_date_mode === BillType::DUE_DATE_MODE_FIXED) {
                $dueDay = $override?->due_day ?? (int) $billType->due_day;
                $cycle = $this->cycleDetails($billType->billing_cycle, CarbonImmutable::today(), $dueDay);
            }

            $dueDate = $cycle['due_date']->toDateString();
            $hasCurrentBill = FinanceBill::query()
                ->where('tenant_id', $tenantId)
                ->where('student_id', $student->getKey())
                ->where('bill_type_id', $billType->getKey())
                ->when($onlyBillType !== null, fn ($query) => $query->where('status', '!=', 'cancelled'))
                ->where(function ($query) use ($cycle, $dueDate): void {
                    $query->where('period_key', $cycle['period_key'])
                        ->orWhere(fn ($query) => $query->whereNull('period_key')->whereDate('due_date', $dueDate));
                })
                ->exists();

            if ($hasCurrentBill) {
                continue;
            }

            $trainingPeriod = TrainingPeriod::query()
                ->where('tenant_id', $tenantId)
                ->whereDate('start_date', '<=', $dueDate)
                ->whereDate('end_date', '>=', $dueDate)
                ->first();

            $candidates[] = [
                'bill_type' => $billType,
                'student' => $student,
                'period_key' => $cycle['period_key'],
                'due_date' => $dueDate,
                'training_period' => $trainingPeriod,
                'title' => $billType->name . ' - ' . $cycle['label'],
            ];
        }

        return $candidates;
    }

    /** @return array{period_key: string, due_date: CarbonImmutable, label: string}|null */
    private function cycleDetailsForStudent(BillType $billType, Student $student): ?array
    {
        if ($billType->cycle_mode !== BillType::CYCLE_MODE_JOIN_DATE) {
            $dueDay = $billType->due_date_mode === BillType::DUE_DATE_MODE_PERIOD_END
                ? null
                : (int) $billType->due_day;

            return $this->cycleDetails($billType->billing_cycle, CarbonImmutable::today(), $dueDay);
        }

        $anchorDate = $student->join_date
            ?? $student->registration_reviewed_at?->toDateString()
            ?? $student->created_at?->toDateString()
            ?? CarbonImmutable::today()->toDateString();
        $anchor = CarbonImmutable::parse($anchorDate);

        if ($anchor->isAfter(CarbonImmutable::today())) {
            return null;
        }

        return $this->studentCycleDetails($billType->billing_cycle, $anchor);
    }

    /** @return array{period_key: string, due_date: CarbonImmutable, label: string} */
    private function studentCycleDetails(string $cycle, CarbonImmutable $anchor): array
    {
        $today = CarbonImmutable::today();

        if ($cycle === 'weekly') {
            $elapsedDays = (int) $anchor->diffInDays($today);
            $cycleNumber = intdiv($elapsedDays, 7);
            $dueDate = $anchor->addWeeks($cycleNumber);

            if ($dueDate->lt($today)) {
                $cycleNumber++;
                $dueDate = $anchor->addWeeks($cycleNumber);
            }

            return [
                'period_key' => 'join-' . $anchor->format('Ymd') . '-week-' . $cycleNumber,
                'due_date' => $dueDate,
                'label' => 'Jatuh tempo ' . $dueDate->format('d M Y'),
            ];
        }

        $months = match ($cycle) {
            'monthly' => 1,
            'quarterly' => 3,
            'four_monthly' => 4,
            'yearly' => 12,
            default => 1,
        };
        $elapsedMonths = max(0, (($today->year - $anchor->year) * 12) + $today->month - $anchor->month);
        $cycleNumber = intdiv($elapsedMonths, $months);
        $dueDate = $anchor->addMonthsNoOverflow($cycleNumber * $months);

        if ($dueDate->lt($today)) {
            $cycleNumber++;
            $dueDate = $anchor->addMonthsNoOverflow($cycleNumber * $months);
        }

        return [
            'period_key' => 'join-' . $anchor->format('Ymd') . '-cycle-' . $cycleNumber,
            'due_date' => $dueDate,
            'label' => 'Jatuh tempo ' . $dueDate->format('d M Y'),
        ];
    }

    /** @return array{period_key: string, due_date: CarbonImmutable, label: string} */
    private function cycleDetails(string $cycle, CarbonImmutable $today, ?int $dueDay): array
    {
        if ($cycle === 'weekly') {
            $start = $today->startOfWeek(Carbon::MONDAY);
            $dueDate = $dueDay === null
                ? $start->endOfWeek(Carbon::SUNDAY)
                : $start->addDays(max(0, min($dueDay, 7) - 1));

            if ($dueDate->lt($today)) {
                return $this->cycleDetails($cycle, $start->addWeek(), $dueDay);
            }

            return ['period_key' => 'week-' . $start->format('o-W'), 'due_date' => $dueDate, 'label' => 'Pekan ' . $start->format('o-W')];
        }

        $months = match ($cycle) {
            'monthly' => 1,
            'quarterly' => 3,
            'four_monthly' => 4,
            'yearly' => 12,
            default => 1,
        };
        $periodNumber = (int) floor(((int) $today->format('n') - 1) / $months);
        $startMonth = ($periodNumber * $months) + 1;
        $start = $today->setMonth($startMonth)->startOfMonth();
        $end = $start->addMonths($months)->subDay();
        $dueDate = $dueDay === null
            ? $end
            : $end->startOfMonth()->setDay(min($dueDay, $end->daysInMonth));
        $label = match ($cycle) {
            'monthly' => $start->format('M Y'),
            'quarterly' => $start->format('M') . ' - ' . $end->format('M Y'),
            'four_monthly' => $start->format('M') . ' - ' . $end->format('M Y'),
            'yearly' => $start->format('Y'),
            default => $start->format('M Y'),
        };
        $periodKey = match ($cycle) {
            'monthly' => 'month-' . $start->format('Y-m'),
            'quarterly' => 'quarter-' . $start->format('Y') . '-' . str_pad((string) ($periodNumber + 1), 2, '0', STR_PAD_LEFT),
            'four_monthly' => 'four-month-' . $start->format('Y') . '-' . ($periodNumber + 1),
            'yearly' => 'year-' . $start->format('Y'),
            default => 'month-' . $start->format('Y-m'),
        };

        if ($dueDate->lt($today)) {
            return $this->cycleDetails($cycle, $end->addDay(), $dueDay);
        }

        return ['period_key' => $periodKey, 'due_date' => $dueDate, 'label' => $label];
    }

    private function activeOverride(string $tenantId, BillType $billType, Student $student, CarbonImmutable $dueDate): ?StudentFeeOverride
    {
        return StudentFeeOverride::query()
            ->where('tenant_id', $tenantId)
            ->where('bill_type_id', $billType->getKey())
            ->where('student_id', $student->getKey())
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', $dueDate->toDateString()))
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $dueDate->toDateString()))
            ->latest('starts_on')
            ->first();
    }

    private function matchesStudent(BillType $billType, Student $student): bool
    {
        $recipientIds = array_map('strval', $billType->recipient_ids ?? []);

        return match ($billType->recipient_type) {
            'age_class' => $student->squadMemberships->contains(fn (StudentSquadMembership $membership): bool => in_array((string) $membership->squad?->age_class_id, $recipientIds, true)),
            'squad' => $student->squadMemberships->contains(fn (StudentSquadMembership $membership): bool => in_array((string) $membership->squad_id, $recipientIds, true)),
            'student' => in_array((string) $student->getKey(), $recipientIds, true),
            default => true,
        };
    }

    private function scopePriority(?string $scope): int
    {
        return match ($scope) {
            'student' => 4,
            'squad' => 3,
            'age_class' => 2,
            default => 1,
        };
    }
}
