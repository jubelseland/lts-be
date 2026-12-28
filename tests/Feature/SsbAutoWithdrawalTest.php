<?php

use App\Filament\App\Resources\SsbPayoutAccounts\Pages\ManageSsbPayoutAccounts;
use App\Filament\App\Resources\SsbPayoutAccounts\SsbPayoutAccountResource;
use App\Filament\App\Resources\SsbWalletEntries\Pages\ListSsbWalletEntries;
use App\Filament\Platform\Pages\PaymentFeeConfiguration;
use App\Filament\Platform\Resources\SsbWithdrawals\Pages\ListSsbWithdrawals;
use App\Models\FinanceBill;
use App\Models\Notification;
use App\Models\PlatformDatabaseNotification;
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
use App\Services\SsbAutoWithdrawalService;
use App\Services\SsbWithdrawalService;
use App\Services\StudentBillPaymentVerifier;
use App\Services\StudentBillQrisPaymentService;
use App\Services\WalletReconciliationService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    Storage::fake('s3');
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
    $this->rules = app(SsbWithdrawalService::class);
    awTravel('2026-12-01 09:00:00');
});

/** Moves the clock to a moment given in Western Indonesia Time. */
function awTravel(string $jakartaTime): void
{
    test()->travelTo(Carbon::parse($jakartaTime, 'Asia/Jakarta')->utc());
}

function awAdmin(Tenant $tenant): User
{
    $role = Role::query()->firstOrCreate(['tenant_id' => $tenant->id, 'code' => 'admin'], ['name' => 'Administrator', 'is_system' => true]);
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $admin->roles()->attach($role->id);

    return $admin;
}

/** A wallet that received its money now, with a payout account unless asked otherwise. */
function awFund(Tenant $tenant, int $balance = 500_000, bool $withAccount = true): SsbWallet
{
    $wallet = SsbWallet::factory()->create(['tenant_id' => $tenant->id, 'balance_amount' => $balance]);
    SsbWalletEntry::factory()->create(['ssb_wallet_id' => $wallet->id, 'amount' => $balance, 'balance_after' => $balance]);

    if ($withAccount) {
        SsbPayoutAccount::factory()->create(['tenant_id' => $tenant->id, 'is_default' => true]);
    }

    return $wallet;
}

/** @return array{scanned: int, created: int, errors: int, skipped: array<string, int>} */
function awRun(): array
{
    return app(SsbAutoWithdrawalService::class)->process();
}

function awProof(): UploadedFile
{
    return UploadedFile::fake()->image('transfer.png', 300, 300);
}

function awUsePlatformPanel(): void
{
    test()->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));
}

function awUseSsbPanel(User $user): void
{
    test()->actingAs($user, 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
}

it('is off by default and requests nothing', function (): void {
    awFund($this->tenant);
    awTravel('2027-06-01 03:00:00');

    expect($this->rules->autoWithdrawalEnabled())->toBeFalse()
        ->and($this->rules->autoWithdrawalIntervalDays())->toBe(7)
        ->and(awRun()['skipped']['disabled'])->toBe(1)
        ->and(SsbWithdrawal::query()->count())->toBe(0);
});

it('follows the SSB setting first and the global one otherwise', function (bool $global, ?bool $tenant, int $created): void {
    $this->rules->updateGlobalAutoRules($global, 7);
    $this->rules->updateTenantAutoRules($this->tenant, $tenant, null);
    awFund($this->tenant);
    awTravel('2026-12-08 03:00:00');

    $result = awRun();

    expect($result['created'])->toBe($created)
        ->and($result['skipped']['disabled'])->toBe(1 - $created)
        ->and(SsbWithdrawal::query()->count())->toBe($created);
})->with([
    'global on' => [true, null, 1],
    'global off, SSB on' => [false, true, 1],
    'global on, SSB off' => [true, false, 0],
    'global off' => [false, null, 0],
]);

it('requests everything above the reserve to the default account and debits the wallet once', function (): void {
    $this->rules->updateGlobalAutoRules(true, 7);
    $this->rules->updateTenantRules($this->tenant, null, 120_000);
    $wallet = awFund($this->tenant, 500_000, withAccount: false);
    SsbPayoutAccount::factory()->create(['tenant_id' => $this->tenant->id, 'bank_name' => 'BCA', 'is_default' => false]);
    awTravel('2026-12-01 10:00:00');
    SsbPayoutAccount::factory()->create(['tenant_id' => $this->tenant->id, 'bank_name' => 'Bank Mandiri', 'account_number' => '1234567890', 'is_default' => true]);
    $admin = awAdmin($this->tenant);
    $platformUser = PlatformUser::factory()->create();
    awTravel('2026-12-08 03:00:00');

    $this->artisan('ssb-withdrawals:process-auto')
        ->expectsOutput('scanned: 1')
        ->expectsOutput('created: 1')
        ->expectsOutput('errors: 0')
        ->expectsOutput('skipped not_due: 0')
        ->assertSuccessful();

    $withdrawal = SsbWithdrawal::query()->sole();
    $debit = SsbWalletEntry::query()->where('source_type', SsbWalletEntry::SOURCE_WITHDRAWAL)->sole();
    $notice = Notification::query()->where('user_id', $admin->id)->where('type', 'ssb_withdrawal_requested')->sole();

    expect($withdrawal->amount)->toBe(380_000)
        ->and($withdrawal->status)->toBe('requested')
        ->and($withdrawal->source)->toBe('auto')
        ->and($withdrawal->requested_by_user_id)->toBeNull()
        ->and($withdrawal->bank_name)->toBe('Bank Mandiri')
        ->and($withdrawal->account_number)->toBe('1234567890')
        ->and($debit->amount)->toBe(380_000)
        ->and($debit->description)->toStartWith('Penarikan otomatis ke Bank Mandiri')
        ->and($wallet->refresh()->balance_amount)->toBe(120_000)
        ->and($platformUser->notifications()->sole()->data['title'])->toBe('Penarikan otomatis menunggu transfer')
        ->and($notice->title_id)->toBe('Penarikan otomatis diajukan')
        ->and($notice->title['en'])->toBe('Automatic withdrawal requested');
});

it('does not request twice when the command runs twice', function (): void {
    $this->rules->updateGlobalAutoRules(true, 1);
    awFund($this->tenant);
    awTravel('2026-12-02 03:00:00');

    $this->artisan('ssb-withdrawals:process-auto')->expectsOutput('created: 1')->assertSuccessful();
    $this->artisan('ssb-withdrawals:process-auto')->expectsOutput('created: 0')->assertSuccessful();

    expect(SsbWithdrawal::query()->count())->toBe(1)
        ->and(SsbWalletEntry::query()->where('source_type', SsbWalletEntry::SOURCE_WITHDRAWAL)->count())->toBe(1);
});

it('decides again on the locked wallet, so a request made in between wins', function (): void {
    $this->rules->updateGlobalAutoRules(true, 1);
    $wallet = awFund($this->tenant);
    awTravel('2026-12-02 03:00:00');

    expect(app(SsbAutoWithdrawalService::class)->skipReason($wallet))->toBeNull();

    $this->rules->request(awAdmin($this->tenant), 100_000);
    $result = $this->rules->requestAutomatically(
        (string) $this->tenant->id,
        fn (SsbWallet $locked): bool => app(SsbAutoWithdrawalService::class)->skipReason($locked) === null,
    );

    expect($result)->toBeNull()
        ->and(SsbWithdrawal::query()->sole()->source)->toBe('manual')
        ->and($wallet->refresh()->balance_amount)->toBe(400_000);
});

it('counts why an SSB is skipped', function (string $reason, Closure $arrange): void {
    $this->rules->updateGlobalAutoRules(true, 7);
    $arrange($this->tenant, $this->rules);
    $before = SsbWithdrawal::query()->count();

    $this->artisan('ssb-withdrawals:process-auto')
        ->expectsOutput('scanned: 1')
        ->expectsOutput('created: 0')
        ->expectsOutput('skipped ' . $reason . ': 1')
        ->assertSuccessful();

    expect(SsbWithdrawal::query()->count())->toBe($before);
})->with([
    'inactive tenant' => ['inactive_tenant', function (Tenant $tenant): void {
        awFund($tenant);
        Tenant::query()->whereKey($tenant->id)->update(['status' => 'inactive']);
        awTravel('2026-12-20 03:00:00');
    }],
    'landing-only tenant' => ['inactive_tenant', function (Tenant $tenant): void {
        awFund($tenant);
        Tenant::query()->whereKey($tenant->id)->update(['is_landing_only' => true]);
        awTravel('2026-12-20 03:00:00');
    }],
    'disabled' => ['disabled', function (Tenant $tenant, SsbWithdrawalService $rules): void {
        awFund($tenant);
        $rules->updateTenantAutoRules($tenant, false, null);
        awTravel('2026-12-20 03:00:00');
    }],
    'open request' => ['open_request', function (Tenant $tenant, SsbWithdrawalService $rules): void {
        awFund($tenant);
        $rules->request(awAdmin($tenant), 100_000);
        awTravel('2026-12-20 03:00:00');
    }],
    'no account' => ['no_account', function (Tenant $tenant): void {
        awFund($tenant, withAccount: false);
        awTravel('2026-12-20 03:00:00');
    }],
    'below minimum after the reserve' => ['below_minimum', function (Tenant $tenant, SsbWithdrawalService $rules): void {
        awFund($tenant, 109_999);
        $rules->updateTenantRules($tenant, 10_000, 100_000);
        awTravel('2026-12-20 03:00:00');
    }],
    'reserve above the balance' => ['below_minimum', function (Tenant $tenant, SsbWithdrawalService $rules): void {
        awFund($tenant, 50_000);
        $rules->updateTenantRules($tenant, 1, 100_000);
        awTravel('2026-12-20 03:00:00');
    }],
    'not due' => ['not_due', function (Tenant $tenant): void {
        awFund($tenant);
        awTravel('2026-12-07 23:59:59');
    }],
]);

it('requests exactly at the minimum', function (): void {
    $this->rules->updateGlobalAutoRules(true, 7);
    $this->rules->updateTenantRules($this->tenant, 10_000, 100_000);
    awFund($this->tenant, 110_000);
    awTravel('2026-12-08 03:00:00');

    expect(awRun()['created'])->toBe(1)
        ->and(SsbWithdrawal::query()->sole()->amount)->toBe(10_000);
});

it('leaves SSBs without money alone and creates no wallet for them', function (): void {
    $this->rules->updateGlobalAutoRules(true, 1);
    awFund($this->tenant, 0);
    Tenant::factory()->create(['status' => 'active']);
    awTravel('2026-12-20 03:00:00');

    expect(awRun()['scanned'])->toBe(0)
        ->and(SsbWallet::query()->count())->toBe(1);
});

it('is due again the next day even when that run starts a few seconds earlier', function (): void {
    $this->rules->updateGlobalAutoRules(true, 1);
    $wallet = awFund($this->tenant);
    awTravel('2026-12-02 03:00:07');
    awRun();
    $this->rules->markPaid(PlatformUser::factory()->create(), SsbWithdrawal::query()->sole(), awProof());
    $wallet->refresh()->update(['balance_amount' => 200_000]);

    awTravel('2026-12-02 23:59:59');
    expect(awRun()['skipped']['not_due'])->toBe(1);

    awTravel('2026-12-03 03:00:01');
    expect(awRun()['created'])->toBe(1);
});

it('counts calendar days in Western Indonesia Time, not in UTC', function (string $received, string $run, bool $due): void {
    $this->rules->updateGlobalAutoRules(false, 30);
    $this->rules->updateTenantAutoRules($this->tenant, true, 3);
    awTravel($received);
    awFund($this->tenant);
    awTravel($run);

    expect(awRun()['created'])->toBe($due ? 1 : 0);
})->with([
    'N-1 days' => ['2026-12-10 00:30:00', '2026-12-12 23:59:59', false],
    'N days, early hour' => ['2026-12-10 23:30:00', '2026-12-13 03:00:00', true],
    'N days, first second' => ['2026-12-10 23:59:59', '2026-12-13 00:00:00', true],
    'same UTC date, previous Jakarta date' => ['2026-12-10 06:30:00', '2026-12-13 03:00:00', true],
    'previous UTC date, same Jakarta date' => ['2026-12-10 06:30:00', '2026-12-12 07:30:00', false],
]);

it('counts from the request when the last withdrawal was paid, whether manual or automatic', function (): void {
    $this->rules->updateGlobalAutoRules(true, 7);
    awFund($this->tenant);
    awTravel('2026-12-10 12:00:00');
    $withdrawal = $this->rules->request(awAdmin($this->tenant), 100_000);
    awTravel('2026-12-15 12:00:00');
    $this->rules->markPaid(PlatformUser::factory()->create(), $withdrawal, awProof());

    awTravel('2026-12-16 03:00:00');
    expect(awRun()['skipped']['not_due'])->toBe(1);

    awTravel('2026-12-17 03:00:00');
    expect(awRun()['created'])->toBe(1);
});

it('counts from the moment the money came back when the last withdrawal was refused', function (string $outcome): void {
    $this->rules->updateGlobalAutoRules(true, 7);
    awFund($this->tenant);
    $admin = awAdmin($this->tenant);
    awTravel('2026-12-08 03:00:00');
    awRun();
    $withdrawal = SsbWithdrawal::query()->sole();
    awTravel('2026-12-12 15:00:00');

    $outcome === 'rejected'
        ? $this->rules->reject(PlatformUser::factory()->create(), $withdrawal, 'Rekening salah.')
        : $this->rules->cancel($admin, $withdrawal);

    awTravel('2026-12-18 03:00:00');
    expect(awRun()['skipped']['not_due'])->toBe(1);

    awTravel('2026-12-19 03:00:00');
    expect(awRun()['created'])->toBe(1)
        ->and(SsbWithdrawal::query()->where('status', 'requested')->sole()->amount)->toBe(500_000);
})->with(['rejected', 'cancelled']);

it('falls back to the request date when a refused withdrawal has no reversal entry', function (): void {
    $this->rules->updateGlobalAutoRules(true, 7);
    $wallet = awFund($this->tenant);
    awTravel('2026-12-05 12:00:00');
    SsbWithdrawal::factory()->create(['tenant_id' => $this->tenant->id, 'ssb_wallet_id' => $wallet->id, 'status' => 'cancelled']);

    awTravel('2026-12-11 03:00:00');
    expect(awRun()['skipped']['not_due'])->toBe(1);

    awTravel('2026-12-12 03:00:00');
    expect(awRun()['created'])->toBe(1);
});

it('counts from the first money ever received when the SSB never withdrew', function (): void {
    $this->rules->updateGlobalAutoRules(true, 7);
    $wallet = awFund($this->tenant);
    awTravel('2026-12-07 09:00:00');
    SsbWalletEntry::factory()->create(['ssb_wallet_id' => $wallet->id, 'amount' => 100_000, 'balance_after' => 600_000]);
    $wallet->update(['balance_amount' => 600_000]);
    awTravel('2026-12-08 03:00:00');

    expect(awRun()['created'])->toBe(1);
});

it('keeps processing other SSBs when one fails, and exits with a failure', function (): void {
    Exceptions::fake();
    $this->rules->updateGlobalAutoRules(true, 1);
    $broken = awFund($this->tenant);
    $healthyTenants = Tenant::factory()->count(2)->create(['status' => 'active'])->each(fn (Tenant $tenant) => awFund($tenant));
    SsbWithdrawal::created(function (SsbWithdrawal $withdrawal): void {
        if ($withdrawal->tenant_id === $this->tenant->id) {
            throw new RuntimeException('Basis data bermasalah.');
        }
    });
    awTravel('2026-12-02 03:00:00');

    $this->artisan('ssb-withdrawals:process-auto')
        ->expectsOutput('scanned: 3')
        ->expectsOutput('created: 2')
        ->expectsOutput('errors: 1')
        ->assertFailed();

    Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), (string) $this->tenant->id)
        && $exception->getPrevious()?->getMessage() === 'Basis data bermasalah.');
    expect(SsbWithdrawal::query()->pluck('tenant_id')->sort()->values()->all())->toBe($healthyTenants->pluck('id')->sort()->values()->all())
        ->and($broken->refresh()->balance_amount)->toBe(500_000);
});

it('keeps the withdrawal when a notification fails', function (string $model, string $survivor): void {
    Exceptions::fake();
    $this->rules->updateGlobalAutoRules(true, 1);
    $wallet = awFund($this->tenant);
    awAdmin($this->tenant);
    PlatformUser::factory()->create();
    $model::creating(fn () => throw new RuntimeException('Notifikasi gagal.'));
    awTravel('2026-12-02 03:00:00');

    $this->artisan('ssb-withdrawals:process-auto')
        ->expectsOutput('created: 1')
        ->expectsOutput('errors: 0')
        ->assertSuccessful();

    Exceptions::assertReported(RuntimeException::class);
    expect(SsbWithdrawal::query()->sole()->status)->toBe('requested')
        ->and($wallet->refresh()->balance_amount)->toBe(0)
        ->and($model::query()->count())->toBe(0)
        ->and($survivor::query()->count())->toBeGreaterThan(0);
})->with([
    'to Platform' => [PlatformDatabaseNotification::class, Notification::class],
    'to the SSB' => [Notification::class, PlatformDatabaseNotification::class],
]);

it('goes through the existing transfer, refusal and cancellation flow without reconciliation findings', function (string $outcome): void {
    PlatformQris::factory()->create();
    $student = User::factory()->asStudent()->create(['tenant_id' => $this->tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $this->tenant->id,
        'student_id' => $student->student->id,
        'amount_due' => 500_000,
        'original_amount' => 500_000,
        'status' => 'issued',
    ]);
    $platformUser = PlatformUser::factory()->create();
    $attempt = app(StudentBillQrisPaymentService::class)->submit($student, $bill, awProof(), now()->subMinute()->toDateTimeString());
    app(StudentBillPaymentVerifier::class)->approve($attempt, $platformUser);
    SsbPayoutAccount::factory()->create(['tenant_id' => $this->tenant->id, 'is_default' => true]);
    $this->rules->updateGlobalAutoRules(true, 1);
    $received = SsbWallet::query()->sole()->balance_amount;
    awTravel('2026-12-02 03:00:00');
    awRun();
    $withdrawal = SsbWithdrawal::query()->sole();

    $decided = match ($outcome) {
        'paid' => $this->rules->markPaid($platformUser, $withdrawal, awProof()),
        'rejected' => $this->rules->reject($platformUser, $withdrawal, 'Rekening salah.'),
        'cancelled' => $this->rules->cancel(awAdmin($this->tenant), $withdrawal),
    };
    $report = app(WalletReconciliationService::class)->report();

    expect($decided->status)->toBe($outcome)
        ->and($withdrawal->amount)->toBe($received)
        ->and(SsbWallet::query()->sole()->balance_amount)->toBe($outcome === 'paid' ? 0 : $received)
        ->and($report['issues_count'])->toBe(0)
        ->and($report['rows'][0]['issues'])->toBe([]);
})->with(['paid', 'rejected', 'cancelled']);

it('saves the global automatic withdrawal rules', function (): void {
    awUsePlatformPanel();

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertFormSet(['withdrawal.auto_withdrawal_enabled' => false, 'withdrawal.auto_withdrawal_interval_days' => 7])
        ->assertSee('Jarak penarikan otomatis (hari)')
        ->assertSee('SSB yang penarikan otomatisnya nonaktif tidak bisa mengajukan penarikan.')
        ->fillForm(['withdrawal.auto_withdrawal_enabled' => true, 'withdrawal.auto_withdrawal_interval_days' => 14])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Konfigurasi global disimpan');

    expect(PlatformSetting::query()->findOrFail(1))
        ->auto_withdrawal_enabled->toBeTrue()
        ->auto_withdrawal_interval_days->toBe(14);

    foreach ([0, 366, null] as $invalid) {
        Livewire::test(PaymentFeeConfiguration::class)
            ->fillForm(['withdrawal.auto_withdrawal_interval_days' => $invalid])
            ->call('save')
            ->assertHasFormErrors(['withdrawal.auto_withdrawal_interval_days']);
    }

    expect($this->rules->autoWithdrawalIntervalDays())->toBe(14);
});

it('saves, filters and resets the automatic withdrawal rules of one SSB', function (): void {
    awUsePlatformPanel();
    $other = Tenant::factory()->create(['status' => 'active']);
    $customize = TestAction::make('customize')->table($this->tenant);

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertTableColumnStateSet('auto_withdrawal', 'Nonaktif', $this->tenant)
        ->mountAction($customize)
        ->assertSchemaStateSet(['auto_withdrawal_mode' => 'inherit'])
        ->assertFormFieldHidden('auto_withdrawal_interval_days')
        ->fillForm(['auto_withdrawal_mode' => 'on'])
        ->assertFormFieldVisible('auto_withdrawal_interval_days')
        ->fillForm(['auto_withdrawal_interval_days' => 3])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertTableColumnStateSet('auto_withdrawal', 'Aktif, tiap 3 hari', $this->tenant->refresh())
        ->assertTableColumnStateSet('auto_withdrawal', 'Nonaktif', $other)
        ->assertTableActionVisible('resetToGlobal', $this->tenant)
        ->filterTable('source', 'custom')
        ->assertCanSeeTableRecords([$this->tenant])
        ->assertCanNotSeeTableRecords([$other])
        ->filterTable('source', 'global')
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$this->tenant]);

    expect($this->tenant->auto_withdrawal_enabled)->toBeTrue()
        ->and($this->tenant->auto_withdrawal_interval_days)->toBe(3);

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction($customize, ['auto_withdrawal_mode' => 'off'])
        ->assertHasNoFormErrors();

    expect($this->tenant->refresh()->auto_withdrawal_enabled)->toBeFalse()
        ->and($this->tenant->auto_withdrawal_interval_days)->toBeNull();

    Livewire::test(PaymentFeeConfiguration::class)
        ->callAction(TestAction::make('resetToGlobal')->table($this->tenant))
        ->assertNotified()
        ->assertTableActionHidden('resetToGlobal', $this->tenant->refresh());

    expect($this->tenant->auto_withdrawal_enabled)->toBeNull()
        ->and($this->rules->hasTenantRules($this->tenant))->toBeFalse();
});

it('marks and filters automatic withdrawals on the Platform screen', function (): void {
    $wallet = SsbWallet::factory()->create(['tenant_id' => $this->tenant->id]);
    $manual = SsbWithdrawal::factory()->create(['tenant_id' => $this->tenant->id, 'ssb_wallet_id' => $wallet->id, 'status' => 'paid']);
    $automatic = SsbWithdrawal::factory()->automatic()->create(['tenant_id' => $this->tenant->id, 'ssb_wallet_id' => $wallet->id, 'status' => 'paid']);
    awUsePlatformPanel();

    Livewire::test(ListSsbWithdrawals::class)
        ->set('activeTab', 'all')
        ->assertTableColumnFormattedStateSet('source', 'Manual', $manual)
        ->assertTableColumnFormattedStateSet('source', 'Otomatis', $automatic)
        ->filterTable('source', 'auto')
        ->assertCanSeeTableRecords([$automatic])
        ->assertCanNotSeeTableRecords([$manual])
        ->filterTable('source', 'manual')
        ->assertCanSeeTableRecords([$manual])
        ->assertCanNotSeeTableRecords([$automatic]);
});

it('hides the withdrawal button on Dompet Digital but keeps accounts and cancellation', function (): void {
    $this->rules->updateGlobalAutoRules(true, 1);
    $wallet = awFund($this->tenant);
    awTravel('2026-12-02 03:00:00');
    awRun();
    $entry = SsbWalletEntry::query()->where('source_type', SsbWalletEntry::SOURCE_WITHDRAWAL)->sole();
    awUseSsbPanel(awAdmin($this->tenant));

    Livewire::test(ListSsbWalletEntries::class)
        ->assertActionHidden('requestWithdrawal')
        ->assertDontSee('Tarik Saldo')
        ->assertDontSeeHtml('ssb-wallet__pocket-action--topup')
        ->assertSeeHtml('is-account-only')
        ->assertActionVisible('managePayoutAccounts')
        ->assertSee('Rekening Pencairan')
        ->assertSee('Penarikan saldo dilakukan setiap hari.')
        ->assertDontSee('Ketentuan penarikan')
        ->assertDontSee('Rekening pencairan wajib diisi')
        ->assertDontSee('Saldo tersedia untuk diajukan sebagai penarikan.')
        ->callAction(TestAction::make('cancel')->table($entry))
        ->assertNotified('Penarikan dibatalkan');

    expect($wallet->refresh()->balance_amount)->toBe(500_000);
});

it('tells the SSB how often its money is withdrawn', function (bool $enabled, int $days, string $note): void {
    $this->rules->updateGlobalAutoRules(false, 30);
    $this->rules->updateTenantAutoRules($this->tenant, $enabled, $days);
    awFund($this->tenant);
    awUseSsbPanel(awAdmin($this->tenant));

    Livewire::test(ListSsbWalletEntries::class)->assertSee($note);
})->with([
    'daily' => [true, 1, 'Penarikan saldo dilakukan setiap hari.'],
    'weekly' => [true, 7, 'Penarikan saldo dilakukan setiap 7 hari.'],
    'off' => [false, 1, 'Penarikan saldo sedang tidak aktif.'],
]);

it('warns on the wallet card until a payout account is filled in, and leads to its form', function (): void {
    $this->rules->updateGlobalAutoRules(true, 1);
    awFund($this->tenant, withAccount: false);
    awUseSsbPanel(awAdmin($this->tenant));
    $formUrl = SsbPayoutAccountResource::getUrl('index', ['action' => 'createAccount']);

    Livewire::test(ListSsbWalletEntries::class)
        ->assertSee('Rekening pencairan wajib diisi')
        ->assertSee('Isi Rekening Pencairan')
        ->assertSeeHtml($formUrl)
        ->assertDontSee('Penarikan saldo dilakukan setiap hari.');

    $this->get($formUrl)->assertOk()->assertSee('Saldo dompet tidak bisa ditarik sebelum rekening bank SSB ditambahkan.');

    Livewire::withQueryParams(['action' => 'createAccount'])
        ->test(ManageSsbPayoutAccounts::class)
        ->assertActionVisible('createAccount')
        ->assertSet('defaultAction', 'createAccount')
        ->callAction('createAccount', ['bank_name' => 'Bank Mandiri', 'account_number' => '99887766', 'account_holder_name' => 'SSB Satu', 'is_default' => false])
        ->assertNotified('Rekening pencairan ditambahkan');

    Livewire::test(ListSsbWalletEntries::class)
        ->assertDontSee('Rekening pencairan wajib diisi')
        ->assertDontSee('Isi Rekening Pencairan')
        ->assertSee('Penarikan saldo dilakukan setiap hari.');
});

it('offers the primary account choice only once there is an account to replace', function (): void {
    SsbPayoutAccount::factory()->create(['is_default' => true]);
    awUseSsbPanel(awAdmin($this->tenant));

    Livewire::test(ManageSsbPayoutAccounts::class)
        ->mountAction('createAccount')
        ->assertFormFieldHidden('is_default')
        ->fillForm(['bank_name' => 'Bank Mandiri', 'account_number' => '99887766', 'account_holder_name' => 'SSB Satu'])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->mountAction('createAccount')
        ->assertFormFieldVisible('is_default')
        ->assertMountedActionModalSee('Jika diaktifkan, rekening ini menggantikan rekening utama yang sekarang.')
        ->fillForm(['bank_name' => 'Bank Negara Indonesia (BNI)', 'account_number' => '11223344', 'account_holder_name' => 'SSB Dua', 'is_default' => true])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(SsbPayoutAccount::query()->where('tenant_id', $this->tenant->id)->orderBy('account_number')->pluck('is_default', 'account_number')->all())
        ->toBe(['11223344' => true, '99887766' => false]);
});

it('refuses a forged call to the hidden withdrawal action', function (): void {
    awFund($this->tenant);
    awUseSsbPanel(awAdmin($this->tenant));

    $component = Livewire::test(ListSsbWalletEntries::class)
        ->call('mountAction', 'requestWithdrawal')
        ->call('callMountedAction');

    expect($component->instance()->getMountedAction())->toBeNull()
        ->and(SsbWithdrawal::query()->count())->toBe(0);
});

/** The scheduled run as Laravel decides it: the cron expression and the configured time must both agree. */
function awScheduleRuns(string $jakartaTime): bool
{
    awTravel($jakartaTime);
    $event = collect(Schedule::events())->sole(fn (object $event): bool => str_contains((string) $event->command, 'ssb-withdrawals:process-auto'));

    return $event->isDue(app()) && $event->filtersPass(app());
}

it('is scheduled in Western Indonesia Time without overlapping', function (): void {
    $event = collect(Schedule::events())->sole(fn (object $event): bool => str_contains((string) $event->command, 'ssb-withdrawals:process-auto'));

    expect($event->timezone)->toBe('Asia/Jakarta')
        ->and($event->withoutOverlapping)->toBeTrue();
});

it('runs once a day at 03:00 Western Indonesia Time unless configured otherwise', function (?string $time, string $expected): void {
    if ($time !== null) {
        $this->rules->updateGlobalAutoRules(true, 7, $time);
    }

    $runs = collect(range(0, 24 * 60 - 1))
        ->map(fn (int $minute): string => sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60))
        ->filter(fn (string $minute): bool => awScheduleRuns('2026-12-10 ' . $minute . ':20'))
        ->values();

    expect($runs->all())->toBe([$expected]);
})->with([
    'default' => [null, '03:00'],
    'morning' => ['08:00', '08:00'],
    'quarter past midnight, still the previous day in UTC' => ['00:15', '00:15'],
    'last quarter of the day' => ['23:45', '23:45'],
]);

it('still runs when the scheduler reaches it a few minutes late', function (): void {
    $this->rules->updateGlobalAutoRules(true, 7, '08:00');
    $service = app(SsbAutoWithdrawalService::class);

    awTravel('2026-12-10 08:14:59');
    expect($service->isRunTime())->toBeTrue();

    awTravel('2026-12-10 08:15:00');
    expect($service->isRunTime())->toBeFalse();

    awTravel('2026-12-10 07:59:59');
    expect($service->isRunTime())->toBeFalse();
});

it('does not request twice when the time is moved later on the same day', function (): void {
    $this->rules->updateGlobalAutoRules(true, 1, '03:00');
    $wallet = awFund($this->tenant);
    awTravel('2026-12-02 03:00:00');
    awRun();
    $this->rules->markPaid(PlatformUser::factory()->create(), SsbWithdrawal::query()->sole(), awProof());
    $wallet->refresh()->update(['balance_amount' => 200_000]);
    $this->rules->updateGlobalAutoRules(true, 1, '20:00');
    awTravel('2026-12-02 20:00:00');

    expect(awRun()['skipped']['not_due'])->toBe(1);

    awTravel('2026-12-03 20:00:00');
    expect(awRun()['created'])->toBe(1);
});

it('lets Platform choose the time and refuses one the scheduler cannot hit', function (): void {
    awUsePlatformPanel();

    Livewire::test(PaymentFeeConfiguration::class)
        ->assertFormSet(['withdrawal.auto_withdrawal_time' => '03:00'])
        ->assertSee('Jam penarikan otomatis (WIB)')
        ->fillForm(['withdrawal.auto_withdrawal_time' => '08:30'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->rules->autoWithdrawalTime())->toBe('08:30');

    foreach (['08:07', '24:00', null] as $invalid) {
        Livewire::test(PaymentFeeConfiguration::class)
            ->assertFormSet(['withdrawal.auto_withdrawal_time' => '08:30'])
            ->fillForm(['withdrawal.auto_withdrawal_time' => $invalid])
            ->call('save')
            ->assertHasFormErrors(['withdrawal.auto_withdrawal_time']);
    }

    expect($this->rules->autoWithdrawalTime())->toBe('08:30');
});
