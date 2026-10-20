<?php

use App\Actions\Finance\CreateFinancePaymentAttempt;
use App\Exports\FinancePaymentAttemptExport;
use App\Exports\FinancePaymentExport;
use App\Filament\App\Resources\FinanceBills\Pages\ViewFinanceBill;
use App\Filament\App\Resources\FinanceBills\RelationManagers\PaymentAttemptsRelationManager;
use App\Filament\App\Resources\FinancePaymentAttempts\FinancePaymentAttemptResource;
use App\Filament\App\Resources\FinancePaymentAttempts\Pages\ManageFinancePaymentAttempts;
use App\Filament\App\Resources\FinancePayments\FinancePaymentResource;
use App\Filament\App\Resources\FinancePayments\Pages\ManageFinancePayments;
use App\Filament\App\Widgets\FinancePaymentAttemptSummaryStats;
use App\Filament\App\Widgets\FinancePaymentSummaryStats;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'admin')
        ->value('id'));
    $this->actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
});

test('payment history provides a date range sidebar filter and summary cards', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Pembayaran']);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'title' => 'Iuran September',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
    ]);
    $inside = FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'amount_paid' => 450000,
        'fee_amount' => 5000,
        'paid_at' => '2026-09-10 10:00:00',
        'settled_at' => '2026-09-10 10:05:00',
    ]);

    $query = FinancePaymentResource::getEloquentQuery();
    FinancePaymentResource::applyDateRangeFilter($query, [
        'date_from' => '2026-09-01',
        'date_until' => '2026-09-30',
    ]);
    $dateRangeFields = FinancePaymentResource::dateRangeFilter()->getFormSchema();

    $component = Livewire::actingAs($this->admin)
        ->test(ManageFinancePayments::class)
        ->assertTableFilterExists('date_range')
        ->assertCanSeeTableRecords([$inside]);

    $this->get('/app/finance-payments')
        ->assertOk()
        ->assertSee('Total transaksi')
        ->assertSee('Export Excel');

    expect($query->pluck('id')->all())
        ->toBe([$inside->id])
        ->and($dateRangeFields[0]->isNative())
        ->toBeTrue()
        ->and($dateRangeFields[1]->isNative())
        ->toBeTrue()
        ->and($component->instance()->getTable()->getFiltersFormWidth())
        ->toBe(Width::Medium)
        ->and($component->instance()->getTable()->getFilters()['date_range']->getColumns())
        ->toBe(2)
        ->and($component->instance()->getTable()->getDefaultGroup()?->getId())
        ->toBe('financeBill.student.name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())
        ->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())
        ->toBeTrue();
});

test('payment history and verification eager load every relationship used by their tables', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $method = PaymentMethod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'transfer')
        ->firstOrFail();
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => $method->id,
    ]);
    $payment = FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
    ]);

    $attemptRecord = FinancePaymentAttemptResource::getEloquentQuery()
        ->whereKey($attempt->getKey())
        ->firstOrFail();
    $paymentRecord = FinancePaymentResource::getEloquentQuery()
        ->whereKey($payment->getKey())
        ->firstOrFail();

    expect($attemptRecord->relationLoaded('financeBill'))->toBeTrue()
        ->and($attemptRecord->financeBill?->relationLoaded('student'))->toBeTrue()
        ->and($attemptRecord->relationLoaded('paymentMethod'))->toBeTrue()
        ->and($attemptRecord->relationLoaded('payment'))->toBeTrue()
        ->and($paymentRecord->relationLoaded('financeBill'))->toBeTrue()
        ->and($paymentRecord->financeBill?->relationLoaded('student'))->toBeTrue()
        ->and($paymentRecord->relationLoaded('paymentAttempt'))->toBeTrue()
        ->and($paymentRecord->paymentAttempt?->relationLoaded('paymentMethod'))->toBeTrue();
});

test('payment verification shows the Indonesian bill title once', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'title' => [
            'id' => 'Iuran September',
            'en' => 'September Fee',
        ],
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageFinancePaymentAttempts::class)
        ->assertCanSeeTableRecords([$attempt])
        ->assertTableColumnStateSet('financeBill.title', 'Iuran September', $attempt);
});

test('payment verification navigation badge counts only pending attempts in the current tenant', function (): void {
    FinancePaymentAttempt::factory()->count(2)->create([
        'tenant_id' => $this->tenant->id,
        'status' => 'pending',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'status' => 'failed',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'status' => 'cancelled',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'status' => 'expired',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'status' => 'paid',
    ]);

    $otherTenant = Tenant::factory()->create();
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $otherTenant->id,
        'status' => 'pending',
    ]);

    expect(FinancePaymentAttemptResource::getNavigationBadge())
        ->toBe('2')
        ->and(FinancePaymentAttemptResource::getNavigationBadgeColor())
        ->toBe('warning');
});

test('payment verification sidebar lists attempts and can approve them', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'amount_due' => 500000,
        'status' => 'issued',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'amount' => 100000,
        'status' => 'pending',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageFinancePaymentAttempts::class)
        ->assertTableFilterExists('status')
        ->assertCanSeeTableRecords([$attempt])
        ->assertTableActionVisible('view', $attempt)
        ->assertTableActionVisible('approve', $attempt)
        ->callAction(TestAction::make('approve')->table($attempt))
        ->assertNotified();

    $attempt->refresh();
    $bill->refresh();

    expect($attempt->status)->toBe('paid')
        ->and($bill->status)->toBe('partially_paid')
        ->and(FinancePaymentAttemptResource::getNavigationBadge())->toBeNull()
        ->and(FinancePaymentResource::shouldRegisterNavigation())->toBeFalse()
        ->and(FinancePaymentAttemptResource::getNavigationLabel())->toBe('Riwayat & Verifikasi Pembayaran')
        ->and($component->instance()->getTable()->getRecordActions())->not->toBeEmpty();

    expect(FinancePayment::query()->where('payment_attempt_id', $attempt->id)->exists())->toBeTrue();
    expect($studentUser->notifications()->where('type', 'finance_payment_settled')->exists())->toBeTrue();
});

test('BTN payment approval is disabled in verification and bill detail modules', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'status' => 'issued',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'provider' => 'btn_snap',
        'status' => 'pending',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageFinancePaymentAttempts::class)
        ->assertCanSeeTableRecords([$attempt])
        ->assertTableActionVisible('approve', $attempt)
        ->assertTableActionDisabled('approve', $attempt);

    Livewire::actingAs($this->admin)
        ->test(PaymentAttemptsRelationManager::class, [
            'ownerRecord' => $bill,
            'pageClass' => ViewFinanceBill::class,
        ])
        ->assertCanSeeTableRecords([$attempt])
        ->assertTableActionVisible('settle', $attempt)
        ->assertTableActionDisabled('settle', $attempt);

    expect($attempt->refresh()->status)->toBe('pending')
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->where('payment_attempt_id', $attempt->id)->exists())->toBeFalse();
});

test('payment verification sidebar exposes only the web receipt action for paid bills', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'status' => 'paid',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'status' => 'paid',
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageFinancePaymentAttempts::class)
        ->assertCanSeeTableRecords([$attempt])
        ->assertTableActionVisible('receipt', $attempt)
        ->assertTableActionShouldOpenUrlInNewTab('receipt', $attempt)
        ->assertTableActionHasUrl('receipt', route('finance-bills.receipt.pdf', ['bill' => $bill]), $attempt);
});

test('payment verification filters and exports status, method, and submission date', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
    ]);
    $paymentMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id]);
    $otherPaymentMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id]);
    $included = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'status' => 'paid',
        'payment_method_id' => $paymentMethod->id,
        'created_at' => '2030-09-15 12:00:00',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'status' => 'paid',
        'payment_method_id' => $otherPaymentMethod->id,
        'created_at' => '2030-09-15 12:00:00',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'status' => 'paid',
        'payment_method_id' => $paymentMethod->id,
        'created_at' => '2030-10-01 12:00:00',
    ]);

    $component = Livewire::actingAs($this->admin)
        ->test(ManageFinancePaymentAttempts::class)
        ->assertTableFilterExists('status')
        ->assertTableFilterExists('payment_method_id')
        ->assertTableFilterExists('date_range')
        ->filterTable('status', 'paid')
        ->filterTable('payment_method_id', $paymentMethod->id)
        ->filterTable('date_range', ['date_from' => '2030-09-01', 'date_until' => '2030-09-30'])
        ->assertCanSeeTableRecords([$included]);

    $table = $component->instance()->getTable();
    $columnNames = array_keys($table->getColumns());

    expect($table->getColumn('financeBill.student.student_code')->isToggledHiddenByDefault())->toBeTrue()
        ->and(array_search('financeBill.student.student_code', $columnNames, true))
        ->toBe(array_search('financeBill.student.name', $columnNames, true) - 1);

    $this->get('/app/finance-payment-attempts')
        ->assertOk()
        ->assertSee('Export Excel');

    Excel::fake();

    $this->get(route('finance-payment-attempts.export', [
        'filters' => [
            'status' => ['value' => 'paid'],
            'payment_method_id' => ['value' => $paymentMethod->id],
            'date_range' => ['date_from' => '2030-09-01', 'date_until' => '2030-09-30'],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('riwayat-verifikasi-pembayaran.xlsx', function (FinancePaymentAttemptExport $export) use ($included, $studentUser): bool {
        $rows = $export->collection();

        return $rows instanceof Collection
            && $rows->count() === 1
            && $rows->first()[0] === $included->financeBill->invoice_number
            && $rows->first()[1] === $studentUser->student->student_code
            && $rows->first()[2] === $studentUser->student->name
            && $rows->first()[8] === 'Lunas'
            && $export->headings()[1] === 'Kode siswa';
    });
});

test('payment verification page shows operational summary cards', function (): void {
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'status' => 'issued',
    ]);

    foreach ([
        ['amount' => 100000, 'status' => 'pending'],
        ['amount' => 300000, 'status' => 'paid'],
        ['amount' => 200000, 'status' => 'failed'],
    ] as $attemptData) {
        FinancePaymentAttempt::factory()->create([
            'tenant_id' => $this->tenant->id,
            'finance_bill_id' => $bill->id,
            ...$attemptData,
        ]);
    }

    $widget = new FinancePaymentAttemptSummaryStats;
    $stats = (new ReflectionMethod(FinancePaymentAttemptSummaryStats::class, 'getStats'))->invoke($widget);
    $cards = collect($stats)->keyBy(fn (object $stat): string => $stat->getLabel());

    expect($cards['Total pengajuan']->getValue())->toBe('3')
        ->and($cards['Menunggu verifikasi']->getValue())->toBe('1')
        ->and($cards['Menunggu verifikasi']->getDescription())->toBe('Rp100.000 perlu ditinjau')
        ->and($cards['Disetujui']->getValue())->toBe('1')
        ->and($cards['Disetujui']->getDescription())->toBe('Rp300.000 berhasil dibayar')
        ->and($cards['Total nominal']->getValue())->toBe('Rp600.000');

    Livewire::actingAs($this->admin)
        ->test(ManageFinancePaymentAttempts::class)
        ->assertSee('Total pengajuan')
        ->assertSee('Menunggu verifikasi')
        ->assertSee('Total nominal');
});

test('new payment attempts notify users who can review finance payments', function (): void {
    $reviewer = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $reviewerRole = Role::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'finance_reviewer']);
    $reviewerRole->permissions()->attach(Permission::query()->where('code', 'finance_payment.view')->value('id'));
    $reviewer->roles()->attach($reviewerRole->id);

    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'status' => 'issued',
    ]);

    $attempt = app(CreateFinancePaymentAttempt::class)($studentUser, $bill, [
        'amount' => 100000,
        'payment_method_id' => (string) PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'transfer')->value('id'),
    ]);

    expect(Notification::query()
        ->where('user_id', $reviewer->id)
        ->where('type', 'finance_payment_attempt_created')
        ->whereJsonContains('data->payment_attempt_id', (string) $attempt->id)
        ->exists())->toBeTrue();
});

test('payment history shows a receipt action for paid bills', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Kwitansi']);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
        'status' => 'paid',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'status' => 'paid',
    ]);
    $payment = FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(ManageFinancePayments::class)
        ->assertCanSeeTableRecords([$payment])
        ->assertTableActionVisible('receipt', $payment)
        ->assertTableActionShouldOpenUrlInNewTab('receipt', $payment)
        ->assertTableActionHasUrl('receipt', route('finance-bills.receipt.pdf', ['bill' => $bill]), $payment);
});

test('payment history summary follows the selected date range', function (): void {
    $createPayment = function (string $paidAt, int $amountPaid, int $feeAmount, ?string $settledAt): FinancePayment {
        $student = Student::factory()->create(['tenant_id' => $this->tenant->id]);
        $bill = FinanceBill::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $student->id,
        ]);
        $attempt = FinancePaymentAttempt::factory()->create([
            'tenant_id' => $this->tenant->id,
            'finance_bill_id' => $bill->id,
        ]);

        return FinancePayment::factory()->create([
            'tenant_id' => $this->tenant->id,
            'finance_bill_id' => $bill->id,
            'payment_attempt_id' => $attempt->id,
            'amount_paid' => $amountPaid,
            'fee_amount' => $feeAmount,
            'paid_at' => $paidAt,
            'settled_at' => $settledAt,
        ]);
    };

    $createPayment('2026-09-10 10:00:00', 450000, 5000, '2026-09-10 10:05:00');
    $createPayment('2026-10-10 10:00:00', 900000, 10000, null);

    $widget = new FinancePaymentSummaryStats;
    $widget->tableFilters = [
        'date_range' => [
            'date_from' => '2026-09-01',
            'date_until' => '2026-09-30',
        ],
    ];
    $summary = (new ReflectionMethod(FinancePaymentSummaryStats::class, 'getViewData'))->invoke($widget);
    $cards = collect($summary['cards'])->keyBy('label');

    expect($cards['Total transaksi']['value'])->toBe('1')
        ->and($cards['Total dibayar']['value'])->toBe('Rp450.000')
        ->and($cards['Biaya admin']['value'])->toBe('Rp5.000')
        ->and($cards['Sudah diselesaikan']['value'])->toBe('1');
});

test('payment history export applies the selected date range', function (): void {
    $student = Student::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Siswa Export Pembayaran']);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->id,
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'paid_at' => '2026-09-10 10:00:00',
    ]);

    Excel::fake();

    $this->get(route('finance-payments.export', [
        'filters' => [
            'date_range' => [
                'date_from' => '2026-09-01',
                'date_until' => '2026-09-30',
            ],
        ],
    ]))->assertOk();

    Excel::assertDownloaded('riwayat-pembayaran.xlsx', function (FinancePaymentExport $export) use ($bill): bool {
        $rows = $export->collection();

        return $rows instanceof Collection
            && $rows->count() === 1
            && $rows->first()[0] === $bill->invoice_number
            && $rows->first()[1] === 'Siswa Export Pembayaran';
    });
});
