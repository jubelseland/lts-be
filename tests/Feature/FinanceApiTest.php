<?php

use App\Actions\Finance\CreateFinanceBill;
use App\Actions\Finance\SettleFinancePayment;
use App\Exceptions\ApiException;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Filament\App\Resources\FinanceBills\Pages\ManageFinanceBills;
use App\Filament\App\Resources\FinanceBills\Pages\ViewFinanceBill;
use App\Filament\App\Widgets\FinanceBillSummaryStats;
use App\Models\AgeClass;
use App\Models\BillType;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Squad;
use App\Models\Student;
use App\Models\StudentSquadMembership;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

function financeApiToken(User $user): string
{
    return $user->createToken('finance-api-test')->plainTextToken;
}

function financePaymentMethodId(string $tenantId, string $code = 'transfer'): string
{
    return (string) PaymentMethod::query()->where('tenant_id', $tenantId)->where('code', $code)->value('id');
}

test('manual bill form only offers one-time types and explains recurring billing', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $oneTime = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Biaya pendaftaran',
        'billing_cycle' => 'one_time',
    ]);
    BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'SPP per periode',
        'billing_cycle' => 'four_monthly',
    ]);
    $this->actingAs($admin);

    $billTypeField = collect(FinanceBillResource::createFormComponents())
        ->first(fn (object $component): bool => $component->getName() === 'bill_type_id');

    expect($billTypeField)
        ->toBeInstanceOf(Select::class)
        ->and($billTypeField->getOptions())->toBe([$oneTime->id => $oneTime->name]);
});

test('manual bill recipient options show each student squad and age group', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'U12']);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id, 'name' => 'Garuda']);
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'squad_id' => $squad->id,
    ]);
    $unassignedStudentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $this->actingAs($admin);

    $components = collect(FinanceBillResource::createFormComponents());
    $studentField = $components->first(fn (object $component): bool => $component->getName() === 'student_id');
    $squadField = $components->first(fn (object $component): bool => $component->getName() === 'squad_id');

    expect($studentField->getOptions()[$studentUser->student->id])->toBe("{$studentUser->student->name} — Garuda — U12")
        ->and($studentField->getOptions()[$unassignedStudentUser->student->id])->toBe("{$unassignedStudentUser->student->name} — Kelas belum ditentukan — Kelompok usia belum ditentukan")
        ->and($squadField->getOptions())->toBe([$squad->id => 'Garuda — U12']);
});

test('manual bill form summarizes the selected student active placements', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'U12']);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id, 'name' => 'Garuda']);
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'squad_id' => $squad->id,
    ]);
    $endedAgeClass = AgeClass::factory()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'FIN-U10',
        'name' => 'U10',
    ]);
    $endedSquad = Squad::factory()->create([
        'tenant_id' => $this->tenant->id,
        'age_class_id' => $endedAgeClass->id,
        'name' => 'Elang',
    ]);
    StudentSquadMembership::factory()->ended()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'squad_id' => $endedSquad->id,
        'starts_at' => now()->subDays(2)->toDateString(),
    ]);
    $unassignedStudentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $foreignTenant = Tenant::factory()->create();
    $foreignStudentUser = User::factory()->asStudent()->create(['tenant_id' => $foreignTenant->id]);
    $this->actingAs($admin);

    expect(FinanceBillResource::studentPlacementInformation($studentUser->student->id))
        ->toBe('Kelas: Garuda — Kelompok usia: U12')
        ->and(FinanceBillResource::studentPlacementInformation($unassignedStudentUser->student->id))
        ->toBe('Kelas belum ditentukan — Kelompok usia belum ditentukan')
        ->and(FinanceBillResource::studentPlacementInformation($foreignStudentUser->student->id))->toBeNull()
        ->and(FinanceBillResource::studentPlacementInformation(null))->toBeNull();
});

test('manual bill action rejects recurring types to prevent duplicate invoices', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'four_monthly',
    ]);

    expect(fn () => app(CreateFinanceBill::class)($admin, [
        'student_id' => $student->student->id,
        'bill_type_id' => $billType->id,
        'title' => 'SPP Oktober',
    ]))->toThrow(ApiException::class, 'Jenis tagihan bersiklus diterbitkan otomatis');
});

test('manual bill class recipient excludes memberships attached to another tenant class', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $otherTenant = Tenant::factory()->create();
    $foreignClass = Squad::factory()->create(['tenant_id' => $otherTenant->id]);
    $studentUser = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    StudentSquadMembership::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $studentUser->student->id,
        'squad_id' => $foreignClass->id,
    ]);
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'one_time',
    ]);

    expect(fn () => app(CreateFinanceBill::class)->createMany($admin, [
        'recipient_type' => CreateFinanceBill::TARGET_SQUAD,
        'squad_id' => $foreignClass->id,
        'bill_type_id' => $billType->id,
        'title' => 'Tagihan kelas lintas tenant',
    ]))->toThrow(ApiException::class, 'Tidak ada siswa yang sesuai dengan penerima tagihan');
});

test('manual bill form routes individual and grouped recipients correctly', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'one_time',
    ]);
    $ageClass = AgeClass::factory()->create(['tenant_id' => $this->tenant->id]);
    $squad = Squad::factory()->create(['tenant_id' => $this->tenant->id, 'age_class_id' => $ageClass->id]);
    $studentUsers = User::factory()->count(3)->asStudent()->create(['tenant_id' => $this->tenant->id]);

    foreach ($studentUsers->take(2) as $studentUser) {
        StudentSquadMembership::factory()->create([
            'tenant_id' => $this->tenant->id,
            'student_id' => $studentUser->student->id,
            'squad_id' => $squad->id,
        ]);
    }

    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $component = Livewire::actingAs($admin)->test(ManageFinanceBills::class);

    $component->callAction('createBill', [
        'recipient_type' => CreateFinanceBill::TARGET_INDIVIDUAL,
        'student_id' => $studentUsers[0]->student->id,
        'bill_type_id' => $billType->id,
        'title_id' => 'Tagihan satu siswa',
        'due_date' => '2026-11-15',
        'notes_id' => 'Mohon dibayar tepat waktu',
    ])->assertHasNoFormErrors();

    $component->callAction('createBill', [
        'recipient_type' => CreateFinanceBill::TARGET_ALL,
        'bill_type_id' => $billType->id,
        'title_id' => 'Tagihan semua siswa',
    ])->assertHasNoFormErrors();

    $component->callAction('createBill', [
        'recipient_type' => CreateFinanceBill::TARGET_AGE_CLASS,
        'age_class_id' => $ageClass->id,
        'bill_type_id' => $billType->id,
        'title_id' => 'Tagihan kelompok usia',
    ])->assertHasNoFormErrors();

    $component->callAction('createBill', [
        'recipient_type' => CreateFinanceBill::TARGET_SQUAD,
        'squad_id' => $squad->id,
        'bill_type_id' => $billType->id,
        'title_id' => 'Tagihan kelas',
    ])->assertHasNoFormErrors();

    $individualBill = FinanceBill::query()->where('title->id', 'Tagihan satu siswa')->firstOrFail();

    expect($individualBill->student_id)
        ->toBe($studentUsers[0]->student->id)
        ->and($individualBill->due_date->toDateString())->toBe('2026-11-15')
        ->and($individualBill->notes_id)->toBe('Mohon dibayar tepat waktu')
        ->and(FinanceBill::query()->where('title->id', 'Tagihan semua siswa')->count())
        ->toBe(Student::query()->where('tenant_id', $this->tenant->id)->count())
        ->and(FinanceBill::query()->where('title->id', 'Tagihan kelompok usia')->count())->toBe(2)
        ->and(FinanceBill::query()->where('title->id', 'Tagihan kelas')->count())->toBe(2);
});

test('manual bill form requires only the recipient selector for the chosen target', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $billType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'billing_cycle' => 'one_time',
    ]);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    foreach ([
        [CreateFinanceBill::TARGET_INDIVIDUAL, 'student_id'],
        [CreateFinanceBill::TARGET_AGE_CLASS, 'age_class_id'],
        [CreateFinanceBill::TARGET_SQUAD, 'squad_id'],
    ] as [$recipientType, $requiredField]) {
        Livewire::actingAs($admin)
            ->test(ManageFinanceBills::class)
            ->callAction('createBill', [
                'recipient_type' => $recipientType,
                'bill_type_id' => $billType->id,
                'title_id' => 'Tagihan validasi ' . $recipientType,
            ])
            ->assertHasFormErrors([$requiredField => 'required']);
    }
});

test('student finance API exposes summary, bills, details, history and receipt download', function (): void {
    config(['finance.offline_payments_enabled' => true]);

    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'title' => 'SPP September 2026',
        'amount_due' => 500000,
        'original_amount' => 500000,
        'status' => 'issued',
    ]);
    expect($bill->refresh()->invoice_number)->toMatch('/^INV\/\d{4}\/\d{2}\/\d{3,}$/');
    $token = financeApiToken($student);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/summary')
        ->assertOk()
        ->assertJsonPath('data.total_bills', 1)
        ->assertJsonPath('data.total_amount', 500000)
        ->assertJsonPath('data.total_paid', 0)
        ->assertJsonPath('data.total_outstanding', 500000)
        ->assertJsonPath('data.status_counts.issued', 1)
        ->assertJsonPath('data.status_labels.issued', 'Terbit');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills')
        ->assertOk()
        ->assertJsonPath('data.0.id', $bill->id)
        ->assertJsonPath('data.0.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.0.status', 'Terbit')
        ->assertJsonPath('data.0.status_code', 'issued')
        ->assertJsonPath('data.0.total_paid', 0)
        ->assertJsonPath('data.0.outstanding_amount', 500000)
        ->assertJsonPath('data.0.receipt_available', false);

    $this->app['auth']->forgetGuards();
    $attempt = $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 500000,
            'payment_method_id' => financePaymentMethodId($this->tenant->id),
        ])
        ->assertCreated()
        ->assertJsonPath('data.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.status_code', 'pending')
        ->json('data');

    app(SettleFinancePayment::class)($admin, $attempt['id']);
    $bill->refresh();

    expect($bill->receipt()->value('receipt_number'))->toStartWith('KW/');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id)
        ->assertOk()
        ->assertJsonPath('data.status_code', 'paid')
        ->assertJsonPath('data.total_paid', 500000)
        ->assertJsonPath('data.outstanding_amount', 0)
        ->assertJsonPath('data.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.payments.0.amount_paid', 500000)
        ->assertJsonPath('data.payment_attempts.0.status_code', 'paid');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payments')
        ->assertOk()
        ->assertJsonPath('data.0.finance_bill_id', $bill->id)
        ->assertJsonPath('data.0.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.0.payment_method.code', 'transfer');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/payment-history')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.0.bill.status', 'Lunas');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/receipt')
        ->assertOk()
        ->assertJsonPath('data.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.receipt_number', $bill->receipt()->value('receipt_number'))
        ->assertJsonPath('data.bill.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.bill.status', 'Lunas')
        ->assertJsonPath('data.download_format', 'pdf');

    $this->app['auth']->forgetGuards();
    $downloadResponse = $this->withToken($token)
        ->get('/api/v1/pwa/student/bills/' . $bill->id . '/receipt.pdf');

    $downloadResponse
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="kwitansi-' . str_replace('/', '-', $bill->receipt()->value('receipt_number')) . '.pdf"');

    expect($downloadResponse->getContent())->toStartWith('%PDF');
});

test('finance bills dashboard and API use Indonesian bill status labels', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'cancelled',
    ]);
    $token = financeApiToken($student);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($admin)->test(ManageFinanceBills::class);
    $statusColumn = collect($component->instance()->getTable()->getColumns())
        ->first(fn (object $column): bool => $column->getName() === 'status');

    expect($statusColumn)->not->toBeNull()
        ->and($statusColumn->formatState($bill->status))->toBe('Dibatalkan')
        ->and($component->instance()->getTable()->getDefaultGroup()?->getId())->toBe('student.name')
        ->and($component->instance()->getTable()->getDefaultGroup()?->isCollapsible())->toBeTrue()
        ->and($component->instance()->getTable()->areGroupingSettingsHidden())->toBeTrue();

    Livewire::actingAs($admin)
        ->test(ViewFinanceBill::class, ['record' => $bill->id])
        ->assertFormSet(['invoice_number' => $bill->invoice_number]);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills')
        ->assertOk()
        ->assertJsonPath('data.0.status', 'Dibatalkan')
        ->assertJsonPath('data.0.invoice_number', $bill->invoice_number)
        ->assertJsonPath('data.0.status_code', 'cancelled');
});

test('finance bills dashboard highlights bills without payment attempts', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $unsubmittedBill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 400000,
        'original_amount' => 400000,
        'due_date' => today()->subDay()->toDateString(),
        'status' => 'issued',
    ]);
    $submittedBill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 250000,
        'original_amount' => 250000,
        'status' => 'issued',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $submittedBill->id,
        'amount' => 250000,
        'status' => 'pending',
    ]);
    $paidBill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 300000,
        'original_amount' => 300000,
        'status' => 'paid',
    ]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $paidBill->id,
        'amount' => 300000,
        'status' => 'paid',
    ]);
    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 500000,
        'original_amount' => 500000,
        'due_date' => today()->subDay()->toDateString(),
        'status' => 'cancelled',
    ]);

    $this->actingAs($admin);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $widget = new FinanceBillSummaryStats;
    $stats = (new ReflectionMethod(FinanceBillSummaryStats::class, 'getStats'))->invoke($widget);
    $cards = collect($stats)->keyBy(fn (object $stat): string => $stat->getLabel());

    expect($cards['Total tagihan aktif']->getValue())->toBe('3')
        ->and($cards['Total tagihan aktif']->getDescription())->toBe('2 belum lunas · 1 selesai')
        ->and($cards['Belum ada pengajuan aktif']->getValue())->toBe('1')
        ->and($cards['Belum ada pengajuan aktif']->getDescription())->toBe('Rp400.000 sisa belum dibayar')
        ->and($cards['Menunggu verifikasi']->getValue())->toBe('1')
        ->and($cards['Menunggu verifikasi']->getDescription())->toBe('Rp250.000 perlu ditinjau')
        ->and($cards['Jatuh tempo']->getValue())->toBe('1')
        ->and($cards['Jatuh tempo']->getDescription())->toBe('Rp400.000 sisa terlambat')
        ->and($cards['Nilai tagihan diterbitkan']->getValue())->toBe('Rp950.000')
        ->and($cards['Pembayaran diterima']->getValue())->toBe('Rp300.000')
        ->and($cards['Sisa tagihan aktif']->getValue())->toBe('Rp650.000')
        ->and($cards['Nominal menunggu verifikasi']->getValue())->toBe('Rp250.000')
        ->and($cards['Nominal menunggu verifikasi']->getDescription())->toBe('1 pengajuan perlu ditinjau');

    Livewire::actingAs($admin)
        ->test(ManageFinanceBills::class)
        ->assertSee('Filter periode')
        ->assertSee('Periode aktif:')
        ->assertSee('Total tagihan aktif')
        ->assertSee('Belum ada pengajuan aktif')
        ->assertSee('Nilai tagihan diterbitkan')
        ->assertSee('Pembayaran diterima')
        ->assertSee('Sisa tagihan aktif')
        ->assertSee('Nominal menunggu verifikasi');
});

test('finance bill summary widget filters cards by period preset and custom date range', function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'Asia/Jakarta'));

    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);

    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 100000,
        'original_amount' => 100000,
        'issued_at' => Carbon::parse('2026-12-04 09:00:00', 'Asia/Jakarta')->utc(),
        'status' => 'issued',
    ]);
    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 200000,
        'original_amount' => 200000,
        'issued_at' => Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta')->utc(),
        'status' => 'issued',
    ]);
    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 300000,
        'original_amount' => 300000,
        'issued_at' => Carbon::parse('2026-10-15 09:00:00', 'Asia/Jakarta')->utc(),
        'status' => 'issued',
    ]);
    FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 400000,
        'original_amount' => 400000,
        'issued_at' => Carbon::parse('2026-03-10 09:00:00', 'Asia/Jakarta')->utc(),
        'status' => 'issued',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($admin)
        ->test(FinanceBillSummaryStats::class)
        ->assertSee('Periode: Bulan ini')
        ->assertSee('Rp300.000');

    $component->set('periodFilter', 'today')
        ->assertSee('Periode: Hari ini')
        ->assertSee('Rp100.000');

    $component->set('periodFilter', 'week')
        ->assertSee('Periode: Minggu ini')
        ->assertSee('Rp300.000');

    $component->set('periodFilter', 'four_months')
        ->assertSee('Periode: 4 bulan ini')
        ->assertSee('Rp600.000');

    $component->set('periodFilter', 'year')
        ->assertSee('Periode: Tahun ini')
        ->assertSee('Rp1.000.000');

    $component->set('periodFilter', 'custom')
        ->set('dateFrom', '2026-10-01')
        ->set('dateUntil', '2026-10-31')
        ->assertSee('01 Okt 2026 - 31 Okt 2026')
        ->assertSee('Rp300.000')
        ->assertDispatched('finance-bill-filters-updated');

    $component->call('resetUnifiedFilters')
        ->assertSet('periodFilter', 'month')
        ->assertSet('dateFrom', null)
        ->assertSet('dateUntil', null)
        ->assertDispatched('finance-bill-filters-updated');
});

test('unified finance bill filters synchronize summary cards, table records, and export URL', function (): void {
    $this->travelTo(Carbon::parse('2026-12-04 10:00:00', 'Asia/Jakarta'));

    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $paidBillType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Seragam',
        'billing_cycle' => 'one_time',
    ]);
    $otherBillType = BillType::factory()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'SPP',
        'billing_cycle' => 'one_time',
    ]);

    $matchingBill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'bill_type_id' => $paidBillType->id,
        'amount_due' => 150000,
        'original_amount' => 150000,
        'issued_at' => Carbon::parse('2026-12-04 09:00:00', 'Asia/Jakarta')->utc(),
        'status' => 'paid',
    ]);
    $otherBill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'bill_type_id' => $otherBillType->id,
        'amount_due' => 250000,
        'original_amount' => 250000,
        'issued_at' => Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta')->utc(),
        'status' => 'issued',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $page = Livewire::actingAs($admin)->test(ManageFinanceBills::class);

    expect($page->instance()->getTable()->getFiltersTriggerAction()->isHidden())->toBeTrue();

    $page->dispatch('finance-bill-filters-updated', filters: [
        'period' => ['value' => 'today'],
        'status' => ['value' => 'paid'],
        'bill_type_id' => ['value' => $paidBillType->id],
        'age_class_id' => ['value' => null],
        'squad_id' => ['value' => null],
        'due_date_range' => ['date_from' => null, 'date_until' => null],
        'issued_date_range' => ['date_from' => null, 'date_until' => null],
    ])
        ->assertCanSeeTableRecords([$matchingBill])
        ->assertCanNotSeeTableRecords([$otherBill]);

    $getExportFilters = new ReflectionMethod(ManageFinanceBills::class, 'getExportFilters');
    $getExportFilters->setAccessible(true);

    expect($getExportFilters->invoke($page->instance()))->toBe([
        'period' => ['value' => 'today'],
        'status' => ['value' => 'paid'],
        'bill_type_id' => ['value' => $paidBillType->id],
    ]);
});

test('finance bills dashboard exposes only the web receipt action for paid bills', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'paid',
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManageFinanceBills::class)
        ->assertCanSeeTableRecords([$bill])
        ->assertTableActionVisible('receipt', $bill)
        ->assertTableActionShouldOpenUrlInNewTab('receipt', $bill)
        ->assertTableActionHasUrl('receipt', route('finance-bills.receipt.pdf', ['bill' => $bill]), $bill);
});

test('student finance API rejects overpayment and hides receipts before settlement', function (): void {
    config(['finance.offline_payments_enabled' => true]);

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 100000,
        'original_amount' => 100000,
        'status' => 'issued',
    ]);
    $token = financeApiToken($student);

    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 100001,
            'payment_method_id' => financePaymentMethodId($this->tenant->id),
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'AMOUNT_EXCEEDS_OUTSTANDING');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/receipt')
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'RECEIPT_NOT_AVAILABLE');
});

test('student finance API rejects a second payment for a paid bill', function (): void {
    config(['finance.offline_payments_enabled' => true]);

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'paid',
    ]);

    $this->withToken(financeApiToken($student))
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 100000,
            'payment_method_id' => financePaymentMethodId($this->tenant->id),
        ])
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'BILL_ALREADY_PAID')
        ->assertJsonPath('message', 'Tagihan ini sudah lunas. Tidak perlu mengirim pembayaran lagi.');
});

test('web finance bill query exposes the same paid total used by the API', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $bill = FinanceBill::factory()->create(['tenant_id' => $this->tenant->id]);
    $attempt = FinancePaymentAttempt::factory()->create(['tenant_id' => $this->tenant->id, 'finance_bill_id' => $bill->id, 'amount' => 250000, 'status' => 'paid']);
    $bill->payments()->create(['tenant_id' => $this->tenant->id, 'payment_attempt_id' => $attempt->id, 'amount_paid' => 250000, 'fee_amount' => 0, 'paid_at' => now(), 'settled_at' => now()]);

    $this->actingAs($admin);
    $record = FinanceBillResource::getEloquentQuery()->whereKey($bill->id)->firstOrFail();

    expect((float) $record->payments_sum_amount_paid)->toBe(250000.0);
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
