<?php

use App\Filament\App\Resources\PaymentMethods\Pages\ManagePaymentMethods;
use App\Filament\App\Resources\PaymentMethods\PaymentMethodResource;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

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

test('admin can manage tenant payment methods from the finance sidebar', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $method = PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'cash')->firstOrFail();

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManagePaymentMethods::class)
        ->assertCanSeeTableRecords([$method])
        ->assertTableActionVisible('edit', $method)
        ->assertTableActionVisible('delete', $method)
        ->callAction(TestAction::make('delete')->table($method))
        ->assertNotified();

    expect(PaymentMethod::query()->find($method->getKey()))->toBeNull();

    expect(PaymentMethodResource::getNavigationLabel())->toBe('Metode Pembayaran')
        ->and(PaymentMethodResource::getNavigationGroup())->toBe('Keuangan');
});

test('payment method used by a payment attempt cannot be deleted', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $method = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'payment_method_id' => $method->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::actingAs($admin)
        ->test(ManagePaymentMethods::class)
        ->assertTableActionVisible('delete', $method)
        ->assertTableActionDisabled('delete', $method);

    $record = $component->instance()->getTableRecords()->firstWhere('id', $method->id);

    expect(PaymentMethodResource::canDelete($method))->toBeFalse()
        ->and(array_key_exists('payment_attempts_count', $record->getAttributes()))->toBeTrue()
        ->and(fn (): ?bool => $method->delete())
        ->toThrow(LogicException::class, 'Metode pembayaran tidak dapat dihapus');
});

test('payment methods support bulk deletion and skip methods used by payment attempts', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $freeMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id]);
    $usedMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'payment_method_id' => $usedMethod->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManagePaymentMethods::class)
        ->assertTableBulkActionExists('deletePaymentMethods')
        ->callTableBulkAction('deletePaymentMethods', collect([$usedMethod, $freeMethod]))
        ->assertNotified('Menghapus 1 dari 2 metode pembayaran');

    expect(PaymentMethod::query()->whereKey($usedMethod->id)->exists())->toBeTrue()
        ->and(PaymentMethod::query()->whereKey($freeMethod->id)->exists())->toBeFalse();
});

test('payment methods can be filtered by status and whether they were used', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));
    $usedMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
    $unusedMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => false]);
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'payment_method_id' => $usedMethod->id,
    ]);

    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::actingAs($admin)
        ->test(ManagePaymentMethods::class)
        ->assertTableFilterExists('is_active')
        ->assertTableFilterExists('usage')
        ->filterTable('is_active', '1')
        ->filterTable('usage', 'used')
        ->assertCanSeeTableRecords([$usedMethod])
        ->assertCanNotSeeTableRecords([$unusedMethod]);
});
