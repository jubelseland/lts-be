<?php

use App\Models\FinanceBill;
use App\Models\FinanceBillReceipt;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\FinanceBillReceiptService;
use App\Services\FinancePaymentPostingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->seed();
    Carbon::setTestNow('2026-12-24 10:00:00');
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

afterEach(fn () => Carbon::setTestNow());

function unpaidReceiptBill(Tenant $tenant, int $amountDue = 350000): FinanceBill
{
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);

    return FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'status' => 'issued',
        'amount_due' => $amountDue,
    ]);
}

function postReceiptPayment(FinanceBill $bill, int $amount): void
{
    $attempt = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $bill->tenant_id,
        'finance_bill_id' => $bill->id,
        'payment_method_id' => PaymentMethod::query()->where('tenant_id', $bill->tenant_id)->where('code', 'transfer')->value('id'),
        'amount' => $amount,
    ]);

    DB::transaction(fn () => app(FinancePaymentPostingService::class)->post(
        FinanceBill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail(),
        $attempt,
        number_format($amount, 2, '.', ''),
        '0.00',
        now(),
        now(),
    ));
}

test('paying a bill in full issues a numbered receipt and stores its pdf once', function (): void {
    $bill = unpaidReceiptBill($this->tenant);

    postReceiptPayment($bill, 350000);

    $receipt = FinanceBillReceipt::query()->where('finance_bill_id', $bill->id)->sole();
    $stored = Storage::disk(FinanceBillReceipt::DISK)->get($receipt->file_path);

    expect($receipt->receipt_number)->toBe('KW/2026/12/001')
        ->and($receipt->issued_at->equalTo(now()))->toBeTrue()
        ->and($stored)->toStartWith('%PDF')
        ->and($receipt->file_sha256)->toBe(hash('sha256', $stored))
        ->and($receipt->file_size)->toBe(strlen($stored));
});

test('receipt pdfs are kept in their own private folder of the app bucket', function (): void {
    expect(config('filesystems.disks.' . FinanceBillReceipt::DISK))->toMatchArray([
        'driver' => 's3',
        'bucket' => config('filesystems.disks.s3.bucket'),
        'root' => 'finance-receipts',
        'visibility' => 'private',
        'throw' => true,
    ])->not->toHaveKey('url');
});

test('a partly paid bill has no receipt until it is settled', function (): void {
    $bill = unpaidReceiptBill($this->tenant);

    postReceiptPayment($bill, 150000);

    expect($bill->receipt()->exists())->toBeFalse();

    postReceiptPayment($bill, 200000);

    expect($bill->receipt()->value('receipt_number'))->toBe('KW/2026/12/001');
});

test('receipt numbers run per academy and per month', function (): void {
    $otherTenant = Tenant::factory()->create();

    postReceiptPayment($first = unpaidReceiptBill($this->tenant), 350000);
    postReceiptPayment($second = unpaidReceiptBill($this->tenant), 350000);
    postReceiptPayment($otherAcademy = unpaidReceiptBill($otherTenant), 350000);

    Carbon::setTestNow('2027-01-02 10:00:00');
    postReceiptPayment($nextMonth = unpaidReceiptBill($this->tenant), 350000);

    expect($first->receipt()->value('receipt_number'))->toBe('KW/2026/12/001')
        ->and($second->receipt()->value('receipt_number'))->toBe('KW/2026/12/002')
        ->and($otherAcademy->receipt()->value('receipt_number'))->toBe('KW/2026/12/001')
        ->and($nextMonth->receipt()->value('receipt_number'))->toBe('KW/2027/01/001');
});

test('an issued receipt stays the same after the academy changes its details', function (): void {
    $bill = unpaidReceiptBill($this->tenant);
    postReceiptPayment($bill, 350000);
    $receipt = $bill->receipt()->sole();

    $before = $this->actingAs($this->admin)->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))->assertOk()->getContent();

    $this->tenant->update(['name' => 'Nama Akademi Baru', 'main_city' => 'Kota Lain']);

    $after = $this->actingAs($this->admin)->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))->assertOk()->getContent();

    expect($after)->toBe($before)
        ->and(hash('sha256', (string) $after))->toBe($receipt->file_sha256)
        ->and($receipt->fresh()->only(['receipt_number', 'file_path', 'file_sha256']))->toBe($receipt->only(['receipt_number', 'file_path', 'file_sha256']));
});

test('staff and the student receive the very same receipt file', function (): void {
    $bill = unpaidReceiptBill($this->tenant);
    postReceiptPayment($bill, 350000);
    $student = $bill->student->user;

    $staffCopy = $this->actingAs($this->admin)->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))->assertOk()->getContent();
    $this->app['auth']->forgetGuards();
    $studentCopy = $this->withToken($student->createToken('receipt')->plainTextToken)
        ->get('/api/v1/pwa/student/bills/' . $bill->id . '/receipt.pdf')
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="kwitansi-KW-2026-12-001.pdf"')
        ->getContent();

    expect($studentCopy)->toBe($staffCopy);
});

test('a paid bill from before receipts existed gets one the first time it is opened', function (): void {
    $bill = unpaidReceiptBill($this->tenant);
    $bill->forceFill(['status' => 'paid'])->save();

    $first = $this->actingAs($this->admin)->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))->assertOk()->getContent();
    $second = $this->actingAs($this->admin)->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))->assertOk()->getContent();

    expect(FinanceBillReceipt::query()->where('finance_bill_id', $bill->id)->count())->toBe(1)
        ->and($bill->receipt()->value('receipt_number'))->toBe('KW/2026/12/001')
        ->and($second)->toBe($first);
});

test('a lost or altered receipt file is rebuilt under the same number', function (): void {
    $bill = unpaidReceiptBill($this->tenant);
    postReceiptPayment($bill, 350000);
    $receipt = $bill->receipt()->sole();
    Storage::disk(FinanceBillReceipt::DISK)->put($receipt->file_path, 'tampered');

    $response = $this->actingAs($this->admin)->get(route('finance-bills.receipt.pdf', ['bill' => $bill]))->assertOk();

    expect($response->getContent())->toStartWith('%PDF')
        ->and($receipt->fresh()->receipt_number)->toBe('KW/2026/12/001')
        ->and($receipt->fresh()->file_sha256)->toBe(hash('sha256', (string) $response->getContent()));
});

test('the receipt shows its own number with the bill number as reference', function (): void {
    $bill = unpaidReceiptBill($this->tenant);
    postReceiptPayment($bill, 350000);

    $html = view('finance.bills.receipt-pdf', app(FinanceBillReceiptService::class)->viewData($bill, $bill->receipt))->render();

    expect($html)->toContain('KW/2026/12/001')
        ->toContain('Nomor tagihan')
        ->toContain((string) $bill->invoice_number);
});
