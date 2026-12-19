<?php

use App\Exceptions\ApiException;
use App\Filament\App\Resources\SsbPayoutAccounts\Pages\ManageSsbPayoutAccounts;
use App\Filament\App\Resources\SsbPayoutAccounts\SsbPayoutAccountResource;
use App\Filament\App\Resources\SsbWalletEntries\Pages\ListSsbWalletEntries;
use App\Filament\App\Resources\SsbWalletEntries\SsbWalletEntryResource;
use App\Filament\Platform\Pages\PaymentFeeConfiguration;
use App\Filament\Platform\Pages\WalletReconciliation;
use App\Filament\Platform\Resources\SsbWithdrawals\Pages\ListSsbWithdrawals as PlatformListSsbWithdrawals;
use App\Filament\Platform\Resources\SsbWithdrawals\Widgets\SsbWithdrawalSummaryStats;
use App\Models\FinanceBill;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\PaymentFeePolicy;
use App\Models\PlatformQris;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\SsbPayoutAccount;
use App\Models\SsbWallet;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SsbWalletLedger;
use App\Services\SsbWalletOverviewService;
use App\Services\SsbWithdrawalService;
use App\Services\StudentBillPaymentVerifier;
use App\Services\StudentBillQrisPaymentService;
use App\Services\WalletReconciliationService;
use App\Support\SsbBankCatalog;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    Storage::fake('s3');
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

function wdAdmin(Tenant $tenant): User
{
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'));

    return $admin;
}

function wdOtherTenantAdmin(): User
{
    $tenant = Tenant::factory()->create(['status' => 'active']);
    Role::query()->updateOrCreate(['tenant_id' => $tenant->id, 'code' => 'admin'], ['name' => 'Administrator', 'is_system' => true]);

    return wdAdmin($tenant);
}

function wdFundWallet(Tenant $tenant, int $balance): SsbWallet
{
    $wallet = SsbWallet::factory()->create(['tenant_id' => $tenant->id, 'balance_amount' => $balance]);
    SsbWalletEntry::factory()->create(['ssb_wallet_id' => $wallet->id, 'amount' => $balance, 'balance_after' => $balance]);

    return $wallet;
}

function wdPayoutAccount(Tenant $tenant): SsbPayoutAccount
{
    return SsbPayoutAccount::factory()->create(['tenant_id' => $tenant->id, 'bank_name' => 'Bank Mandiri', 'account_number' => '1234567890', 'account_holder_name' => 'SSB Development', 'is_default' => true]);
}

function wdTransferProof(): UploadedFile
{
    return UploadedFile::fake()->image('transfer.png', 300, 300);
}

/** @return array{0: FinanceBill, 1: FinancePaymentAttempt} */
function wdVerifiedPayment(Tenant $tenant, int $amount = 500_000): array
{
    PlatformQris::query()->exists() || PlatformQris::factory()->create();
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => $amount,
        'original_amount' => $amount,
        'status' => 'issued',
    ]);
    $attempt = app(StudentBillQrisPaymentService::class)->submit($student, $bill, UploadedFile::fake()->image('bukti.png', 300, 300), now()->subMinute()->toDateTimeString());
    app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create());

    return [$bill, $attempt->refresh()];
}

it('creates normalized payout accounts, makes the first one default and keeps one default', function (): void {
    $admin = wdAdmin($this->tenant);
    $service = app(SsbWithdrawalService::class);

    $first = $service->createPayoutAccount($admin, ['bank_name' => ' BCA ', 'account_number' => '123 456 7890', 'account_holder_name' => ' SSB Garuda ']);
    $second = $service->createPayoutAccount($admin, ['bank_name' => 'BNI', 'account_number' => '999999', 'account_holder_name' => 'SSB Garuda']);
    $third = $service->createPayoutAccount($admin, ['bank_name' => 'BRI', 'account_number' => '777777', 'account_holder_name' => 'SSB Garuda'], makeDefault: true);

    expect($first->account_number)->toBe('1234567890')
        ->and($first->bank_name)->toBe('BCA')
        ->and($first->account_holder_name)->toBe('SSB Garuda')
        ->and($first->maskedAccountNumber())->toBe('••••••7890')
        ->and($first->refresh()->is_default)->toBeFalse()
        ->and($second->refresh()->is_default)->toBeFalse()
        ->and($third->refresh()->is_default)->toBeTrue()
        ->and(SsbPayoutAccount::query()->where('tenant_id', $this->tenant->id)->where('is_default', true)->count())->toBe(1);

    $service->setDefaultPayoutAccount($admin, $second);

    expect($second->refresh()->is_default)->toBeTrue()
        ->and($third->refresh()->is_default)->toBeFalse()
        ->and($service->defaultPayoutAccount((string) $this->tenant->id)?->getKey())->toBe($second->getKey());
});

it('rejects duplicate accounts and keeps accounts private to their SSB', function (): void {
    $admin = wdAdmin($this->tenant);
    $service = app(SsbWithdrawalService::class);
    $account = $service->createPayoutAccount($admin, ['bank_name' => 'BCA', 'account_number' => '12345678', 'account_holder_name' => 'SSB Garuda']);
    $other = $service->createPayoutAccount($admin, ['bank_name' => 'BNI', 'account_number' => '87654321', 'account_holder_name' => 'SSB Garuda']);

    expect(fn () => $service->createPayoutAccount($admin, ['bank_name' => 'BCA', 'account_number' => '1234 5678', 'account_holder_name' => 'Lain']))
        ->toThrow(ApiException::class, 'sudah terdaftar')
        ->and(fn () => $service->updatePayoutAccount($admin, $other, ['bank_name' => 'BCA', 'account_number' => '12345678', 'account_holder_name' => 'Lain']))
        ->toThrow(ApiException::class, 'sudah terdaftar');

    $updated = $service->updatePayoutAccount($admin, $account, ['bank_name' => 'BCA', 'account_number' => '12345678', 'account_holder_name' => 'SSB Baru']);

    expect($updated->account_holder_name)->toBe('SSB Baru');

    $stranger = wdOtherTenantAdmin();

    expect(fn () => $service->updatePayoutAccount($stranger, $account, ['bank_name' => 'BRI', 'account_number' => '55555', 'account_holder_name' => 'X']))
        ->toThrow(ApiException::class, 'tidak ditemukan')
        ->and(fn () => $service->setDefaultPayoutAccount($stranger, $account))
        ->toThrow(ApiException::class, 'tidak ditemukan')
        ->and(fn () => $service->deletePayoutAccount($stranger, $account))
        ->toThrow(ApiException::class, 'tidak ditemukan');
    expect(SsbPayoutAccount::query()->whereKey($account->getKey())->exists())->toBeTrue();
});

it('deletes an account, promotes another to default and never changes waiting withdrawals', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 400_000);
    $service = app(SsbWithdrawalService::class);
    $first = $service->createPayoutAccount($admin, ['bank_name' => 'BCA', 'account_number' => '11112222', 'account_holder_name' => 'SSB Satu']);
    $second = $service->createPayoutAccount($admin, ['bank_name' => 'BNI', 'account_number' => '33334444', 'account_holder_name' => 'SSB Dua']);

    $withdrawal = $service->request($admin, 100_000, (string) $second->getKey());

    expect($withdrawal->bank_name)->toBe('BNI')
        ->and($withdrawal->account_number)->toBe('33334444');

    $service->deletePayoutAccount($admin, $second);
    $service->updatePayoutAccount($admin, $first, ['bank_name' => 'BCA', 'account_number' => '11112222', 'account_holder_name' => 'SSB Satu Baru']);

    expect(SsbPayoutAccount::query()->whereKey($second->getKey())->exists())->toBeFalse()
        ->and($withdrawal->refresh()->account_number)->toBe('33334444')
        ->and($first->refresh()->is_default)->toBeTrue();

    $service->cancel($admin, $withdrawal);
    $defaultWithdrawal = $service->request($admin, 100_000);

    expect($defaultWithdrawal->bank_name)->toBe('BCA')
        ->and(fn () => $service->request($admin, 50_000, (string) $second->getKey()))
        ->toThrow(ApiException::class, 'Lengkapi rekening');
});

it('keeps people without finance permission from managing money', function (): void {
    $plain = User::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);

    expect(fn () => app(SsbWithdrawalService::class)->createPayoutAccount($plain, ['bank_name' => 'BCA', 'account_number' => '12345', 'account_holder_name' => 'X']))
        ->toThrow(ApiException::class, 'tidak memiliki izin')
        ->and(fn () => app(SsbWithdrawalService::class)->request($plain, 100_000))
        ->toThrow(ApiException::class, 'tidak memiliki izin');
});

it('holds the amount from the wallet the moment a withdrawal is requested', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $platformAdmin = PlatformUser::factory()->create();

    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 200_000);
    $entry = SsbWalletEntry::query()->where('direction', 'debit')->firstOrFail();

    expect($platformAdmin->notifications()->sole()->data['title'])->toBe('Penarikan dana menunggu transfer')
        ->and($platformAdmin->notifications()->sole()->data['actions'][0]['url'])->toBe('/platform/ssb-withdrawals?tab=requested');

    expect($withdrawal->status)->toBe('requested')
        ->and($withdrawal->amount)->toBe(200_000)
        ->and($withdrawal->bank_name)->toBe('Bank Mandiri')
        ->and($withdrawal->account_number)->toBe('1234567890')
        ->and($withdrawal->requested_by_user_id)->toBe($admin->id)
        ->and(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(300_000)
        ->and($entry->amount)->toBe(200_000)
        ->and($entry->balance_after)->toBe(300_000)
        ->and($entry->source_type)->toBe('ssb_withdrawal')
        ->and($entry->source_id)->toBe($withdrawal->id);
});

it('refuses withdrawals that cannot be honoured and leaves the balance alone', function (int $amount, string $message): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 100_000);
    wdPayoutAccount($this->tenant);

    expect(fn () => app(SsbWithdrawalService::class)->request($admin, $amount))->toThrow(ApiException::class, $message);
    expect(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(100_000)
        ->and(SsbWithdrawal::query()->count())->toBe(0);
})->with([
    'below minimum' => [9_999, 'minimal'],
    'above balance' => [100_001, 'tidak mencukupi'],
    'zero' => [0, 'minimal'],
]);

it('needs a payout account before any withdrawal', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 100_000);

    expect(fn () => app(SsbWithdrawalService::class)->request($admin, 50_000))->toThrow(ApiException::class, 'rekening pencairan');
});

it('allows only one waiting withdrawal at a time', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    app(SsbWithdrawalService::class)->request($admin, 100_000);

    expect(fn () => app(SsbWithdrawalService::class)->request($admin, 100_000))->toThrow(ApiException::class, 'menunggu proses');
    expect(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(400_000);
});

it('returns the held amount when the SSB cancels', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 200_000);
    $platformAdmin = PlatformUser::factory()->create();

    $cancelled = app(SsbWithdrawalService::class)->cancel($admin, $withdrawal);
    expect($platformAdmin->notifications()->sole()->data['title'])->toBe('Penarikan dana dibatalkan SSB');

    expect($cancelled->status)->toBe('cancelled')
        ->and(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(500_000)
        ->and(SsbWalletEntry::query()->where('source_type', 'ssb_withdrawal_reversal')->count())->toBe(1)
        ->and(fn () => app(SsbWithdrawalService::class)->cancel($admin, $withdrawal->fresh()))->toThrow(ApiException::class, 'sudah diproses');
    expect(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(500_000);
});

it('does not let another SSB cancel a withdrawal', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 200_000);

    expect(fn () => app(SsbWithdrawalService::class)->cancel(wdOtherTenantAdmin(), $withdrawal))->toThrow(ApiException::class, 'tidak ditemukan');
    expect($withdrawal->fresh()->status)->toBe('requested');
});

it('marks a withdrawal as transferred with proof and keeps the wallet debited', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 200_000);
    $platformUser = PlatformUser::factory()->create();

    $paid = app(SsbWithdrawalService::class)->markPaid($platformUser, $withdrawal, wdTransferProof(), '  Ditransfer via m-banking.  ');

    expect($paid->status)->toBe('paid')
        ->and($paid->notes)->toBe('Ditransfer via m-banking.')
        ->and($paid->reviewed_by_platform_user_id)->toBe($platformUser->id)
        ->and($paid->paid_at)->not->toBeNull()
        ->and($paid->transfer_proof_path)->toStartWith('ssb-withdrawal-proofs/' . $this->tenant->id . '/' . $withdrawal->id . '/')
        ->and(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(300_000)
        ->and(Notification::query()->where('user_id', $admin->id)->where('type', 'ssb_withdrawal_paid')->exists())->toBeTrue();

    Storage::disk('s3')->assertExists($paid->transfer_proof_path);
});

it('validates the transfer proof and note before marking a withdrawal paid', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 200_000);
    $platformUser = PlatformUser::factory()->create();
    $service = app(SsbWithdrawalService::class);

    expect(fn () => $service->markPaid($platformUser, $withdrawal, wdTransferProof(), str_repeat('a', 1001)))->toThrow(ApiException::class, 'Catatan maksimal')
        ->and(fn () => $service->markPaid($platformUser, $withdrawal, UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')))->toThrow(ApiException::class, 'Bukti transfer')
        ->and(fn () => $service->markPaid(PlatformUser::factory()->create(['is_active' => false]), $withdrawal, wdTransferProof()))->toThrow(ApiException::class, 'tidak aktif');

    expect($withdrawal->fresh()->status)->toBe('requested')
        ->and(Storage::disk('s3')->allFiles())->toBe([]);
});

it('rejects a withdrawal with a reason and returns the balance', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 200_000);
    $service = app(SsbWithdrawalService::class);
    $platformUser = PlatformUser::factory()->create();

    expect(fn () => $service->reject($platformUser, $withdrawal, ' '))->toThrow(ApiException::class, 'Alasan penolakan');

    $rejected = $service->reject($platformUser, $withdrawal, 'Nama rekening tidak sesuai.');

    expect($rejected->status)->toBe('rejected')
        ->and($rejected->rejection_reason)->toBe('Nama rekening tidak sesuai.')
        ->and(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(500_000)
        ->and(Notification::query()->where('user_id', $admin->id)->where('type', 'ssb_withdrawal_rejected')->exists())->toBeTrue();
});

it('processes a withdrawal only once whichever way it is decided', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 200_000);
    $service = app(SsbWithdrawalService::class);
    $platformUser = PlatformUser::factory()->create();
    $service->markPaid($platformUser, $withdrawal, wdTransferProof());

    expect(fn () => $service->reject($platformUser, $withdrawal->fresh(), 'Terlambat'))->toThrow(ApiException::class, 'sudah diproses')
        ->and(fn () => $service->markPaid($platformUser, $withdrawal->fresh(), wdTransferProof()))->toThrow(ApiException::class, 'sudah diproses')
        ->and(fn () => $service->cancel($admin, $withdrawal->fresh()))->toThrow(ApiException::class, 'sudah diproses');

    expect(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(300_000)
        ->and(Storage::disk('s3')->allFiles())->toHaveCount(1);
});

it('debits and reverses a withdrawal exactly once and never below zero', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 100_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 60_000);
    $ledger = app(SsbWalletLedger::class);

    $again = DB::transaction(fn () => $ledger->debitWithdrawal($withdrawal, 'Ulang'));
    $oversized = SsbWithdrawal::factory()->create(['tenant_id' => $this->tenant->id, 'ssb_wallet_id' => $withdrawal->ssb_wallet_id, 'amount' => 500_000]);

    expect($again->source_id)->toBe($withdrawal->id)
        ->and(SsbWalletEntry::query()->where('direction', 'debit')->count())->toBe(1)
        ->and($ledger->balanceFor((string) $this->tenant->id))->toBe(40_000)
        ->and(fn () => DB::transaction(fn () => $ledger->debitWithdrawal($oversized, 'Terlalu besar')))->toThrow(ApiException::class, 'tidak mencukupi')
        ->and($ledger->balanceFor((string) $this->tenant->id))->toBe(40_000);
});

it('lets an SSB admin set the payout account, request and cancel a withdrawal from Dompet Digital', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    $this->actingAs($admin, 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ListSsbWalletEntries::class)
        ->assertSee('Rp 500.000')
        ->assertActionVisible('requestWithdrawal')
        ->assertActionDisabled('requestWithdrawal');

    Livewire::test(ManageSsbPayoutAccounts::class)
        ->assertActionVisible('createAccount')
        ->callAction('createAccount', ['bank_name' => 'Bank Rakyat Indonesia (BRI)', 'account_number' => '55555 6666', 'account_holder_name' => 'SSB Elang'])
        ->assertNotified('Rekening pencairan ditambahkan')
        ->assertActionVisible('createAccount');

    Livewire::test(ListSsbWalletEntries::class)
        ->assertActionEnabled('requestWithdrawal')
        ->callAction('requestWithdrawal', ['amount' => 9_000, 'payout_account_id' => SsbPayoutAccount::query()->value('id')])
        ->assertHasActionErrors(['amount']);

    Livewire::test(ListSsbWalletEntries::class)
        ->mountAction('requestWithdrawal')
        ->set('mountedActions.0.data.amount', '9.000')
        ->assertHasErrors(['mountedActions.0.data.amount' => 'min'])
        ->tap(fn ($page) => expect($page->errors()->first('mountedActions.0.data.amount'))->toStartWith('Penarikan minimal Rp'))
        ->set('mountedActions.0.data.amount', '900.000')
        ->assertHasErrors(['mountedActions.0.data.amount' => 'max'])
        ->tap(fn ($page) => expect($page->errors()->first('mountedActions.0.data.amount'))->toStartWith('Nominal melebihi saldo yang dapat ditarik'))
        ->set('mountedActions.0.data.amount', '100.000')
        ->assertHasNoErrors();

    Livewire::test(ListSsbWalletEntries::class)
        ->callAction('requestWithdrawal', ['amount' => '100.000', 'payout_account_id' => SsbPayoutAccount::query()->value('id')])
        ->assertNotified('Penarikan diajukan');

    expect((int) SsbWithdrawal::query()->value('amount'))->toBe(100_000);

    $withdrawal = SsbWithdrawal::query()->firstOrFail();
    $entry = SsbWalletEntry::query()->where('source_type', SsbWalletEntry::SOURCE_WITHDRAWAL)->firstOrFail();

    expect($withdrawal->bank_name)->toBe('Bank Rakyat Indonesia (BRI)')
        ->and($withdrawal->account_number)->toBe('555556666')
        ->and(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(400_000);

    Livewire::test(ListSsbWalletEntries::class)
        ->assertActionDisabled('requestWithdrawal')
        ->assertCanSeeTableRecords([$entry])
        ->assertActionHidden(TestAction::make('viewProof')->table($entry))
        ->callAction(TestAction::make('cancel')->table($entry))
        ->assertNotified('Penarikan dibatalkan');

    expect($withdrawal->refresh()->status)->toBe('cancelled')
        ->and(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(500_000);
});

it('lets an SSB admin add, edit, set default and delete payout accounts from the table', function (): void {
    $admin = wdAdmin($this->tenant);
    $this->actingAs($admin, 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::test(ManageSsbPayoutAccounts::class)
        ->assertSee('Belum ada rekening pencairan')
        ->callAction('createAccount', ['bank_name' => 'Bank Mandiri', 'account_number' => '99887766', 'account_holder_name' => 'SSB Satu', 'is_default' => false])
        ->assertNotified('Rekening pencairan ditambahkan')
        ->callAction('createAccount', ['bank_name' => 'Bank Negara Indonesia (BNI)', 'account_number' => '11223344', 'account_holder_name' => 'SSB Dua', 'is_default' => false])
        ->assertNotified('Rekening pencairan ditambahkan');

    $first = SsbPayoutAccount::query()->where('bank_name', 'Bank Mandiri')->firstOrFail();
    $second = SsbPayoutAccount::query()->where('bank_name', 'Bank Negara Indonesia (BNI)')->firstOrFail();

    expect($first->is_default)->toBeTrue()
        ->and($second->is_default)->toBeFalse();

    $component
        ->assertCanSeeTableRecords([$first, $second])
        ->assertActionHidden(TestAction::make('setDefault')->table($first))
        ->assertActionVisible(TestAction::make('setDefault')->table($second))
        ->callAction(TestAction::make('setDefault')->table($second))
        ->assertNotified('Rekening utama diperbarui')
        ->callAction(TestAction::make('editAccount')->table($first), ['bank_name' => 'Bank Mandiri', 'account_number' => '99887755', 'account_holder_name' => 'SSB Satu Baru', 'is_default' => false])
        ->assertNotified('Rekening pencairan diperbarui')
        ->callAction(TestAction::make('deleteAccount')->table($second))
        ->assertNotified('Rekening pencairan dihapus');

    expect($first->refresh()->account_number)->toBe('99887755')
        ->and($first->is_default)->toBeTrue()
        ->and(SsbPayoutAccount::query()->whereKey($second->getKey())->exists())->toBeFalse();
});

it('shows a readable error when a payout account is saved twice', function (): void {
    $this->actingAs(wdAdmin($this->tenant), 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    wdPayoutAccount($this->tenant);

    Livewire::test(ManageSsbPayoutAccounts::class)
        ->callAction('createAccount', ['bank_name' => 'Bank Mandiri', 'account_number' => '1234567890', 'account_holder_name' => 'SSB Development', 'is_default' => false])
        ->assertNotified('Tidak dapat memproses permintaan');

    expect(SsbPayoutAccount::query()->where('tenant_id', $this->tenant->id)->count())->toBe(1);
});

it('shows each SSB only its own wallet entries and payout account and hides them from people without permission', function (): void {
    $foreignWallet = SsbWallet::factory()->create();
    $foreignEntry = SsbWalletEntry::factory()->create(['ssb_wallet_id' => $foreignWallet->id]);
    $foreignAccount = SsbPayoutAccount::factory()->create();
    wdFundWallet($this->tenant, 200_000);
    $ownEntry = SsbWalletEntry::query()->where('tenant_id', $this->tenant->id)->firstOrFail();
    $ownAccount = wdPayoutAccount($this->tenant);
    $this->actingAs(wdAdmin($this->tenant), 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ListSsbWalletEntries::class)
        ->assertCanSeeTableRecords([$ownEntry])
        ->assertCanNotSeeTableRecords([$foreignEntry]);

    Livewire::test(ManageSsbPayoutAccounts::class)
        ->assertCanSeeTableRecords([$ownAccount])
        ->assertCanNotSeeTableRecords([$foreignAccount]);

    $viewer = User::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
    $this->actingAs($viewer, 'web');

    expect(SsbWalletEntryResource::canViewAny())->toBeFalse()
        ->and(SsbPayoutAccountResource::canViewAny())->toBeFalse();
});

it('summarizes the Dompet Digital card from the wallet, withdrawals and this month credits', function (): void {
    $admin = wdAdmin($this->tenant);
    wdVerifiedPayment($this->tenant, 400_000);
    wdPayoutAccount($this->tenant);
    $service = app(SsbWithdrawalService::class);
    $paid = $service->request($admin, 60_000);
    $service->markPaid(PlatformUser::factory()->create(), $paid, wdTransferProof());
    $service->request($admin, 70_000);

    $overview = app(SsbWalletOverviewService::class);
    $summary = $overview->summary((string) $this->tenant->id);
    $card = $overview->accountCards((string) $this->tenant->id)[0];

    expect($summary['balance'])->toBe(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))
        ->and($summary['pending'])->toBe(70_000)
        ->and($summary['paid_out'])->toBe(60_000)
        ->and($summary['incoming_this_month'])->toBeGreaterThan(0)
        ->and($summary['has_open_request'])->toBeTrue()
        ->and($summary['minimum'])->toBe($service->minimumAmount())
        ->and($overview->recentEntries((string) $this->tenant->id, 2))->toHaveCount(2)
        ->and($card['account_number'])->toBe('•••• 7890')
        ->and($card['card_theme'])->toBe('mandiri')
        ->and($card['card_art'])->toBe('visa');
});

it('resolves the minimum withdrawal from the SSB, then the platform, then the default', function (): void {
    $service = app(SsbWithdrawalService::class);
    $tenantId = (string) $this->tenant->id;
    $other = Tenant::factory()->create(['status' => 'active']);

    expect($service->minimumAmount($tenantId))->toBe(10_000)
        ->and($service->minimumSource($tenantId))->toBe('default');

    PlatformSetting::query()->whereKey(1)->update(['min_withdrawal_amount' => 75_000]);

    expect($service->globalMinimumAmount())->toBe(75_000)
        ->and($service->minimumAmount($tenantId))->toBe(75_000)
        ->and($service->minimumSource($tenantId))->toBe('platform');

    $this->tenant->forceFill(['min_withdrawal_amount' => 20_000])->save();

    expect($service->minimumAmount($tenantId))->toBe(20_000)
        ->and($service->minimumSource($tenantId))->toBe('tenant')
        ->and($service->minimumAmount((string) $other->id))->toBe(75_000);
});

it('applies the per-SSB minimum when requesting a withdrawal and on the Dompet Digital card', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 300_000);
    wdPayoutAccount($this->tenant);
    $this->tenant->forceFill(['min_withdrawal_amount' => 150_000])->save();
    $service = app(SsbWithdrawalService::class);

    expect(fn () => $service->request($admin, 100_000))->toThrow(ApiException::class, 'Penarikan minimal Rp150.000')
        ->and(app(SsbWalletOverviewService::class)->summary((string) $this->tenant->id)['minimum'])->toBe(150_000);

    $this->tenant->forceFill(['min_withdrawal_amount' => 10_000])->save();

    expect($service->request($admin, 100_000)->amount)->toBe(100_000);
});

it('saves the global withdrawal rules together with the global fee policy on the single configuration page', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertFormSet(['withdrawal.min_withdrawal_amount' => 10_000, 'withdrawal.reserve_amount' => 0])
        ->fillForm(['withdrawal.min_withdrawal_amount' => 80_000, 'withdrawal.reserve_amount' => 30_000])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Konfigurasi global disimpan');

    $service = app(SsbWithdrawalService::class);

    expect($service->globalMinimumAmount())->toBe(80_000)
        ->and($service->globalReserveAmount())->toBe(30_000);

    Livewire::test(PaymentFeeConfiguration::class)
        ->fillForm(['withdrawal.min_withdrawal_amount' => 0])
        ->call('save')
        ->assertHasFormErrors(['withdrawal.min_withdrawal_amount']);

    expect($service->globalMinimumAmount())->toBe(80_000);
});

it('sets withdrawal rules per SSB without freezing its fee policy, and resets everything to global', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));
    $other = Tenant::factory()->create(['status' => 'active']);
    $service = app(SsbWithdrawalService::class);
    $service->updateGlobalRules(80_000, 30_000);

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertCanSeeTableRecords([$this->tenant, $other])
        ->assertTableActionHidden('resetToGlobal', $this->tenant)
        ->callAction(TestAction::make('customize')->table($this->tenant), [
            'custom_fee' => false,
            'min_withdrawal_amount' => 25_000,
            'reserve_amount' => null,
        ])
        ->assertHasNoFormErrors()
        ->assertNotified('Konfigurasi khusus ' . $this->tenant->name . ' disimpan')
        ->assertTableActionVisible('resetToGlobal', $this->tenant)
        ->assertTableActionHidden('resetToGlobal', $other);

    expect($service->minimumAmount((string) $this->tenant->id))->toBe(25_000)
        ->and($service->reserveAmount((string) $this->tenant->id))->toBe(30_000)
        ->and($service->minimumAmount((string) $other->id))->toBe(80_000)
        ->and(PaymentFeePolicy::query()->where('tenant_id', $this->tenant->id)->exists())->toBeFalse();

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction(TestAction::make('customize')->table($this->tenant), [
            'custom_fee' => true,
            'platform_fee_mode' => 'fixed',
            'platform_fee_fixed_amount' => 1_000,
            'mdr_percent' => 0.7,
            'payer_mode' => 'payer',
            'payer_percent' => 100,
            'min_withdrawal_amount' => 25_000,
            'reserve_amount' => 5_000,
        ])
        ->assertHasNoFormErrors();

    expect(PaymentFeePolicy::query()->where('tenant_id', $this->tenant->id)->exists())->toBeTrue()
        ->and($service->reserveAmount((string) $this->tenant->id))->toBe(5_000);

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction(TestAction::make('resetToGlobal')->table($this->tenant))
        ->assertNotified();

    expect($this->tenant->refresh()->min_withdrawal_amount)->toBeNull()
        ->and($this->tenant->reserve_amount)->toBeNull()
        ->and(PaymentFeePolicy::query()->where('tenant_id', $this->tenant->id)->exists())->toBeFalse()
        ->and($service->minimumAmount((string) $this->tenant->id))->toBe(80_000);
});

it('resolves the reserve from the SSB, then the platform, then the default of zero', function (): void {
    $service = app(SsbWithdrawalService::class);
    $tenantId = (string) $this->tenant->id;

    expect($service->reserveAmount($tenantId))->toBe(0)
        ->and($service->settingSource('reserve_amount', $tenantId))->toBe('default');

    PlatformSetting::query()->whereKey(1)->update(['reserve_amount' => 100_000]);

    expect($service->reserveAmount($tenantId))->toBe(100_000)
        ->and($service->settingSource('reserve_amount', $tenantId))->toBe('platform');

    $this->tenant->forceFill(['reserve_amount' => 0])->save();

    expect($service->reserveAmount($tenantId))->toBe(0)
        ->and($service->settingSource('reserve_amount', $tenantId))->toBe('tenant');
});

it('keeps the reserve in the wallet and only lets the rest be withdrawn', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 300_000);
    wdPayoutAccount($this->tenant);
    $this->tenant->forceFill(['reserve_amount' => 100_000])->save();
    $service = app(SsbWithdrawalService::class);

    expect($service->withdrawableAmount((string) $this->tenant->id))->toBe(200_000)
        ->and(fn () => $service->request($admin, 250_000))->toThrow(ApiException::class, 'saldo yang dapat ditarik (Rp200.000)')
        ->and(fn () => $service->request($admin, 400_000))->toThrow(ApiException::class, 'Saldo dompet tidak mencukupi');

    $service->request($admin, 200_000);

    expect(app(SsbWalletLedger::class)->balanceFor((string) $this->tenant->id))->toBe(100_000)
        ->and($service->withdrawableAmount((string) $this->tenant->id))->toBe(0);
});

it('shows the reserve, the withdrawable balance and the fee policy on the Dompet Digital card', function (): void {
    wdFundWallet($this->tenant, 300_000);
    $this->tenant->forceFill(['reserve_amount' => 120_000])->save();
    $overview = app(SsbWalletOverviewService::class);
    $summary = $overview->summary((string) $this->tenant->id);
    $policy = $overview->feePolicySummary((string) $this->tenant->id);

    expect($summary['balance'])->toBe(300_000)
        ->and($summary['reserved'])->toBe(120_000)
        ->and($summary['withdrawable'])->toBe(180_000)
        ->and($policy['source_label'])->toBe('Kebijakan Global')
        ->and($policy['payer_label'])->toBe('Ditanggung Siswa');

    $this->actingAs(wdAdmin($this->tenant), 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ListSsbWalletEntries::class)
        ->assertSee('Saldo mengendap')
        ->assertSee('Rp 180.000')
        ->assertSee('Rp 120.000')
        ->assertSee('Kebijakan Biaya Pembayaran Berlaku');
});

it('shows the configured reserve on the card even when the wallet is empty or smaller', function (): void {
    $this->tenant->forceFill(['reserve_amount' => 200_000])->save();
    $overview = app(SsbWalletOverviewService::class);

    expect($overview->summary((string) $this->tenant->id)['reserved'])->toBe(200_000);

    wdFundWallet($this->tenant, 50_000);
    $summary = $overview->summary((string) $this->tenant->id);

    expect($summary['reserved'])->toBe(200_000)
        ->and($summary['withdrawable'])->toBe(0);
});

it('shows the fee breakdown of a student payment in the history detail', function (): void {
    wdVerifiedPayment($this->tenant, 400_000);
    $payment = SsbWalletEntry::query()->where('source_type', SsbWalletEntry::SOURCE_STUDENT_PAYMENT)->firstOrFail();
    $manual = SsbWalletEntry::factory()->create([
        'ssb_wallet_id' => $payment->ssb_wallet_id,
        'tenant_id' => $this->tenant->id,
        'meta' => null,
    ]);
    $this->actingAs(wdAdmin($this->tenant), 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    $component = Livewire::test(ListSsbWalletEntries::class)
        ->assertActionVisible(TestAction::make('detail')->table($payment))
        ->assertActionHidden(TestAction::make('detail')->table($manual))
        ->mountAction(TestAction::make('detail')->table($payment));

    expect($component->instance()->getMountedAction()?->getName())->toBe('detail');
});

it('maps bank names to card themes and keeps unknown banks on the default card', function (): void {
    expect(SsbBankCatalog::cardTheme('Bank Central Asia (BCA)'))->toBe('bca')
        ->and(SsbBankCatalog::cardTheme('bca'))->toBe('bca')
        ->and(SsbBankCatalog::cardTheme('Bank Mandiri Cabang Padang'))->toBe('mandiri')
        ->and(SsbBankCatalog::cardTheme('Bank Contoh'))->toBe('default')
        ->and(SsbBankCatalog::options('Bank Contoh'))->toHaveKey('Bank Contoh')
        ->and(SsbBankCatalog::options())->not->toHaveKey('Bank Contoh');
});

it('labels wallet entries by type and withdrawal status for the history table', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 300_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 100_000);
    $hold = SsbWalletEntry::query()->where('source_id', $withdrawal->id)->firstOrFail();

    expect($hold->typeLabel())->toBe('Penarikan saldo')
        ->and($hold->statusLabel())->toBe('Menunggu transfer');

    app(SsbWithdrawalService::class)->reject(PlatformUser::factory()->create(), $withdrawal, 'Rekening salah.');
    $reversal = SsbWalletEntry::query()->where('source_type', SsbWalletEntry::SOURCE_WITHDRAWAL_REVERSAL)->firstOrFail();

    expect($hold->refresh()->load('withdrawal')->statusLabel())->toBe('Ditolak')
        ->and($reversal->typeLabel())->toBe('Pengembalian saldo')
        ->and($reversal->statusLabel())->toBe('Dikembalikan');
});

it('lets Platform mark a withdrawal transferred with a proof, and reject another', function (): void {
    $admin = wdAdmin($this->tenant);
    $wallet = wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $toPay = app(SsbWithdrawalService::class)->request($admin, 100_000);
    app(SsbWithdrawalService::class)->cancel($admin, $toPay->refresh());
    $toPay = app(SsbWithdrawalService::class)->request($admin, 100_000);
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(PlatformListSsbWithdrawals::class)
        ->assertCanSeeTableRecords([$toPay])
        ->assertActionHidden(TestAction::make('viewProof')->table($toPay))
        ->callAction(TestAction::make('markPaid')->table($toPay), [
            'proof' => wdTransferProof(),
        ])
        ->assertNotified('Penarikan ditandai sudah ditransfer')
        ->assertActionVisible(TestAction::make('viewProof')->table($toPay->refresh()))
        ->assertActionHidden(TestAction::make('markPaid')->table($toPay));

    expect($toPay->refresh()->status)->toBe('paid')->and($toPay->notes)->toBeNull()->and($toPay->paid_at)->not->toBeNull();

    $second = app(SsbWithdrawalService::class)->request($admin, 150_000);

    Livewire::test(PlatformListSsbWithdrawals::class)
        ->callAction(TestAction::make('reject')->table($second), ['reason' => 'Rekening tidak valid.'])
        ->assertNotified('Penarikan ditolak');

    expect($second->refresh()->status)->toBe('rejected')
        ->and($wallet->refresh()->balance_amount)->toBe(400_000);
});

it('serves transfer proofs to the owning SSB and Platform only', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 100_000);
    app(SsbWithdrawalService::class)->markPaid(PlatformUser::factory()->create(), $withdrawal, wdTransferProof());
    $appUrl = route('app.ssb-withdrawal-proofs.download', ['withdrawal' => $withdrawal, 'inline' => 1]);
    $platformUrl = route('platform.ssb-withdrawal-proofs.download', ['withdrawal' => $withdrawal, 'inline' => 1]);

    $this->actingAs($admin, 'web')->get($appUrl)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs(wdOtherTenantAdmin(), 'web')->get($appUrl)->assertForbidden();
    $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]), 'web')->get($appUrl)->assertForbidden();
    $this->actingAs(PlatformUser::factory()->create(), 'platform')->get($platformUrl)->assertOk();
    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform')->get($platformUrl)->assertForbidden();
});

it('keeps transfer proofs closed to anonymous visitors', function (): void {
    $withdrawal = SsbWithdrawal::factory()->create();

    $this->get(route('app.ssb-withdrawal-proofs.download', ['withdrawal' => $withdrawal]))->assertRedirect();
    $this->get(route('platform.ssb-withdrawal-proofs.download', ['withdrawal' => $withdrawal]))->assertRedirect();
});

it('reconciles payments, fees, ledger, withdrawals and balances without findings', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);
    wdVerifiedPayment($this->tenant, 300_000);
    $admin = wdAdmin($this->tenant);
    wdPayoutAccount($this->tenant);
    $service = app(SsbWithdrawalService::class);
    $paid = $service->request($admin, 200_000);
    $service->markPaid(PlatformUser::factory()->create(), $paid, wdTransferProof());
    $service->request($admin, 100_000);

    $report = app(WalletReconciliationService::class)->report();
    $row = $report['rows'][0];

    expect($report['rows'])->toHaveCount(1)
        ->and($row['payments_count'])->toBe(2)
        ->and($row['net_credited'])->toBe(800_000)
        ->and($row['gross_amount'])->toBe($row['mdr_amount'] + $row['platform_fee_amount'] + $row['net_credited'])
        ->and($row['withdrawals_paid'])->toBe(200_000)
        ->and($row['withdrawals_held'])->toBe(100_000)
        ->and($row['balance'])->toBe(500_000)
        ->and($row['ledger_balance'])->toBe(500_000)
        ->and($row['issues'])->toBe([])
        ->and($report['issues_count'])->toBe(0)
        ->and($report['totals']['balance'])->toBe(500_000)
        ->and($row['net_credited'])->toBe($row['balance'] + $row['withdrawals_paid'] + $row['withdrawals_held']);
});

it('flags a wallet balance that no longer matches the ledger', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);
    SsbWallet::query()->where('tenant_id', $this->tenant->id)->update(['balance_amount' => 999_999]);

    $report = app(WalletReconciliationService::class)->report();

    expect($report['issues_count'])->toBeGreaterThan(0)
        ->and($report['rows'][0]['issues'][0])->toContain('Saldo dompet');
});

it('flags a verified payment that never reached the ledger', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);
    SsbWalletEntry::query()->delete();
    SsbWallet::query()->update(['balance_amount' => 0]);

    $issues = app(WalletReconciliationService::class)->report()['rows'][0]['issues'];

    expect(implode(' ', $issues))->toContain('belum tercatat di buku besar');
});

it('flags withdrawal money that the ledger and the withdrawals disagree on', function (): void {
    $admin = wdAdmin($this->tenant);
    wdFundWallet($this->tenant, 500_000);
    wdPayoutAccount($this->tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 100_000);
    SsbWithdrawal::query()->whereKey($withdrawal->id)->update(['status' => 'paid']);
    SsbWithdrawal::query()->whereKey($withdrawal->id)->update(['amount' => 90_000]);

    $issues = app(WalletReconciliationService::class)->report()['rows'][0]['issues'];

    expect(implode(' ', $issues))->toContain('Dana penarikan pada buku besar');
});

it('flags unbalanced fee breakdowns', function (): void {
    [, $attempt] = wdVerifiedPayment($this->tenant, 500_000);
    FinancePaymentAttempt::query()->whereKey($attempt->id)->update(['mdr_amount' => $attempt->mdr_amount + 1000]);

    $issues = app(WalletReconciliationService::class)->report()['rows'][0]['issues'];

    expect(implode(' ', $issues))->toContain('rincian biaya yang tidak seimbang');
});

it('limits period flows to the chosen dates but keeps balances and integrity lifetime-wide', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);

    $future = app(WalletReconciliationService::class)->report(now()->addDay(), now()->addDays(2));
    $today = app(WalletReconciliationService::class)->report(now()->startOfDay(), now()->endOfDay());

    expect($future['rows'][0]['payments_count'])->toBe(0)
        ->and($future['rows'][0]['net_credited'])->toBe(0)
        ->and($future['rows'][0]['balance'])->toBe(500_000)
        ->and($future['rows'][0]['issues'])->toBe([])
        ->and($today['rows'][0]['payments_count'])->toBe(1)
        ->and($today['rows'][0]['net_credited'])->toBe(500_000);
});

it('can report on a single SSB and includes the competition fee receivable', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);
    $other = Tenant::factory()->create(['status' => 'active']);
    SsbWallet::factory()->create(['tenant_id' => $other->id]);

    $all = app(WalletReconciliationService::class)->report();
    $single = app(WalletReconciliationService::class)->report(null, null, (string) $this->tenant->id);

    expect($all['rows'])->toHaveCount(2)
        ->and($single['rows'])->toHaveCount(1)
        ->and($single['rows'][0]['tenant_id'])->toBe((string) $this->tenant->id)
        ->and($single['competition_platform_fee_receivable'])->toBe(0);
});

it('shows Platform the reconciliation page and exports it', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);
    $platformUser = PlatformUser::factory()->create();
    $this->actingAs($platformUser, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    $this->get('/platform/wallet-reconciliation')->assertOk()->assertSee('Rekonsiliasi Dompet');

    Livewire::test(WalletReconciliation::class)
        ->assertSee('Semua sesuai')
        ->assertSee('Rp500.000')
        ->set('from', now()->addDay()->toDateString())
        ->set('until', now()->addDays(2)->toDateString())
        ->assertSee('Rp0')
        ->set('tenantId', (string) $this->tenant->id)
        ->assertSee($this->tenant->name);

    $this->get(route('platform.wallet-reconciliation.export', ['from' => now()->toDateString(), 'until' => now()->toDateString()]))
        ->assertOk()
        ->assertDownload('rekonsiliasi-dompet-ssb.xlsx');
});

it('rejects invalid export filters and keeps the export private', function (): void {
    $this->get(route('platform.wallet-reconciliation.export'))->assertRedirect();

    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->getJson(route('platform.wallet-reconciliation.export', ['from' => 'bukan-tanggal']))
        ->assertStatus(422);
    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform')
        ->get(route('platform.wallet-reconciliation.export'))
        ->assertForbidden();
});

it('splits wallet transactions and payment settings into ordered Platform sidebar groups', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    $groups = collect(Filament::getNavigation())
        ->filter(fn (NavigationGroup $group): bool => filled($group->getLabel()))
        ->mapWithKeys(fn (NavigationGroup $group): array => [
            $group->getLabel() => collect($group->getItems())->map(fn (NavigationItem $item): string => $item->getLabel())->all(),
        ]);

    expect($groups->keys()->all())->toBe(['Kelola SSB', 'Dompet & Transaksi', 'Pengaturan Pembayaran', 'Operasional Platform'])
        ->and($groups['Dompet & Transaksi'])->toBe([
            'Rekonsiliasi Dompet',
            'Tagihan Siswa',
            'Dompet SSB',
            'Penarikan Dana SSB',
            'Pembayaran Kompetisi',
        ])
        ->and($groups['Pengaturan Pembayaran'])->toBe([
            'Metode Pembayaran',
            'QRIS Platform',
            'Konfigurasi Biaya Pembayaran dan Penarikan',
        ])
        ->and($groups['Operasional Platform'])->not->toContain('Dompet SSB', 'Rekonsiliasi Dompet', 'Konfigurasi Biaya Pembayaran dan Penarikan', 'QRIS Platform');
});

function wdPlatformRecord(Tenant $tenant, string $status, int $amount, array $overrides = []): SsbWithdrawal
{
    $wallet = SsbWallet::query()->where('tenant_id', $tenant->id)->first() ?? SsbWallet::factory()->create(['tenant_id' => $tenant->id]);

    return SsbWithdrawal::factory()->create([
        'tenant_id' => $tenant->id,
        'ssb_wallet_id' => $wallet->id,
        'status' => $status,
        'amount' => $amount,
        ...$overrides,
    ]);
}

function wdPlatformScreenUser(): PlatformUser
{
    $user = PlatformUser::factory()->create();
    test()->actingAs($user, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return $user;
}

it('filters Platform withdrawals by status tab, SSB and period immediately', function (): void {
    $other = Tenant::factory()->create();
    $requested = wdPlatformRecord($this->tenant, SsbWithdrawal::STATUS_REQUESTED, 100_000);
    $paid = wdPlatformRecord($this->tenant, SsbWithdrawal::STATUS_PAID, 50_000);
    $rejected = wdPlatformRecord($other, SsbWithdrawal::STATUS_REJECTED, 70_000);
    $old = wdPlatformRecord($this->tenant, SsbWithdrawal::STATUS_PAID, 20_000);
    $old->forceFill(['created_at' => now()->subDays(20)])->save();
    wdPlatformScreenUser();

    $component = Livewire::test(PlatformListSsbWithdrawals::class)
        ->assertCanSeeTableRecords([$requested, $paid, $rejected, $old])
        ->set('activeTab', 'requested')
        ->assertCanSeeTableRecords([$requested])
        ->assertCanNotSeeTableRecords([$paid, $rejected, $old])
        ->set('activeTab', 'all')
        ->filterTable('tenant_id', $other->getKey())
        ->assertCanSeeTableRecords([$rejected])
        ->assertCanNotSeeTableRecords([$requested, $paid, $old])
        ->resetTableFilters()
        ->filterTable('period', 'last_7_days')
        ->assertCanSeeTableRecords([$requested, $paid, $rejected])
        ->assertCanNotSeeTableRecords([$old]);

    expect($component->instance()->getTable()->hasDeferredFilters())->toBeFalse();
});

it('summarizes Platform withdrawals in cards that follow the filters but not the status tab', function (): void {
    $other = Tenant::factory()->create();
    wdPlatformRecord($this->tenant, SsbWithdrawal::STATUS_REQUESTED, 100_000);
    wdPlatformRecord($this->tenant, SsbWithdrawal::STATUS_PAID, 50_000);
    wdPlatformRecord($other, SsbWithdrawal::STATUS_REJECTED, 70_000);
    wdPlatformRecord($other, SsbWithdrawal::STATUS_CANCELLED, 30_000);
    wdPlatformScreenUser();

    Livewire::test(SsbWithdrawalSummaryStats::class, ['tableFilters' => null, 'activeTab' => 'requested'])
        ->assertSeeText('Menunggu transfer')
        ->assertSeeText('Rp100.000 perlu ditransfer')
        ->assertSeeText('Rp50.000 sudah dikirim ke SSB')
        ->assertSeeText('Rp70.000 dikembalikan ke dompet')
        ->assertSeeText('Rp30.000 dikembalikan ke dompet');

    Livewire::test(SsbWithdrawalSummaryStats::class, ['tableFilters' => ['tenant_id' => ['value' => $other->getKey()]]])
        ->assertSeeText('Rp0 perlu ditransfer')
        ->assertSeeText('Rp0 sudah dikirim ke SSB')
        ->assertSeeText('Rp70.000 dikembalikan ke dompet');
});

it('renders the Platform withdrawal screen with summary cards, tabs and inline filters', function (): void {
    wdPlatformScreenUser();

    $this->get('/platform/ssb-withdrawals')
        ->assertOk()
        ->assertSee('Menunggu transfer')
        ->assertSeeInOrder(['Atur ulang filter', 'Periode diajukan', 'Dibatalkan SSB'])
        ->assertDontSee('Terapkan filter');
});

it('lets Platform pick reconciliation periods with presets and flags an invalid range', function (): void {
    wdPlatformScreenUser();

    $component = Livewire::test(WalletReconciliation::class)
        ->call('applyPreset', 'today')
        ->assertSet('from', now()->toDateString())
        ->assertSet('until', now()->toDateString())
        ->call('applyPreset', 'last_7_days')
        ->assertSet('from', now()->subDays(6)->toDateString())
        ->call('applyPreset', 'last_month')
        ->assertSet('from', now()->subMonthNoOverflow()->startOfMonth()->toDateString())
        ->assertSet('until', now()->subMonthNoOverflow()->endOfMonth()->toDateString())
        ->call('applyPreset', 'all')
        ->assertSet('from', null)
        ->assertSet('until', null)
        ->assertSee('Semua waktu')
        ->call('applyPreset', 'tidak-dikenal')
        ->assertSet('from', null)
        ->set('from', now()->toDateString())
        ->set('until', now()->subDays(3)->toDateString())
        ->assertSee('Tanggal awal lebih besar dari tanggal akhir');

    expect($component->instance()->activePreset())->toBeNull();

    $component->call('applyPreset', 'this_month');

    expect($component->instance()->activePreset())->toBe('this_month');
});

it('shows a clean banner, and a problem banner with only-issues and search filters', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);
    $clean = SsbWallet::factory()->create(['balance_amount' => 0]);
    wdPlatformScreenUser();

    Livewire::test(WalletReconciliation::class)
        ->assertSee('Semua sesuai')
        ->assertSee('SSB diperiksa');

    SsbWallet::query()->where('tenant_id', $this->tenant->id)->update(['balance_amount' => 999_999]);

    Livewire::test(WalletReconciliation::class)
        ->assertSee('temuan perlu ditinjau pada 1 SSB')
        ->assertSee($this->tenant->name)
        ->assertSee($clean->tenant->name)
        ->assertSee('2 dari 2 SSB ditampilkan')
        ->filterTable('only_issues')
        ->assertSee('1 dari 2 SSB ditampilkan')
        ->assertSee('Rp999.999')
        ->assertCountTableRecords(1)
        ->resetTableFilters()
        ->searchTable('tidak-ada-ssb-ini')
        ->assertSee('Tidak ada SSB yang cocok')
        ->searchTable($clean->tenant->name)
        ->assertCountTableRecords(1)
        ->assertSee('1 dari 2 SSB ditampilkan')
        ->assertSee('Total (1 SSB)')
        ->searchTable('')
        ->sortTable('balance', 'desc')
        ->assertSeeInOrder([$this->tenant->name, $clean->tenant->name]);
});

it('links each reconciliation row to the SSB wallet', function (): void {
    wdVerifiedPayment($this->tenant, 500_000);
    $wallet = SsbWallet::query()->where('tenant_id', $this->tenant->id)->firstOrFail();
    wdPlatformScreenUser();

    expect(app(WalletReconciliationService::class)->report()['rows'][0]['wallet_id'])->toBe($wallet->id);

    Livewire::test(WalletReconciliation::class)->assertSee('/platform/ssb-wallets/' . $wallet->id);
});

function wdPaidWithdrawal(Tenant $tenant, User $admin): SsbWithdrawal
{
    wdFundWallet($tenant, 500_000);
    wdPayoutAccount($tenant);
    $withdrawal = app(SsbWithdrawalService::class)->request($admin, 100_000);

    return app(SsbWithdrawalService::class)->markPaid(PlatformUser::factory()->create(), $withdrawal, wdTransferProof());
}

it('records the type and size of the WebP transfer proof it stores, not of the upload', function (): void {
    $paid = wdPaidWithdrawal($this->tenant, wdAdmin($this->tenant));

    expect($paid->transfer_proof_mime_type)->toBe('image/webp')
        ->and($paid->transfer_proof_file_size)->toBe(Storage::disk('s3')->size($paid->transfer_proof_path));
});

it('downloads an older transfer proof as the WebP it is, whatever type was recorded', function (): void {
    $admin = wdAdmin($this->tenant);
    $paid = wdPaidWithdrawal($this->tenant, $admin);
    $paid->forceFill(['transfer_proof_mime_type' => 'image/png', 'transfer_proof_original_name' => 'transfer.png'])->saveQuietly();

    $this->actingAs($admin, 'web')
        ->get(route('app.ssb-withdrawal-proofs.download', ['withdrawal' => $paid]))
        ->assertDownload('transfer.webp')
        ->assertHeader('Content-Type', 'image/webp');
});
