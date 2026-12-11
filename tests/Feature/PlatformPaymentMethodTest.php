<?php

use App\Enums\PlatformQrisUsage;
use App\Filament\Platform\Resources\PlatformPaymentMethods\Pages\ManagePlatformPaymentMethods;
use App\Filament\Platform\Resources\PlatformPaymentMethods\PlatformPaymentMethodResource;
use App\Models\FinancePaymentAttempt;
use App\Models\PaymentMethod;
use App\Models\PlatformPaymentMethod;
use App\Models\PlatformQris;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->otherTenant = Tenant::factory()->create();
    $this->platformUser = PlatformUser::factory()->create(['is_active' => true]);
});

function platformMethod(string $code): PlatformPaymentMethod
{
    return PlatformPaymentMethod::query()->where('code', $code)->firstOrFail();
}

function tenantMethod(Tenant $tenant, string $code): ?PaymentMethod
{
    return PaymentMethod::query()->where('tenant_id', $tenant->id)->where('code', $code)->first();
}

function managePlatformPaymentMethods(PlatformUser $user): mixed
{
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return Livewire::actingAs($user, 'platform')->test(ManagePlatformPaymentMethods::class);
}

it('lets a platform admin add a method that every SSB receives', function (): void {
    managePlatformPaymentMethods($this->platformUser)
        ->callAction(CreateAction::class, ['code' => 'ewallet', 'name' => 'Dompet Elektronik', 'sort_order' => 6, 'is_active' => true])
        ->assertHasNoFormErrors();

    foreach ([$this->tenant, $this->otherTenant] as $tenant) {
        expect(tenantMethod($tenant, 'ewallet'))
            ->name->toBe('Dompet Elektronik')
            ->sort_order->toBe(6)
            ->is_active->toBeTrue();
    }
});

it('applies platform changes to every SSB without replacing their method ids', function (): void {
    $originalId = tenantMethod($this->tenant, 'va')->id;

    managePlatformPaymentMethods($this->platformUser)
        ->callAction(
            TestAction::make('edit')->table(platformMethod('va')),
            ['name' => 'VA BTN', 'sort_order' => 1, 'is_active' => false],
        )
        ->assertHasNoFormErrors();

    expect(platformMethod('va')->code)->toBe('va');

    foreach ([$this->tenant, $this->otherTenant] as $tenant) {
        expect(tenantMethod($tenant, 'va'))
            ->name->toBe('VA BTN')
            ->is_active->toBeFalse();
    }

    expect(tenantMethod($this->tenant, 'va')->id)->toBe($originalId);
});

it('gives a new SSB exactly the platform configuration', function (): void {
    platformMethod('qris')->update(['name' => 'QRIS Nasional']);
    platformMethod('credit_card')->update(['is_active' => false]);

    $tenant = Tenant::factory()->create();

    expect(tenantMethod($tenant, 'qris')->name)->toBe('QRIS Nasional')
        ->and(tenantMethod($tenant, 'credit_card')->is_active)->toBeFalse()
        ->and(PaymentMethod::query()->where('tenant_id', $tenant->id)->count())->toBe(PlatformPaymentMethod::query()->count());
});

it('switches off methods an SSB made on its own when it is synchronised', function (): void {
    $ownMethod = PaymentMethod::factory()->create(['tenant_id' => $this->tenant->id, 'code' => 'titip-pelatih']);

    PlatformPaymentMethod::syncTenant((string) $this->tenant->id);

    expect($ownMethod->refresh()->is_active)->toBeFalse();
});

it('deletes an unused method from every SSB', function (): void {
    $method = platformMethod('credit_card');

    managePlatformPaymentMethods($this->platformUser)
        ->callAction(TestAction::make('delete')->table($method))
        ->assertNotified();

    expect(PlatformPaymentMethod::query()->where('code', 'credit_card')->exists())->toBeFalse()
        ->and(PaymentMethod::query()->where('code', 'credit_card')->exists())->toBeFalse();
});

it('does not delete a method that any SSB has used for a payment', function (): void {
    $method = platformMethod('transfer');
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'payment_method_id' => tenantMethod($this->tenant, 'transfer')->id,
    ]);

    managePlatformPaymentMethods($this->platformUser)
        ->assertActionHidden(TestAction::make('delete')->table($method));

    expect(PlatformPaymentMethodResource::canDelete($method))->toBeFalse()
        ->and(fn (): ?bool => $method->delete())->toThrow(LogicException::class)
        ->and(tenantMethod($this->otherTenant, 'transfer'))->not->toBeNull();
});

it('does not delete the methods the payment flows depend on', function (string $code): void {
    managePlatformPaymentMethods($this->platformUser)
        ->assertActionHidden(TestAction::make('delete')->table(platformMethod($code)));

    expect(fn (): ?bool => platformMethod($code)->delete())->toThrow(LogicException::class);
})->with(['qris', 'va']);

it('rejects a code that is already used', function (): void {
    managePlatformPaymentMethods($this->platformUser)
        ->callAction(CreateAction::class, ['code' => 'qris', 'name' => 'QRIS ganda', 'sort_order' => 9, 'is_active' => true])
        ->assertHasFormErrors(['code']);
});

it('keeps payment method management out of the SSB dashboard', function (): void {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $this->tenant->id)->where('code', 'admin')->value('id'));

    $this->actingAs($admin, 'web')->get('/app/payment-methods')->assertNotFound();
});

it('only opens the platform page to platform administrators', function (): void {
    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform')
        ->get(PlatformPaymentMethodResource::getUrl(panel: 'platform'))
        ->assertForbidden();

    $this->actingAs($this->platformUser, 'platform')
        ->get(PlatformPaymentMethodResource::getUrl(panel: 'platform'))
        ->assertOk()
        ->assertSee('Metode Pembayaran');
});

it('stops student QRIS payments for every SSB when the platform switches QRIS off', function (): void {
    PlatformQris::factory()->create();

    expect(PlatformQris::activeFor(PlatformQrisUsage::StudentBill))->not->toBeNull();

    platformMethod('qris')->update(['is_active' => false]);

    expect(PlatformQris::activeFor(PlatformQrisUsage::StudentBill))->toBeNull();
});

it('switches the selected methods off and on again for every SSB', function (): void {
    $methods = collect([platformMethod('cash'), platformMethod('qris')]);

    $component = managePlatformPaymentMethods($this->platformUser)
        ->callTableBulkAction('deactivatePaymentMethods', $methods)
        ->assertNotified('2 metode pembayaran dinonaktifkan');

    expect(tenantMethod($this->otherTenant, 'cash')->is_active)->toBeFalse()
        ->and(tenantMethod($this->otherTenant, 'qris')->is_active)->toBeFalse()
        ->and(tenantMethod($this->otherTenant, 'va')->is_active)->toBeTrue();

    $component
        ->callTableBulkAction('activatePaymentMethods', $methods)
        ->assertNotified('2 metode pembayaran diaktifkan');

    expect(tenantMethod($this->otherTenant, 'cash')->is_active)->toBeTrue()
        ->and(tenantMethod($this->otherTenant, 'qris')->is_active)->toBeTrue();
});

it('deletes the selected methods and skips the locked ones', function (): void {
    FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'payment_method_id' => tenantMethod($this->tenant, 'transfer')->id,
    ]);

    managePlatformPaymentMethods($this->platformUser)
        ->callTableBulkAction('deletePaymentMethods', collect([
            platformMethod('credit_card'),
            platformMethod('transfer'),
            platformMethod('va'),
        ]))
        ->assertNotified('Menghapus 1 dari 3 metode pembayaran');

    expect(PlatformPaymentMethod::query()->whereIn('code', ['credit_card', 'transfer', 'va'])->pluck('code')->sort()->values()->all())
        ->toBe(['transfer', 'va'])
        ->and(tenantMethod($this->otherTenant, 'credit_card'))->toBeNull();
});
