<?php

use App\Filament\Platform\Pages\WalletReconciliation;
use App\Filament\Platform\Resources\SsbWithdrawals\Pages\ListSsbWithdrawals;
use App\Filament\Platform\Resources\StudentPaymentVerifications\Pages\ListStudentPaymentVerifications;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\SsbPayoutAccount;
use App\Models\SsbWallet;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SsbWithdrawalService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    Storage::fake('s3');
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));
});

function tzWithdrawal(Tenant $tenant): SsbWithdrawal
{
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'));
    $wallet = SsbWallet::factory()->create(['tenant_id' => $tenant->id, 'balance_amount' => 500_000]);
    SsbWalletEntry::factory()->create(['ssb_wallet_id' => $wallet->id, 'amount' => 500_000, 'balance_after' => 500_000]);
    SsbPayoutAccount::factory()->create(['tenant_id' => $tenant->id]);

    return app(SsbWithdrawalService::class)->request($admin, 100_000);
}

it('records the withdrawal transfer time at confirmation and shows it in Western Indonesia Time', function (): void {
    $this->travelTo('2026-12-11 03:00:00');
    $withdrawal = tzWithdrawal($this->tenant);

    Livewire::test(ListSsbWithdrawals::class)
        ->callAction(TestAction::make('markPaid')->table($withdrawal), [
            'proof' => UploadedFile::fake()->image('transfer.png'),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified('Penarikan ditandai sudah ditransfer');

    expect($withdrawal->refresh()->paid_at->toDateTimeString())->toBe('2026-12-11 03:00:00');

    Livewire::test(ListSsbWithdrawals::class)
        ->set('activeTab', 'all')
        ->assertTableColumnFormattedStateSet('paid_at', '11 Des 2026 10:00', $withdrawal);
});

it('asks only for a transfer proof and an optional note when confirming a withdrawal', function (): void {
    $withdrawal = tzWithdrawal($this->tenant);

    Livewire::test(ListSsbWithdrawals::class)
        ->mountAction(TestAction::make('markPaid')->table($withdrawal))
        ->tap(fn ($page) => expect(array_keys($page->get('mountedActions.0.data')))->toBe(['proof', 'notes']))
        ->tap(fn ($page) => expect($page->instance()->getSchema('mountedActionSchema0')->toHtml())->toContain('JPG, PNG, atau WebP, maksimal 5 MB'))
        ->callMountedAction()
        ->assertHasActionErrors(['proof' => 'required'])
        ->assertHasNoActionErrors(['notes']);
});

it('counts a submission made just after midnight in Jakarta as submitted today', function (): void {
    $this->travelTo('2026-12-11 18:00:00');
    $today = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => FinanceBill::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'provider' => FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS,
        'status' => 'pending',
        'created_at' => '2026-12-11 17:30:00',
    ]);
    $yesterday = FinancePaymentAttempt::factory()->create([
        'tenant_id' => $this->tenant->id,
        'finance_bill_id' => FinanceBill::factory()->create(['tenant_id' => $this->tenant->id])->id,
        'provider' => FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS,
        'status' => 'pending',
        'created_at' => '2026-12-11 16:30:00',
    ]);

    Livewire::test(ListStudentPaymentVerifications::class)
        ->filterTable('period', 'today')
        ->assertCanSeeTableRecords([$today])
        ->assertCanNotSeeTableRecords([$yesterday])
        ->resetTableFilters()
        ->filterTable('submitted_range', ['from' => '2026-12-12', 'until' => '2026-12-12'])
        ->assertCanSeeTableRecords([$today])
        ->assertCanNotSeeTableRecords([$yesterday])
        ->assertTableColumnFormattedStateSet('created_at', '12 Des 2026 00:30', $today);
});

it('opens reconciliation on the Jakarta calendar day', function (): void {
    $this->travelTo('2026-11-30 18:00:00');

    Livewire::test(WalletReconciliation::class)
        ->assertSet('from', '2026-12-01')
        ->assertSet('until', '2026-12-01');
});
