<?php

use App\Actions\Training\SaveTrainingPeriod;
use App\Models\AgeClass;
use App\Models\BillingRule;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentFeeOverride;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\TrainingPeriod;
use App\Models\User;
use App\Services\RecurringFinanceBillIssuer;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-10-10 12:00:00'));
    $this->tenant = Tenant::factory()->create();
    $this->trainingPeriod = TrainingPeriod::factory()->active()->create([
        'tenant_id' => $this->tenant->id,
        'start_date' => now()->startOfMonth(),
        'end_date' => now()->startOfMonth()->addMonthsNoOverflow(4)->subDay(),
    ]);
});

test('recurring bills are issued once per cycle to active students and one-time types are skipped', function (): void {
    $activeStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $inactiveStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $inactiveStudent->student->update(['player_status' => 'inactive']);

    $fourMonthly = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Iuran Akademik',
        'billing_cycle' => 'four_monthly',
    ]);
    BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'one_time',
    ]);

    app(RecurringFinanceBillIssuer::class)->syncBillType($fourMonthly);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();
    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    expect(FinanceBill::query()->where('bill_type_id', $fourMonthly->id)->count())->toBe(1)
        ->and(FinanceBill::query()->where('bill_type_id', $fourMonthly->id)->first()->student_id)->toBe($activeStudent->student->id)
        ->and(FinanceBill::query()->where('bill_type_id', $fourMonthly->id)->first()->period_key)->toBe('four-month-' . now()->year . '-' . (int) ceil(now()->month / 4))
        ->and(FinanceBill::query()->where('bill_type_id', $fourMonthly->id)->first()->training_period_id)->toBe($this->trainingPeriod->id)
        ->and(FinanceBill::query()->whereHas('billType', fn ($query) => $query->where('billing_cycle', 'one_time'))->count())->toBe(0);
});

test('scheduled recurring issuance does not assign new students before explicit synchronization', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->exists())->toBeFalse();

    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->exists())->toBeTrue();
});

test('recurring issuance reuses a legacy bill with the same due date when it has no period key', function (): void {
    $this->travelTo(now()->startOfMonth()->addDays(18)->setTime(12, 0));

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'due_day' => 10,
    ]);
    $dueDate = now()->addMonth()->startOfMonth()->addDays(9)->toDateString();

    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'bill_type_id' => $billType->id,
        'period_key' => null,
        'due_date' => $dueDate,
    ]);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->count())->toBe(1)
        ->and(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->first()->period_key)->toBeNull();
});

test('recurring bill uses its cycle interval and configured due day independently of academic periods', function (): void {
    $user = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'four_monthly',
    ]);

    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();
    $bill = FinanceBill::query()->where('bill_type_id', $billType->id)->firstOrFail();
    $paymentAttempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
    ]);
    $payment = FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $paymentAttempt->id,
    ]);

    $dueDay = (int) $billType->due_day;

    $periodStartMonth = (int) (floor((now()->month - 1) / 4) * 4 + 1);
    $expectedDueDate = now()->setMonth($periodStartMonth)->startOfMonth()->addMonths(4)->subDay()->startOfMonth()->setDay($dueDay)->toDateString();

    expect($bill->period_key)->toBe('four-month-' . now()->year . '-' . (int) ceil(now()->month / 4))
        ->and($bill->training_period_id)->toBe($this->trainingPeriod->id)
        ->and($bill->due_date?->toDateString())->toBe($expectedDueDate)
        ->and($bill->student_id)->toBe($user->student->id)
        ->and($payment->financeBill->training_period_id)->toBe($this->trainingPeriod->id);
});

test('calendar cycle can automatically use the last day of the month', function (): void {
    $this->travelTo(Carbon::parse('2028-02-10 12:00:00'));

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'due_date_mode' => BillType::DUE_DATE_MODE_PERIOD_END,
    ]);

    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    $bill = FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->firstOrFail();

    expect($bill->due_date?->toDateString())->toBe('2028-02-29');
});

test('student join-date cycle mode calculates each students next due date from their join date', function (): void {
    $this->travelTo(Carbon::parse('2026-10-19 12:00:00'));

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $student->student->update(['join_date' => '2026-09-12']);
    $secondStudent = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $secondStudent->student->update(['join_date' => '2026-10-05']);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'cycle_mode' => BillType::CYCLE_MODE_JOIN_DATE,
    ]);

    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    $bill = FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->student->id)->firstOrFail();
    $secondBill = FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $secondStudent->student->id)->firstOrFail();

    expect($bill->period_key)->toBe('join-20260912-cycle-2')
        ->and($bill->due_date?->toDateString())->toBe('2026-11-12')
        ->and($bill->title_id)->toContain('Jatuh tempo 12 Nov 2026')
        ->and($secondBill->period_key)->toBe('join-20261005-cycle-1')
        ->and($secondBill->due_date?->toDateString())->toBe('2026-11-05');
});

test('students receive the most specific matching cycle with an individual due day override', function (): void {
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'U15-CYCLE', 'age' => 15]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $studentWithSpecificCycle = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $studentWithDefaultCycle = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);

    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentWithSpecificCycle->student->id,
        'squad_id' => $squad->id,
    ]);

    $defaultCycle = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'due_day' => 5,
    ]);
    $ageCycle = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'quarterly',
        'recipient_type' => 'age_class',
        'recipient_ids' => [$ageClass->id],
        'due_day' => 15,
    ]);
    StudentFeeOverride::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentWithSpecificCycle->student->id,
        'bill_type_id' => $ageCycle->id,
        'amount' => null,
        'due_day' => 20,
    ]);

    app(RecurringFinanceBillIssuer::class)->syncBillType($defaultCycle);
    app(RecurringFinanceBillIssuer::class)->syncBillType($ageCycle);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    $specificBill = FinanceBill::query()->where('student_id', $studentWithSpecificCycle->student->id)->firstOrFail();
    $defaultBill = FinanceBill::query()->where('student_id', $studentWithDefaultCycle->student->id)->firstOrFail();

    expect($specificBill->bill_type_id)->toBe($ageCycle->id)
        ->and($specificBill->period_key)->toStartWith('quarter-')
        ->and($specificBill->due_date?->toDateString())->toBe(now()->addMonths(2)->endOfMonth()->setDay(20)->toDateString())
        ->and($defaultBill->bill_type_id)->toBe($defaultCycle->id)
        ->and($defaultBill->period_key)->toBe('month-' . now()->addMonth()->format('Y-m'))
        ->and($defaultBill->due_date?->toDateString())->toBe(now()->addMonth()->endOfMonth()->setDay(5)->toDateString());
});

test('a recurring cycle assigned to selected students includes students without team memberships', function (): void {
    $target = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $other = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'monthly',
        'recipient_type' => 'student',
        'recipient_ids' => [$target->student->id],
    ]);

    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->pluck('student_id')->all())
        ->toBe([$target->student->id])
        ->and(FinanceBill::query()->where('student_id', $other->student->id)->exists())->toBeFalse();
});

test('single recurring type covers every active student and uses age-specific billing rule amounts', function (): void {
    $ageFifteen = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U15-RECURRING',
        'age' => 15,
    ]);
    $ageSixteen = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'U16-RECURRING',
        'age' => 16,
    ]);
    $squadFifteen = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageFifteen->id,
    ]);
    $squadSixteen = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $ageSixteen->id,
    ]);
    $studentFifteen = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $studentSixteen = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentFifteen->student->id,
        'squad_id' => $squadFifteen->id,
    ]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentSixteen->student->id,
        'squad_id' => $squadSixteen->id,
    ]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'default_amount' => 5000,
    ]);
    BillingRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'bill_type_id' => $billType->id,
        'age_class_id' => $ageFifteen->id,
        'amount' => 9000,
    ]);
    BillingRule::factory()->create([
        'tenant_id' => $this->tenant->id,
        'bill_type_id' => $billType->id,
        'age_class_id' => $ageSixteen->id,
        'amount' => 12000,
    ]);

    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);

    $this->artisan('finance:bills:generate-recurring')->assertSuccessful();

    $bills = FinanceBill::query()->where('bill_type_id', $billType->id)->get();

    expect($bills)->toHaveCount(2)
        ->and((float) $bills->firstWhere('student_id', $studentFifteen->student->id)->original_amount)->toBe(9000.0)
        ->and((float) $bills->firstWhere('student_id', $studentSixteen->student->id)->original_amount)->toBe(12000.0);
});

test('a newly activated student receives recurring bills only after explicit synchronization', function (): void {
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
    ]);

    $student->update(['registration_status' => 'accepted', 'player_status' => 'active']);

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->id)->count())->toBe(0);

    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->id)->count())->toBe(1);
});

test('creating a new academic period does not duplicate bills within the current recurring cycle', function (): void {
    $billType = BillType::factory()->create(['tenant_id' => $this->tenant->id]);
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'squad_id' => $squad->id,
    ]);
    $student->update(['registration_status' => 'accepted', 'player_status' => 'active']);
    app(RecurringFinanceBillIssuer::class)->syncBillType($billType);
    $adminRole = Role::query()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'admin',
        'name' => 'Administrator',
        'is_system' => true,
    ]);
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach($adminRole);

    app(SaveTrainingPeriod::class)($admin, [
        'name' => 'Akademik 2026 B',
        'start_date' => $this->trainingPeriod->end_date->copy()->addDay()->toDateString(),
    ]);

    $newPeriod = TrainingPeriod::query()->where('name', 'Akademik 2026 B')->firstOrFail();

    expect(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->id)->count())->toBe(1)
        ->and(FinanceBill::query()->where('bill_type_id', $billType->id)->where('student_id', $student->id)->first()->training_period_id)->toBe($this->trainingPeriod->id)
        ->and($newPeriod->id)->not->toBe($this->trainingPeriod->id);
});
