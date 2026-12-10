<?php

use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FinanceBillReceiptService;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('receipt date falls back to the paid bill update date when legacy payment rows are missing', function (): void {
    $student = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
    ]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'paid',
        'issued_at' => '2019-04-30 00:00:00',
        'updated_at' => '2026-10-20 10:00:00',
    ]);

    $receiptData = app(FinanceBillReceiptService::class)->viewData($bill, $this->admin);

    expect($receiptData['paidAt'])->toBe('20 Okt 2026');
});

test('receipt date uses the actual payment date when a payment row exists', function (): void {
    $student = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
    ]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'paid',
        'issued_at' => '2019-04-30 00:00:00',
        'updated_at' => '2026-10-20 10:00:00',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'status' => 'paid',
        'created_at' => '2026-10-18 13:00:00',
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'paid_at' => '2026-10-18 14:30:00',
    ]);

    $receiptData = app(FinanceBillReceiptService::class)->viewData($bill, $this->admin);

    expect($receiptData['paidAt'])->toBe('18 Okt 2026');
});

test('receipt uses the payment record date when BTN paid_at predates its attempt', function (): void {
    $student = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
    ]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'paid',
        'issued_at' => '2019-04-30 00:00:00',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'provider' => 'btn_snap',
        'status' => 'paid',
        'created_at' => '2026-10-19 00:00:00',
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'paid_at' => '2019-04-29 03:10:26',
        'created_at' => '2026-10-19 01:10:00',
        'updated_at' => '2026-10-19 01:10:00',
    ]);

    $receiptData = app(FinanceBillReceiptService::class)->viewData($bill, $this->admin);

    expect($receiptData['paidAt'])->toBe('19 Okt 2026');
});

test('receipt displays the BTN label instead of its external idempotency reference', function (): void {
    $student = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
    ]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'paid',
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'provider' => 'btn_snap',
        'external_reference' => 'btn_snap:student-bill:01a155d6-f007f631dcab',
        'status' => 'paid',
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
    ]);

    $receiptData = app(FinanceBillReceiptService::class)->viewData($bill, $this->admin);

    expect($receiptData['paymentReference'])->toBe('BTN');
});

test('paid bills can be rendered as one-page PDF receipts', function (): void {
    $student = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
    ]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'title' => 'Iuran Latihan Januari 2026',
        'status' => 'paid',
        'amount_due' => 350000,
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'transfer')->value('id'),
        'external_reference' => 'VA-123456',
        'status' => 'paid',
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'amount_paid' => 350000,
    ]);

    expect(app(FinanceBillReceiptService::class)->viewData($bill, $this->admin)['paymentReference'])->toBe('VA-123456');

    $this->tenant->update([
        'name' => 'FC Binna Banua',
        'address' => 'Alamat Lokasi Absensi Lama',
        'main_address' => 'Jl. Utama No. 10',
        'main_province' => 'Kalimantan Selatan',
        'main_city' => 'Banjarmasin',
        'main_district' => 'Banjarmasin Tengah',
        'main_postal_code' => '70111',
        'phone' => '0511-3256789',
    ]);

    $response = $this->actingAs($this->admin)
        ->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect(preg_match_all('/\\/Type\\s*\\/Page\\b/', (string) $response->getContent()))->toBe(1);
});

test('unpaid bills cannot be opened as receipts', function (): void {
    $student = User::factory()->asStudent()->create([
        'tenant_id' => $this->tenant->id,
    ]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'status' => 'issued',
    ]);

    $this->actingAs($this->admin)
        ->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))
        ->assertNotFound();
});
