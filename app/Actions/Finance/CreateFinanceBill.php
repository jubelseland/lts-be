<?php

namespace App\Actions\Finance;

use App\Exceptions\ApiException;
use App\Models\BillingRule;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\Scholarship;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final class CreateFinanceBill
{
    public const TARGET_INDIVIDUAL = 'individual';

    public const TARGET_ALL = 'all';

    public const TARGET_AGE_CLASS = 'age_class';

    public const TARGET_SQUAD = 'squad';

    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /** @param array<string, mixed> $data */
    public function __invoke(User $user, array $data): FinanceBill
    {
        $this->assertCanCreate($user);

        $bill = DB::transaction(function () use ($user, $data): FinanceBill {
            $student = $this->studentQuery($user, $data)->first();
            $billType = $this->billType($user, $data);

            if ($student === null) {
                throw new ApiException('RESOURCE_NOT_FOUND', 'Student atau jenis tagihan tidak ditemukan', 404);
            }

            return $this->createBill($user, $student, $billType, $data);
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

        $students = $this->studentQuery($user, $data)->get();

        if ($students->isEmpty()) {
            throw new ApiException('NO_BILL_RECIPIENTS', 'Tidak ada siswa yang sesuai dengan penerima tagihan', 422);
        }

        $bills = DB::transaction(function () use ($user, $data, $students): Collection {
            $billType = $this->billType($user, $data);

            return $students->map(fn (Student $student): FinanceBill => $this->createBill($user, $student, $billType, $data));
        });

        $bills->each(fn (FinanceBill $bill): FinanceBill => $this->notify($bill));

        return $bills;
    }

    private function assertCanCreate(User $user): void
    {
        if (blank($user->tenant_id) || (! $user->hasRole('admin') && ! $user->hasPermission('finance_bill.create'))) {
            throw new ApiException('FORBIDDEN_PERMISSION', 'Anda tidak memiliki izin membuat tagihan', 403);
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
                ->where('squad_id', $data['squad_id'] ?? null)),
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
    private function createBill(User $user, Student $student, BillType $billType, array $data): FinanceBill
    {
        $amount = (float) $billType->default_amount;
        $membership = $student->squadMemberships()
            ->where('tenant_id', $user->tenant_id)
            ->where('status', 'active')
            ->with('squad')
            ->first();
        $squad = $membership?->getRelation('squad');
        $squadId = $membership?->getAttribute('squad_id');
        $ageClassId = $squad instanceof Squad ? $squad->getAttribute('age_class_id') : null;
        $override = StudentFeeOverride::query()
            ->where('tenant_id', $user->tenant_id)
            ->where('student_id', $student->id)
            ->where('bill_type_id', $billType->id)
            ->where('is_active', true)
            ->first();

        if ($override !== null) {
            $amount = (float) $override->amount;
        } else {
            $rule = $membership === null ? null : BillingRule::query()
                ->where('tenant_id', $user->tenant_id)
                ->where('bill_type_id', $billType->id)
                ->where('is_active', true)
                ->where(function (Builder $query) use ($squadId, $ageClassId): void {
                    $query->where('squad_id', $squadId)
                        ->orWhere('age_class_id', $ageClassId);
                })
                ->orderByRaw('CASE WHEN squad_id IS NOT NULL THEN 1 ELSE 2 END')
                ->first();

            if ($rule !== null) {
                $amount = (float) $rule->amount;
            }
        }

        $discount = 0.0;
        $scholarship = $student->scholarships()->where('is_active', true)->with('scholarship')->first();
        $scholarshipModel = $scholarship?->getRelation('scholarship');

        if ($scholarshipModel instanceof Scholarship) {
            $discount = match ((string) $scholarshipModel->getAttribute('discount_type')) {
                'full' => $amount,
                'percentage' => $amount * ((float) $scholarshipModel->getAttribute('discount_value') / 100),
                'fixed' => (float) $scholarshipModel->getAttribute('discount_value'),
                default => 0.0,
            };
        }

        return FinanceBill::query()->create([
            'tenant_id' => $user->tenant_id,
            'student_id' => $student->id,
            'bill_type_id' => $billType->id,
            'title' => $data['title'],
            'original_amount' => $amount,
            'discount_amount' => min($discount, $amount),
            'amount_due' => max($amount - $discount, 0),
            'issued_at' => now(),
            'due_date' => $data['due_date'] ?? null,
            'status' => 'issued',
            'notes' => $data['notes'] ?? null,
        ]);
    }

    private function notify(FinanceBill $bill): FinanceBill
    {
        $student = $bill->load('student.user')->getRelation('student');

        if ($student instanceof Student && $student->getRelation('user') instanceof User) {
            $user = $student->getRelation('user');

            $this->notifications->create(
                $user,
                'finance_bill_issued',
                ['id' => 'Tagihan baru', 'en' => 'New bill'],
                ['id' => 'Tagihan baru telah diterbitkan: ' . $bill->title . '.', 'en' => 'A new bill has been issued: ' . $bill->title . '.'],
                ['finance_bill_id' => (string) $bill->id, 'status' => $bill->status, 'amount_due' => (string) $bill->amount_due],
                $bill,
            );
        }

        return $bill;
    }
}
