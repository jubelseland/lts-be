<?php

use App\Actions\Finance\SettleFinancePayment;
use App\Filament\App\Resources\FinanceBills\FinanceBillResource;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

function financeApiToken(User $user): string
{
    return $user->createToken('finance-api-test')->plainTextToken;
}

test('student finance API exposes summary, bills, details, history and receipt download', function (): void {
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
    $token = financeApiToken($student);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/summary')
        ->assertOk()
        ->assertJsonPath('data.total_bills', 1)
        ->assertJsonPath('data.total_amount', 500000)
        ->assertJsonPath('data.total_paid', 0)
        ->assertJsonPath('data.total_outstanding', 500000)
        ->assertJsonPath('data.status_counts.issued', 1);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills')
        ->assertOk()
        ->assertJsonPath('data.0.id', $bill->id)
        ->assertJsonPath('data.0.status_code', 'issued')
        ->assertJsonPath('data.0.total_paid', 0)
        ->assertJsonPath('data.0.outstanding_amount', 500000)
        ->assertJsonPath('data.0.receipt_available', false);

    $this->app['auth']->forgetGuards();
    $attempt = $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 500000,
            'payment_method_id' => PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id])->id,
        ])
        ->assertCreated()
        ->assertJsonPath('data.status_code', 'pending')
        ->json('data');

    app(SettleFinancePayment::class)($admin, $attempt['id']);
    $bill->refresh();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id)
        ->assertOk()
        ->assertJsonPath('data.status_code', 'paid')
        ->assertJsonPath('data.total_paid', 500000)
        ->assertJsonPath('data.outstanding_amount', 0)
        ->assertJsonPath('data.payments.0.amount_paid', 500000)
        ->assertJsonPath('data.payment_attempts.0.status_code', 'paid');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payments')
        ->assertOk()
        ->assertJsonPath('data.0.finance_bill_id', $bill->id)
        ->assertJsonPath('data.0.channel', 'transfer');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/payment-history')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/receipt')
        ->assertOk()
        ->assertJsonPath('data.receipt_number', 'INV-' . strtoupper(substr(str_replace('-', '', $bill->id), 0, 8)))
        ->assertJsonPath('data.download_format', 'html');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->get('/api/v1/pwa/student/bills/' . $bill->id . '/receipt/download')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertHeader('Content-Disposition', 'attachment; filename="kwitansi-INV-' . strtoupper(substr(str_replace('-', '', $bill->id), 0, 8)) . '.html"')
        ->assertSee('LUNAS');
});

test('student finance API rejects overpayment and hides receipts before settlement', function (): void {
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
            'payment_method_id' => PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id])->id,
        ])
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'AMOUNT_EXCEEDS_OUTSTANDING');

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/receipt')
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'RECEIPT_NOT_AVAILABLE');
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
