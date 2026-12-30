<?php

namespace App\Actions\Finance;

use App\Exceptions\ApiException;
use App\Models\BillingRule;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\ScholarshipBillDiscount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class CreateFinanceBill
{
    public const TARGET_INDIVIDUAL = 'individual';

    public const TARGET_ALL = 'all';

    public const TARGET_AGE_CLASS = 'age_class';

    public const TARGET_SQUAD = 'squad';

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly ScholarshipBillDiscount $scholarshipDiscount,
    ) {}

    /** @param array<string, mixed> $data */
    public function __invoke(User $user, array $data): FinanceBill
    {
        $this->assertCanCreate($user);
        $data = $this->normalizeTranslatedAttributes($data);

        $bill = DB::transaction(function () use ($user, $data): FinanceBill {
            $student = $this->studentQuery($user, $data)->first();
            $billType = $this->billType($user, $data);
            $this->assertManualBillType($billType);

            if ($student === null) {
                throw new ApiException('RESOURCE_NOT_FOUND', 'Student atau jenis tagihan tidak ditemukan', 404);
            }

            return $this->createBill((string) $user->tenant_id, $student, $billType, $data);
        });

        $this->notify($bill);

        return $bill;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Collection<int, FinanceBill>
     */
    public function createMany(User $user, array $data): Collection
    {
        $this->assertCanCreate($user);
        $data = $this->normalizeTranslatedAttributes($data);

        $students = $this->studentQuery($user, $data)->get();

        if ($students->isEmpty()) {
            throw new ApiException('NO_BILL_RECIPIENTS', 'Tidak ada siswa yang sesuai dengan penerima tagihan', 422);
        }

        $bills = DB::transaction(function () use ($user, $data, $students): Collection {
            $billType = $this->billType($user, $data);
            $this->assertManualBillType($billType);

            return $students->map(fn (Student $student): FinanceBill => $this->createBill((string) $user->tenant_id, $student, $billType, $data));
        });

        $bills->each(fn (FinanceBill $bill): FinanceBill => $this->notify($bill));

        return $bills;
    }

    public function createRecurringForStudent(
        BillType $billType,
        Student $student,
        string $periodKey,
        string $dueDate,
        ?TrainingPeriod $trainingPeriod,
        string $title,
    ): FinanceBill {
        try {
            $bill = DB::transaction(function () use ($billType, $student, $periodKey, $dueDate, $trainingPeriod, $title): FinanceBill {
                $existingBill = FinanceBill::query()
                    ->where('tenant_id', $billType->tenant_id)
                    ->where('student_id', $student->getKey())
                    ->where('bill_type_id', $billType->getKey())
                    ->where('period_key', $periodKey)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($existingBill !== null) {
                    return $existingBill;
                }

                $legacyBill = FinanceBill::query()
                    ->where('tenant_id', $billType->tenant_id)
                    ->where('student_id', $student->getKey())
                    ->where('bill_type_id', $billType->getKey())
                    ->whereNull('period_key')
                    ->whereDate('due_date', $dueDate)
                    ->where('status', '!=', 'cancelled')
                    ->first();

                if ($legacyBill !== null) {
                    return $legacyBill;
                }

                return $this->createBill((string) $billType->tenant_id, $student, $billType, [
                    'title' => $title,
                    'due_date' => $dueDate,
                    'training_period_id' => $trainingPeriod?->getKey(),
                    'period_key' => $periodKey,
                ]);
            });
        } catch (QueryException $exception) {
            $bill = FinanceBill::query()
                ->where('tenant_id', $billType->tenant_id)
                ->where('student_id', $student->getKey())
                ->where('bill_type_id', $billType->getKey())
                ->where('period_key', $periodKey)
                ->where('status', '!=', 'cancelled')
                ->first();

            if ($bill === null) {
                throw $exception;
            }
        }

        if ($bill->wasRecentlyCreated) {
            $this->notify($bill);
        }

        return $bill;
    }

    private function assertCanCreate(User $user): void
    {
        if (blank($user->tenant_id) || (! $user->hasRole('admin') && ! $user->hasPermission('finance_bill.create'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin membuat tagihan', 403);
        }
    }

    private function assertManualBillType(BillType $billType): void
    {
        if ($billType->billing_cycle !== 'one_time') {
            throw new ApiException(
                'RECURRING_BILL_TYPE_AUTOMATIC',
                'Jenis tagihan bersiklus diterbitkan otomatis. Pilih jenis tagihan sekali (non-siklus) untuk menerbitkan tagihan manual.',
                422,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Builder<Student>
     */
    private function studentQuery(User $user, array $data): Builder
    {
        $target = $data['recipient_type'] ?? self::TARGET_INDIVIDUAL;
        $query = Student::query()->where('tenant_id', $user->tenant_id);

        return match ($target) {
            self::TARGET_INDIVIDUAL => $query->whereKey($data['student_id'] ?? null),
            self::TARGET_ALL => $query,
            self::TARGET_AGE_CLASS => $query->whereHas('squadMemberships', function (Builder $membershipQuery) use ($user, $data): void {
                $membershipQuery
                    ->where('tenant_id', $user->tenant_id)
                    ->where('status', 'active')
                    ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery
                        ->where('tenant_id', $user->tenant_id)
                        ->where('age_class_id', $data['age_class_id'] ?? null));
            }),
            self::TARGET_SQUAD => $query->whereHas('squadMemberships', fn (Builder $membershipQuery): Builder => $membershipQuery
                ->where('tenant_id', $user->tenant_id)
                ->where('status', 'active')
                ->where('squad_id', $data['squad_id'] ?? null)
                ->whereHas('squad', fn (Builder $squadQuery): Builder => $squadQuery
                    ->where('tenant_id', $user->tenant_id))),
            default => throw new ApiException('INVALID_BILL_RECIPIENT', 'Penerima tagihan tidak valid', 422),
        };
    }

    /** @param array<string, mixed> $data */
    private function billType(User $user, array $data): BillType
    {
        $billType = BillType::query()
            ->where('tenant_id', $user->tenant_id)
            ->whereKey($data['bill_type_id'] ?? null)
            ->first();

        if ($billType === null) {
            throw new ApiException('RESOURCE_NOT_FOUND', 'Student atau jenis tagihan tidak ditemukan', 404);
        }

        return $billType;
    }

    /** @param array<string, mixed> $data */
    private function createBill(string $tenantId, Student $student, BillType $billType, array $data): FinanceBill
    {
        $amount = (float) $billType->default_amount;
        $membership = $student->squadMemberships()
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->with('squad')
            ->first();
        $squad = $membership?->getRelation('squad');
        $squadId = $membership?->getAttribute('squad_id');
        $ageClassId = $squad instanceof Squad ? $squad->getAttribute('age_class_id') : null;
        $override = StudentFeeOverride::query()
            ->where('tenant_id', $tenantId)
            ->where('student_id', $student->id)
            ->where('bill_type_id', $billType->id)
            ->where('is_active', true)
            ->where(fn (Builder $query): Builder => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', $data['due_date'] ?? now()->toDateString()))
            ->where(fn (Builder $query): Builder => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $data['due_date'] ?? now()->toDateString()))
            ->latest('starts_on')
            ->first();

        if ($override !== null && $override->amount !== null) {
            $amount = (float) $override->amount;
        } else {
            $rule = $membership === null ? null : BillingRule::query()
                ->where('tenant_id', $tenantId)
                ->where('bill_type_id', $billType->id)
                ->where('is_active', true)
                ->where(fn (Builder $query): Builder => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', $data['due_date'] ?? now()->toDateString()))
                ->where(fn (Builder $query): Builder => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $data['due_date'] ?? now()->toDateString()))
                ->where(function (Builder $query) use ($squadId, $ageClassId): void {
                    $query->where('squad_id', $squadId)
                        ->orWhere('age_class_id', $ageClassId);
                })
                ->orderByRaw('CASE WHEN squad_id IS NOT NULL THEN 1 ELSE 2 END')
                ->orderByDesc('starts_on')
                ->first();

            if ($rule !== null) {
                $amount = (float) $rule->amount;
            }
        }

        $discount = $this->scholarshipDiscount->discountFor(
            $tenantId,
            (string) $student->id,
            (string) $billType->id,
            $amount,
            (string) ($data['due_date'] ?? now()->toDateString()),
        );

        return FinanceBill::query()->create([
            'tenant_id' => $tenantId,
            'student_id' => $student->id,
            'bill_type_id' => $billType->id,
            'training_period_id' => $data['training_period_id'] ?? null,
            'period_key' => $data['period_key'] ?? null,
            'title' => $data['title'],
            'original_amount' => $amount,
            'discount_amount' => $discount,
            'amount_due' => max(round($amount - $discount, 2), 0),
            'issued_at' => now(),
            'due_date' => $data['due_date'] ?? null,
            'status' => $this->scholarshipDiscount->statusFor($amount, $discount, 'issued'),
            'notes' => $data['notes'] ?? null,
        ]);
    }

    private function notify(FinanceBill $bill): FinanceBill
    {
        $student = $bill->load('student.user')->getRelation('student');

        if ($student instanceof Student && $student->getRelation('user') instanceof User) {
            $user = $student->getRelation('user');
            $isCoveredByScholarship = $bill->status === 'paid' && (float) $bill->discount_amount > 0;

            $this->notifications->create(
                $user,
                'finance_bill_issued',
                ['id' => 'Tagihan baru', 'en' => 'New bill'],
                $isCoveredByScholarship
                    ? ['id' => 'Tagihan ' . $bill->title_id . ' ditanggung penuh oleh beasiswa. Tidak ada yang perlu dibayar.', 'en' => 'The bill ' . $bill->title_id . ' is fully covered by a scholarship. Nothing needs to be paid.']
                    : ['id' => 'Tagihan baru telah diterbitkan: ' . $bill->title_id . '.', 'en' => 'A new bill has been issued: ' . $bill->title_id . '.'],
                ['finance_bill_id' => (string) $bill->id, 'status' => $bill->status, 'amount_due' => (string) $bill->amount_due],
                $bill,
            );
        }

        return $bill;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeTranslatedAttributes(array $data): array
    {
        foreach (['title', 'notes'] as $attribute) {
            $localizedAttribute = $attribute . '_id';

            if (array_key_exists($localizedAttribute, $data) && ! array_key_exists($attribute, $data)) {
                $data[$attribute] = $data[$localizedAttribute];
            }

            unset($data[$localizedAttribute]);
        }

        return $data;
    }
}
