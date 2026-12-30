<?php

use App\Actions\Finance\CreateFinanceBill;
use App\Filament\App\Pages\ScholarshipStudents;
use App\Filament\App\Resources\Scholarships\Pages\ManageScholarships;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Scholarship;
use App\Models\ScholarshipBillType;
use App\Models\StudentScholarship;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $this->student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id])->student;
    $this->billType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'default_amount' => 500000, 'billing_cycle' => 'one_time']);
    $this->unpaidBill = fn (array $attributes = []): FinanceBill => FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->student->id,
        'bill_type_id' => $this->billType->id,
        'original_amount' => 500000,
        'discount_amount' => 0,
        'amount_due' => 500000,
        'due_date' => now()->addWeek()->toDateString(),
        'status' => 'issued',
        ...$attributes,
    ]);
    $this->assignScholarship = fn (Scholarship $scholarship, array $attributes = []): StudentScholarship => StudentScholarship::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $this->student->id,
        'scholarship_id' => $scholarship->id,
        'starts_on' => now()->subMonth()->toDateString(),
        'ends_on' => null,
        'is_active' => true,
        ...$attributes,
    ]);
});

test('assigning a scholarship reduces the unpaid bills a student already has', function (string $discountType, ?int $discountValue, float $expectedDiscount, string $expectedStatus): void {
    $bill = ($this->unpaidBill)();
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => $discountType, 'discount_value' => $discountValue]);

    ($this->assignScholarship)($scholarship);

    $bill->refresh();

    expect((float) $bill->original_amount)->toBe(500000.0)
        ->and((float) $bill->discount_amount)->toBe($expectedDiscount)
        ->and((float) $bill->amount_due)->toBe(500000.0 - $expectedDiscount)
        ->and($bill->status)->toBe($expectedStatus);
})->with([
    'percentage' => ['percentage', 25, 125000.0, 'issued'],
    'fixed amount' => ['fixed', 150000, 150000.0, 'issued'],
    'fixed amount larger than the bill' => ['fixed', 900000, 500000.0, 'paid'],
    'full scholarship' => ['full', null, 500000.0, 'paid'],
]);

test('assigning a scholarship from the scholarship students page reduces the unpaid bill', function (): void {
    $bill = ($this->unpaidBill)();
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 50]);
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ScholarshipStudents::class)
        ->callAction('assignScholarshipToStudent', [
            'student_id' => $this->student->id,
            'scholarship_id' => $scholarship->id,
            'starts_on' => now()->subMonth()->toDateString(),
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    expect((float) $bill->refresh()->amount_due)->toBe(250000.0)
        ->and((float) $bill->discount_amount)->toBe(250000.0);
});

test('removing or deactivating a scholarship restores the full amount on unpaid bills', function (): void {
    $bill = ($this->unpaidBill)();
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 20]);
    $studentScholarship = ($this->assignScholarship)($scholarship);

    expect((float) $bill->refresh()->amount_due)->toBe(400000.0);

    $studentScholarship->update(['is_active' => false]);
    expect((float) $bill->refresh()->amount_due)->toBe(500000.0)
        ->and((float) $bill->discount_amount)->toBe(0.0);

    $studentScholarship->update(['is_active' => true]);
    expect((float) $bill->refresh()->amount_due)->toBe(400000.0);

    $studentScholarship->delete();
    expect((float) $bill->refresh()->amount_due)->toBe(500000.0);
});

test('changing the scholarship discount or deactivating the scholarship updates unpaid bills', function (): void {
    $bill = ($this->unpaidBill)();
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'fixed', 'discount_value' => 100000]);
    ($this->assignScholarship)($scholarship);

    $scholarship->update(['discount_type' => 'percentage', 'discount_value' => 10]);
    expect((float) $bill->refresh()->amount_due)->toBe(450000.0);

    $scholarship->update(['is_active' => false]);
    expect((float) $bill->refresh()->amount_due)->toBe(500000.0);
});

test('lowering or removing a full scholarship reopens the bill it settled', function (): void {
    $bill = ($this->unpaidBill)();
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full']);
    $studentScholarship = ($this->assignScholarship)($scholarship);

    expect($bill->refresh()->status)->toBe('paid')
        ->and((float) $bill->amount_due)->toBe(0.0);

    $scholarship->update(['discount_type' => 'percentage', 'discount_value' => 50]);

    expect($bill->refresh()->status)->toBe('issued')
        ->and((float) $bill->discount_amount)->toBe(250000.0)
        ->and((float) $bill->amount_due)->toBe(250000.0);

    $scholarship->update(['discount_type' => 'full', 'discount_value' => null]);
    expect($bill->refresh()->status)->toBe('paid');

    $studentScholarship->delete();

    expect($bill->refresh()->status)->toBe('issued')
        ->and((float) $bill->discount_amount)->toBe(0.0)
        ->and((float) $bill->amount_due)->toBe(500000.0);
});

test('editing a scholarship keeps its percentage and rupiah values as entered', function (string $discountType, int $discountValue): void {
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => $discountType, 'discount_value' => $discountValue]);
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ManageScholarships::class)
        ->mountAction(TestAction::make('edit')->table($scholarship))
        ->assertSchemaStateSet(['discount_value' => (string) $discountValue], 'mountedActionSchema0')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect((float) $scholarship->refresh()->discount_value)->toBe((float) $discountValue);
})->with([
    'percentage' => ['percentage', 50],
    'fixed rupiah' => ['fixed', 150000],
]);

test('a percentage scholarship accepts a decimal value', function (): void {
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ManageScholarships::class)
        ->callAction('create', [
            'name' => 'Beasiswa Setengah Lebih',
            'discount_type' => 'percentage',
            'discount_value' => '12.5',
            'applies_to_all_bill_types' => true,
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    expect((float) Scholarship::query()->where('name', 'Beasiswa Setengah Lebih')->value('discount_value'))->toBe(12.5);
});

test('only bills due within the scholarship period are discounted', function (): void {
    $billBeforePeriod = ($this->unpaidBill)(['due_date' => now()->subMonths(2)->toDateString(), 'status' => 'overdue']);
    $billInPeriod = ($this->unpaidBill)(['due_date' => now()->addWeek()->toDateString()]);
    $billAfterPeriod = ($this->unpaidBill)(['due_date' => now()->addMonths(3)->toDateString()]);
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full']);

    ($this->assignScholarship)($scholarship, [
        'starts_on' => now()->subMonth()->toDateString(),
        'ends_on' => now()->addMonth()->toDateString(),
    ]);

    expect((float) $billBeforePeriod->refresh()->amount_due)->toBe(500000.0)
        ->and($billBeforePeriod->status)->toBe('overdue')
        ->and((float) $billInPeriod->refresh()->amount_due)->toBe(0.0)
        ->and($billInPeriod->status)->toBe('paid')
        ->and((float) $billAfterPeriod->refresh()->amount_due)->toBe(500000.0);
});

test('bills with payments, pending payment submissions, or a final status are left untouched', function (): void {
    $paymentMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id]);
    $partiallyPaidBill = ($this->unpaidBill)(['status' => 'partially_paid']);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $partiallyPaidBill->id,
        'payment_attempt_id' => FinancePaymentAttempt::factory()->create([
            'tenant_id' => $this->tenant->id,
            'finance_bill_id' => $partiallyPaidBill->id,
            'payment_method_id' => $paymentMethod->id,
            'status' => 'paid',
        ])->id,
        'amount_paid' => 100000,
    ]);
    $pendingBill = ($this->unpaidBill)();
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $pendingBill->id,
        'payment_method_id' => $paymentMethod->id,
        'status' => 'pending',
    ]);
    $paidBill = ($this->unpaidBill)(['status' => 'paid']);
    $cancelledBill = ($this->unpaidBill)(['status' => 'cancelled']);
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 50]);

    ($this->assignScholarship)($scholarship);

    foreach ([$partiallyPaidBill, $pendingBill, $paidBill, $cancelledBill] as $bill) {
        expect((float) $bill->refresh()->amount_due)->toBe(500000.0)
            ->and((float) $bill->discount_amount)->toBe(0.0);
    }
});

test('new bills use the largest valid scholarship and ignore inactive or expired ones', function (): void {
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'fixed', 'discount_value' => 50000]));
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 30]));
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full', 'is_active' => false]));
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full']), [
        'starts_on' => now()->subYear()->toDateString(),
        'ends_on' => now()->subMonths(6)->toDateString(),
    ]);

    $bill = app(CreateFinanceBill::class)($this->admin, [
        'student_id' => $this->student->id,
        'bill_type_id' => $this->billType->id,
        'title' => 'Iuran',
        'due_date' => now()->addWeek()->toDateString(),
    ]);

    expect((float) $bill->discount_amount)->toBe(150000.0)
        ->and((float) $bill->amount_due)->toBe(350000.0)
        ->and($bill->status)->toBe('issued');
});

test('a new bill fully covered by a scholarship is settled immediately', function (): void {
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full']));

    $bill = app(CreateFinanceBill::class)($this->admin, [
        'student_id' => $this->student->id,
        'bill_type_id' => $this->billType->id,
        'title' => 'Iuran',
        'due_date' => now()->addWeek()->toDateString(),
    ]);

    expect((float) $bill->amount_due)->toBe(0.0)
        ->and((float) $bill->discount_amount)->toBe(500000.0)
        ->and($bill->status)->toBe('paid');
});

test('a scholarship linked to specific bill types only discounts those bill types', function (): void {
    $otherBillType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'default_amount' => 500000, 'billing_cycle' => 'one_time']);
    $coveredBill = ($this->unpaidBill)();
    $uncoveredBill = ($this->unpaidBill)(['bill_type_id' => $otherBillType->id]);
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full']);
    $scholarship->billTypes()->attach($this->billType->id, ['tenant_id' => $this->tenant->id]);

    ($this->assignScholarship)($scholarship);

    expect((float) $coveredBill->refresh()->amount_due)->toBe(0.0)
        ->and((float) $uncoveredBill->refresh()->amount_due)->toBe(500000.0);
});

test('the backfill migration discounts unpaid bills issued before the scholarship existed', function (): void {
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 40]);
    StudentScholarship::withoutEvents(fn (): StudentScholarship => ($this->assignScholarship)($scholarship));
    $bill = ($this->unpaidBill)();

    expect((float) $bill->amount_due)->toBe(500000.0);

    (require database_path('migrations/2026_12_30_151345_apply_scholarship_discounts_to_unpaid_finance_bills.php'))->up();

    expect((float) $bill->refresh()->amount_due)->toBe(300000.0)
        ->and((float) $bill->discount_amount)->toBe(200000.0);
});

test('percentage discounts are rounded to whole rupiah so the bill can still be paid by QRIS', function (): void {
    $bill = ($this->unpaidBill)(['original_amount' => 155555, 'amount_due' => 155555]);

    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 33]));

    expect((float) $bill->refresh()->discount_amount)->toBe(51333.0)
        ->and((float) $bill->amount_due)->toBe(104222.0);
});

test('the student PWA API reports the discounted bill and outstanding amounts', function (): void {
    $bill = ($this->unpaidBill)();
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 25]));
    $token = $this->student->user->createToken('scholarship-test')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/summary')
        ->assertOk()
        ->assertJsonPath('data.total_amount', 375000)
        ->assertJsonPath('data.total_outstanding', 375000);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id)
        ->assertOk()
        ->assertJsonPath('data.original_amount', 500000)
        ->assertJsonPath('data.discount_amount', 125000)
        ->assertJsonPath('data.amount_due', 375000)
        ->assertJsonPath('data.outstanding_amount', 375000)
        ->assertJsonPath('data.status_code', 'issued');
});

test('a bill fully covered by a scholarship is not payable or outstanding in the student PWA API', function (): void {
    config(['finance.offline_payments_enabled' => true]);
    $bill = ($this->unpaidBill)();
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full']));
    $token = $this->student->user->createToken('scholarship-test')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/summary')
        ->assertOk()
        ->assertJsonPath('data.total_outstanding', 0)
        ->assertJsonPath('data.status_counts.paid', 1);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id)
        ->assertOk()
        ->assertJsonPath('data.amount_due', 0)
        ->assertJsonPath('data.outstanding_amount', 0)
        ->assertJsonPath('data.status_code', 'paid');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 500000,
            'payment_method_id' => PaymentMethod::query()->where('tenant_id', $this->tenant->id)->value('id'),
        ])
        ->assertConflict()
        ->assertJsonPath('error_code', 'BILL_ALREADY_PAID');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/receipt')
        ->assertOk();
});

test('the student is told when a new bill is fully covered by a scholarship', function (): void {
    ($this->assignScholarship)(Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'full']));

    $bill = app(CreateFinanceBill::class)($this->admin, [
        'student_id' => $this->student->id,
        'bill_type_id' => $this->billType->id,
        'title' => 'Iuran Januari',
        'due_date' => now()->addWeek()->toDateString(),
    ]);

    $notification = Notification::query()
        ->where('user_id', $this->student->user->id)
        ->where('type', 'finance_bill_issued')
        ->latest()
        ->first();

    expect($bill->status)->toBe('paid')
        ->and(data_get($notification?->message, 'id'))->toContain('ditanggung penuh oleh beasiswa');
});

test('admins can limit a scholarship to selected bill types and switch it back to all bill types', function (): void {
    $otherBillType = BillType::factory()->create(['tenant_id' => $this->tenant->id, 'billing_cycle' => 'one_time']);
    $coveredBill = ($this->unpaidBill)();
    $uncoveredBill = ($this->unpaidBill)(['bill_type_id' => $otherBillType->id]);
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ManageScholarships::class)
        ->callAction('create', [
            'name' => 'Beasiswa SPP',
            'discount_type' => 'full',
            'applies_to_all_bill_types' => false,
            'billTypes' => [$this->billType->id],
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $scholarship = Scholarship::query()->where('tenant_id', $this->tenant->id)->where('name', 'Beasiswa SPP')->firstOrFail();

    expect(ScholarshipBillType::query()->where('scholarship_id', $scholarship->id)->pluck('bill_type_id')->all())->toBe([$this->billType->id])
        ->and(ScholarshipBillType::query()->where('scholarship_id', $scholarship->id)->value('tenant_id'))->toBe($this->tenant->id);

    ($this->assignScholarship)($scholarship);

    expect((float) $coveredBill->refresh()->amount_due)->toBe(0.0)
        ->and((float) $uncoveredBill->refresh()->amount_due)->toBe(500000.0);

    Livewire::test(ManageScholarships::class)
        ->mountAction(TestAction::make('edit')->table($scholarship))
        ->assertSchemaStateSet(['applies_to_all_bill_types' => false, 'billTypes' => [$this->billType->id]], 'mountedActionSchema0')
        ->setActionData(['applies_to_all_bill_types' => true])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(ScholarshipBillType::query()->where('scholarship_id', $scholarship->id)->exists())->toBeFalse()
        ->and((float) $uncoveredBill->refresh()->amount_due)->toBe(0.0);
});

test('the bill type picker lists only this SSB bill types without a DISTINCT query that PostgreSQL rejects for json columns', function (): void {
    BillType::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Iuran Turnamen']);
    BillType::factory()->create(['tenant_id' => Tenant::factory()->create()->id, 'name' => 'Iuran SSB Lain']);
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $billTypeQueries = [];
    DB::listen(function (QueryExecuted $query) use (&$billTypeQueries): void {
        if (str_contains($query->sql, '"bill_types"')) {
            $billTypeQueries[] = $query->sql;
        }
    });

    $page = Livewire::test(ManageScholarships::class)
        ->mountAction('create')
        ->setActionData(['applies_to_all_bill_types' => false]);
    $html = implode("\n", $page->effects['partials'] ?? []) . "\n" . $page->html();

    expect($html)->toContain('Iuran Turnamen')
        ->and($html)->not->toContain('Iuran SSB Lain')
        ->and(collect($billTypeQueries)->filter(fn (string $sql): bool => str_contains(strtolower($sql), 'distinct'))->all())->toBe([]);
});

test('limiting a scholarship to specific bill types requires at least one bill type', function (): void {
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ManageScholarships::class)
        ->callAction('create', [
            'name' => 'Beasiswa Tanpa Jenis',
            'discount_type' => 'full',
            'applies_to_all_bill_types' => false,
            'billTypes' => [],
            'is_active' => true,
        ])
        ->assertHasActionErrors(['billTypes' => 'required']);
});

test('the scholarship list shows which bill types each scholarship covers', function (): void {
    $allBillTypes = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beasiswa Umum']);
    $limited = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beasiswa Terbatas']);
    $limited->syncCoveredBillTypes([$this->billType->id]);
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ManageScholarships::class)
        ->assertTableColumnStateSet('covered_bill_types', ['Semua jenis tagihan'], $allBillTypes)
        ->assertTableColumnStateSet('covered_bill_types', [$this->billType->name], $limited);
});

test('admins can activate, edit, and remove a student scholarship from the scholarship students table', function (): void {
    $bill = ($this->unpaidBill)();
    $scholarship = Scholarship::factory()->create(['tenant_id' => $this->tenant->id, 'discount_type' => 'percentage', 'discount_value' => 50]);
    $studentScholarship = ($this->assignScholarship)($scholarship, ['is_active' => false]);
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    expect((float) $bill->refresh()->amount_due)->toBe(500000.0);

    Livewire::test(ScholarshipStudents::class)
        ->assertActionVisible(TestAction::make('editStudentScholarship')->table($studentScholarship))
        ->callAction(TestAction::make('editStudentScholarship')->table($studentScholarship), [
            'scholarship_id' => $scholarship->id,
            'starts_on' => now()->subMonth()->toDateString(),
            'is_active' => true,
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Beasiswa siswa diperbarui');

    expect($studentScholarship->refresh()->is_active)->toBeTrue()
        ->and((float) $bill->refresh()->amount_due)->toBe(250000.0);

    Livewire::test(ScholarshipStudents::class)
        ->callAction(TestAction::make('deleteStudentScholarship')->table($studentScholarship))
        ->assertNotified('Beasiswa siswa dihapus');

    expect(StudentScholarship::query()->whereKey($studentScholarship->id)->exists())->toBeFalse()
        ->and((float) $bill->refresh()->amount_due)->toBe(500000.0);
});
