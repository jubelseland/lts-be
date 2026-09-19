<?php

use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
});

test('paid bills can be rendered as receipts using tenant and payment data', function (): void {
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
        'channel' => 'transfer',
        'external_reference' => 'VA-123456',
        'status' => 'paid',
    ]);
    FinancePayment::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => $bill->id,
        'payment_attempt_id' => $attempt->id,
        'amount_paid' => 350000,
    ]);
    $this->tenant->update([
        'name' => 'FC Binna Banua',
        'address' => 'Banjarmasin',
        'phone' => '0511-3256789',
    ]);

    $this->actingAs($this->admin)
        ->get(route('finance-bills.receipt', ['bill' => $bill]))
        ->assertOk()
        ->assertSee('FC Binna Banua')
        ->assertSee('Iuran Latihan Januari 2026')
        ->assertSee('Rp 350.000,00')
        ->assertSee('Transfer Bank')
        ->assertSee('VA-123456')
        ->assertSee('LUNAS');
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
        ->get(route('finance-bills.receipt', ['bill' => $bill]))
        ->assertNotFound();
});
