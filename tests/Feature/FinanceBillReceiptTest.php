<?php

use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Student;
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

function paidBillWithFees(Tenant $tenant, int $payerFee, int $mdr, int $adminFee): array
{
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'status' => 'paid',
        'amount_due' => 500000,
    ]);
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => PaymentMethod::query()->where('tenant_id', $tenant->id)->where('code', 'qris')->value('id'),
        'status' => 'paid',
        'amount' => 500000,
        'payer_fee_amount' => $payerFee,
        'mdr_amount' => $mdr,
        'platform_fee_amount' => $adminFee,
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'amount_paid' => 500000,
    ]);

    return [$bill, $student];
}

test('the receipt shows everything the student paid including the fees', function (int $payerFee, string $total, ?string $adminFee): void {
    [$bill] = paidBillWithFees($this->tenant, $payerFee, 3532, 1000);

    $data = app(FinanceBillReceiptService::class)->viewData($bill, $this->admin);

    expect($data['paidAmount'])->toBe($total)
        ->and($data['billAmount'])->toBe('Rp 500.000')
        ->and($data['adminFee'])->toBe($adminFee);
})->with([
    'student bears every fee' => [4532, 'Rp 504.532', 'Rp 4.532'],
    'fees shared half and half with the SSB' => [2266, 'Rp 502.266', 'Rp 2.266'],
    'SSB bears every fee' => [0, 'Rp 500.000', null],
]);

test('the receipt pdf with fee details still fits on one page', function (): void {
    [$bill] = paidBillWithFees($this->tenant, 4532, 3532, 1000);

    $html = view('finance.bills.receipt-pdf', app(FinanceBillReceiptService::class)->viewData($bill, $this->admin))->render();

    expect($html)->toContain('Rincian pembayaran')
        ->toContain('Diterima dari')
        ->toContain('Tanggal pembayaran')
        ->toContain('Rp 500.000')
        ->toContain('Biaya admin')
        ->toContain('Rp 4.532')
        ->toContain('Total dibayar')
        ->toContain('Rp 504.532')
        ->not->toContain('MDR')
        ->not->toContain('ditanggung SSB');

    $response = $this->actingAs($this->admin)
        ->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))
        ->assertOk();

    expect(preg_match_all('/\\/Type\\s*\\/Page\\b/', (string) $response->getContent()))->toBe(1);
});

test('the student receipt api breaks down what was paid', function (): void {
    [$bill, $student] = paidBillWithFees($this->tenant, 4532, 3532, 1000);

    $this->withToken($student->createToken('receipt-fees')->plainTextToken)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/receipt')
        ->assertOk()
        ->assertJsonPath('data.amounts.bill_amount', 500000)
        ->assertJsonPath('data.amounts.admin_fee_amount', 4532)
        ->assertJsonMissingPath('data.amounts.mdr_fee_amount')
        ->assertJsonPath('data.amounts.total_paid', 504532);
});

test('the receipt says so when the SSB bears the fees instead of the student', function (): void {
    [$bill] = paidBillWithFees($this->tenant, 0, 3532, 1000);

    $html = view('finance.bills.receipt-pdf', app(FinanceBillReceiptService::class)->viewData($bill, $this->admin))->render();

    expect($html)->toContain('ditanggung SSB')
        ->not->toContain('Dibayar siswa dan ditambahkan ke total');
});

test('a receipt with very long details stays on one page with the signature below the totals', function (): void {
    [$bill] = paidBillWithFees($this->tenant, 4532, 3532, 1000);
    $this->tenant->update([
        'name' => 'Sekolah Sepak Bola Garuda Muda Nusantara Jakarta Selatan',
        'main_address' => 'Jalan Raya Pembinaan Olahraga Usia Dini Nomor 128 Blok C Lantai 2',
        'main_village' => 'Kebagusan',
        'main_district' => 'Pasar Minggu',
        'main_city' => 'Jakarta Selatan',
        'main_province' => 'DKI Jakarta',
        'phone' => '021-7890-1234',
    ]);
    Student::query()->whereKey($bill->student_id)->update(['name' => 'Muhammad Ilham Nugraha Pratama Wijaya Kusuma Atmadja']);
    $bill->update(['title' => 'Iuran Latihan, Seragam, dan Turnamen Antar Akademi Periode September sampai Desember 2026']);

    $data = app(FinanceBillReceiptService::class)->viewData($bill->refresh(), $this->admin);
    $html = view('finance.bills.receipt-pdf', $data)->render();

    expect(strpos($html, 'class="footer"'))->toBeLessThan(strpos($html, '</main>'));

    $response = $this->actingAs($this->admin)
        ->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))
        ->assertOk();

    expect(preg_match_all('/\\/Type\\s*\\/Page\\b/', (string) $response->getContent()))->toBe(1);
});
