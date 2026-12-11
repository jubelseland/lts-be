<?php

use App\Models\FinanceBill;
use App\Models\PaymentMethod;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

test('student can list active payment methods for the current tenant', function (): void {
    config(['finance.offline_payments_enabled' => true]);

    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    PaymentMethod::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('code', 'qris')
        ->update(['is_active' => false]);

    $this->withToken($student->createToken('payment-methods')->plainTextToken)
        ->getJson('/api/v1/pwa/student/payment-methods')
        ->assertOk()
        ->assertJsonCount(4, 'data')
        ->assertJsonPath('data.0.code', 'cash')
        ->assertJsonPath('data.0.name', 'Tunai')
        ->assertJsonMissing(['code' => 'qris']);
});

test('payment attempt rejects a payment method from another tenant', function (): void {
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
    ]);
    $otherTenant = Tenant::factory()->create();
    $otherMethod = PaymentMethod::factory()->create(['tenant_id' => $otherTenant->id]);

    $this->withToken($student->createToken('payment-method-validation')->plainTextToken)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', [
            'amount' => 100000,
            'payment_method_id' => $otherMethod->id,
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['payment_method_id']);
});
