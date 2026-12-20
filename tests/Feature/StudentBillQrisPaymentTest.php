<?php

use App\Actions\Finance\SettleFinancePayment;
use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformQrisUsage;
use App\Exceptions\ApiException;
use App\Filament\App\Resources\FinancePaymentAttempts\Pages\ManageFinancePaymentAttempts;
use App\Filament\App\Resources\SsbWalletEntries\Pages\ListSsbWalletEntries;
use App\Filament\App\Resources\SsbWalletEntries\SsbWalletEntryResource;
use App\Filament\Platform\Resources\PlatformQris\PlatformQrisResource;
use App\Filament\Platform\Resources\SsbWallets\Pages\ListSsbWallets;
use App\Filament\Platform\Resources\SsbWallets\Pages\ViewSsbWallet;
use App\Filament\Platform\Resources\SsbWallets\RelationManagers\EntriesRelationManager;
use App\Filament\Platform\Resources\SsbWallets\Widgets\SsbWalletSummaryStats;
use App\Filament\Platform\Resources\StudentPaymentVerifications\Pages\ListStudentPaymentVerifications;
use App\Filament\Platform\Resources\StudentPaymentVerifications\Widgets\StudentPaymentSummaryStats;
use App\Models\FinanceBill;
use App\Models\FinancePayment;
use App\Models\FinancePaymentAttempt;
use App\Models\Notification;
use App\Models\PaymentFeePolicy;
use App\Models\PaymentMethod;
use App\Models\PlatformQris;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\SsbWallet;
use App\Models\SsbWalletEntry;
use App\Models\SsbWithdrawal;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PaymentFeeCalculator;
use App\Services\PaymentFeePolicyResolver;
use App\Services\PaymentFeePolicyService;
use App\Services\PlatformWorkflowNotificationService;
use App\Services\SsbWalletLedger;
use App\Services\StudentBillPaymentVerifier;
use App\Support\RupiahFormatter;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed();
    Storage::fake('s3');
    $this->tenant = Tenant::query()->where('slug', 'development')->firstOrFail();
});

function qrisAdmin(Tenant $tenant): User
{
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'is_active' => true]);
    $admin->roles()->attach(Role::query()->where('tenant_id', $tenant->id)->where('code', 'admin')->value('id'));

    return $admin;
}

/** @return array{0: User, 1: FinanceBill, 2: string} */
function qrisStudentBill(Tenant $tenant, int $amount = 500_000): array
{
    $student = User::factory()->asStudent()->create(['tenant_id' => $tenant->id]);
    $bill = FinanceBill::factory()->create([
        'tenant_id' => $tenant->id,
        'student_id' => $student->student->id,
        'title' => 'SPP September 2026',
        'amount_due' => $amount,
        'original_amount' => $amount,
        'status' => 'issued',
    ]);

    return [$student, $bill, $student->createToken('qris-test')->plainTextToken];
}

function qrisProofRequest(mixed $test, FinanceBill $bill, string $token, array $overrides = []): TestResponse
{
    app('auth')->forgetGuards();

    return $test->withToken($token)->post('/api/v1/pwa/student/bills/' . $bill->id . '/payment-proofs', [
        'proof_file' => UploadedFile::fake()->image('bukti.png', 300, 300),
        'paid_at' => now()->subMinute()->toDateTimeString(),
        ...$overrides,
    ], ['Accept' => 'application/json']);
}

function qrisPendingAttempt(mixed $test, Tenant $tenant, int $amount = 500_000, array $overrides = []): array
{
    PlatformQris::query()->exists() || PlatformQris::factory()->create();
    [$student, $bill, $token] = qrisStudentBill($tenant, $amount);
    $attemptId = qrisProofRequest($test, $bill, $token, $overrides)->assertCreated()->json('data.id');

    return [$student, $bill, FinancePaymentAttempt::query()->findOrFail($attemptId), $token];
}

function qrisStudentBillPolicy(): PaymentFeePolicy
{
    return PaymentFeePolicy::query()->where('purpose', PaymentFeePurpose::StudentBill->value)->whereNull('tenant_id')->firstOrFail();
}

it('refuses to quote a student QRIS payment until the platform has an active QRIS', function (): void {
    [, $bill, $token] = qrisStudentBill($this->tenant);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-quote')
        ->assertStatus(503)
        ->assertJsonPath('error_code', 'QRIS_NOT_AVAILABLE');
});

it('quotes the exact amount a student must transfer, with the payer bearing the fee by default', function (): void {
    PlatformQris::factory()->create(['name' => 'QRIS Platform']);
    [, $bill, $token] = qrisStudentBill($this->tenant);
    $expected = app(PaymentFeeCalculator::class)->calculateForPolicy(500_000, app(PaymentFeePolicyResolver::class)->resolve(PaymentFeePurpose::StudentBill, (string) $this->tenant->id));

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-quote')
        ->assertOk()
        ->assertJsonPath('data.outstanding_amount', 500_000)
        ->assertJsonPath('data.principal_amount', 500_000)
        ->assertJsonPath('data.payer_fee_amount', $expected->payerFeeAmount)
        ->assertJsonPath('data.total_amount', 500_000 + $expected->payerFeeAmount)
        ->assertJsonPath('data.qris.name', 'QRIS Platform');

    expect($expected->payerFeeAmount)->toBeGreaterThan(0);
});

it('quotes a partial amount and rejects amounts above the outstanding balance', function (): void {
    PlatformQris::factory()->create();
    [, $bill, $token] = qrisStudentBill($this->tenant);

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-quote?amount=200000')
        ->assertOk()
        ->assertJsonPath('data.principal_amount', 200_000);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-quote?amount=500001')
        ->assertStatus(422)
        ->assertJsonPath('error_code', 'AMOUNT_EXCEEDS_OUTSTANDING');
});

it('stores a pending proof with the fee breakdown and leaves the bill untouched until Platform verifies', function (): void {
    [, $bill, $attempt] = qrisPendingAttempt($this, $this->tenant);

    expect($attempt->provider)->toBe('qris_platform')
        ->and($attempt->status)->toBe('pending')
        ->and($attempt->principalAmount())->toBe(500_000)
        ->and($attempt->payer_fee_amount)->toBeGreaterThan(0)
        ->and($attempt->grossAmount())->toBe(500_000 + $attempt->payer_fee_amount)
        ->and($attempt->receiver_net_amount)->toBe(500_000)
        ->and($attempt->payment_fee_policy_id)->toBe(qrisStudentBillPolicy()->getKey())
        ->and($attempt->proof_path)->toStartWith('finance-payment-proofs/' . $this->tenant->id . '/' . $bill->id . '/')
        ->and($attempt->paymentMethod?->code)->toBe('qris');

    Storage::disk('s3')->assertExists($attempt->proof_path);
    expect($bill->refresh()->status)->toBe('issued')
        ->and(FinancePayment::query()->count())->toBe(0)
        ->and(SsbWallet::query()->count())->toBe(0);
});

it('notifies SSB finance reviewers when a proof arrives', function (): void {
    $admin = qrisAdmin($this->tenant);
    qrisPendingAttempt($this, $this->tenant);

    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'finance_payment_attempt_created')->exists())->toBeTrue();
});

it('notifies Platform admins, who verify the proof', function (): void {
    $platformAdmin = PlatformUser::factory()->create();
    qrisPendingAttempt($this, $this->tenant);

    $data = $platformAdmin->notifications()->sole()->data;

    expect($data['title'])->toBe('Bukti tagihan siswa menunggu verifikasi')
        ->and($data['body'])->toContain($this->tenant->name)
        ->and($data['viewData']['category'])->toBe('payment')
        ->and($data['actions'][0]['url'])->toStartWith('/platform/');
});

it('opens the Platform notification on the payments table searched by the invoice, also after the review', function (): void {
    $platformAdmin = PlatformUser::factory()->create();
    [, $bill, $attempt] = qrisPendingAttempt($this, $this->tenant);
    $bill->update(['invoice_number' => 'INV/2026/12/015']);
    [, , $otherAttempt] = qrisPendingAttempt($this, $this->tenant);
    $platformAdmin->notifications()->delete();
    app(PlatformWorkflowNotificationService::class)->studentProofSubmitted((string) $attempt->getKey());

    $notification = $platformAdmin->notifications()->sole();
    $url = $notification->data['actions'][0]['url'];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($notification->data['body'])->toContain('INV/2026/12/015')
        ->and(parse_url($url, PHP_URL_PATH))->toBe('/platform/student-payment-verifications')
        ->and($query)->toBe(['search' => 'INV/2026/12/015']);

    $this->actingAs($platformAdmin, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));
    $this->get(route('platform.notifications.open', ['notification' => $notification->getKey()]))->assertRedirect($url);

    foreach (['pending', 'paid'] as $status) {
        FinancePaymentAttempt::query()->whereKey($attempt->getKey())->update(['status' => $status]);

        Livewire::withQueryParams($query)
            ->test(ListStudentPaymentVerifications::class)
            ->assertCanSeeTableRecords([$attempt])
            ->assertCanNotSeeTableRecords([$otherAttempt]);
    }
});

it('allows only one pending proof per bill', function (): void {
    [, $bill, , $token] = qrisPendingAttempt($this, $this->tenant);

    qrisProofRequest($this, $bill, $token)
        ->assertStatus(409)
        ->assertJsonPath('error_code', 'PAYMENT_ALREADY_SUBMITTED');

    expect(FinancePaymentAttempt::query()->count())->toBe(1);
});

it('validates the proof upload', function (array $overrides, string $field): void {
    PlatformQris::factory()->create();
    [, $bill, $token] = qrisStudentBill($this->tenant);

    qrisProofRequest($this, $bill, $token, $overrides)->assertStatus(422)->assertJsonValidationErrors($field);
    expect(FinancePaymentAttempt::query()->count())->toBe(0);
})->with([
    'missing file' => [['proof_file' => null], 'proof_file'],
    'pdf instead of image' => [['proof_file' => UploadedFile::fake()->create('bukti.pdf', 10, 'application/pdf')], 'proof_file'],
    'paid in the future' => [['paid_at' => '2999-01-01 10:00:00'], 'paid_at'],
    'zero amount' => [['amount' => 0], 'amount'],
]);

it('rejects a proof when the platform has no active QRIS and cleans up nothing', function (): void {
    [, $bill, $token] = qrisStudentBill($this->tenant);

    qrisProofRequest($this, $bill, $token)->assertStatus(503)->assertJsonPath('error_code', 'QRIS_NOT_AVAILABLE');

    expect(Storage::disk('s3')->allFiles())->toBe([]);
});

it('does not accept a proof for another student bill', function (): void {
    PlatformQris::factory()->create();
    [, , $token] = qrisStudentBill($this->tenant);
    [, $otherBill] = qrisStudentBill($this->tenant);

    qrisProofRequest($this, $otherBill, $token)->assertNotFound();
});

it('turns off cash and transfer payment attempts but keeps them behind a switch', function (): void {
    [, $bill, $token] = qrisStudentBill($this->tenant);
    $transferId = (string) PaymentMethod::query()->where('tenant_id', $this->tenant->id)->where('code', 'transfer')->value('id');

    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/payment-methods')
        ->assertOk()
        ->assertJsonMissing(['code' => 'cash'])
        ->assertJsonMissing(['code' => 'transfer'])
        ->assertJsonFragment(['code' => 'qris']);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', ['amount' => 500_000, 'payment_method_id' => $transferId])
        ->assertStatus(410)
        ->assertJsonPath('error_code', 'OFFLINE_PAYMENT_DISABLED');

    config(['finance.offline_payments_enabled' => true]);

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->postJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-attempts', ['amount' => 500_000, 'payment_method_id' => $transferId])
        ->assertCreated();
});

it('approves a proof: pays the bill, posts the fees and credits the SSB wallet with the net amount', function (): void {
    [, $bill, $attempt] = qrisPendingAttempt($this, $this->tenant);
    $platformUser = PlatformUser::factory()->create();
    $admin = qrisAdmin($this->tenant);

    $payment = app(StudentBillPaymentVerifier::class)->approve($attempt, $platformUser);
    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'finance_proof_approved')->exists())->toBeTrue();
    $wallet = SsbWallet::query()->where('tenant_id', $this->tenant->id)->firstOrFail();
    $entry = SsbWalletEntry::query()->firstOrFail();

    expect($bill->refresh()->status)->toBe('paid')
        ->and((int) $payment->amount_paid)->toBe(500_000)
        ->and((int) $payment->fee_amount)->toBe($attempt->mdr_amount + $attempt->platform_fee_amount)
        ->and($attempt->refresh()->status)->toBe('paid')
        ->and($attempt->reviewed_by_platform_user_id)->toBe($platformUser->getKey())
        ->and($wallet->balance_amount)->toBe(500_000)
        ->and($entry->direction)->toBe('credit')
        ->and($entry->amount)->toBe(500_000)
        ->and($entry->balance_after)->toBe(500_000)
        ->and($entry->source_id)->toBe($payment->getKey())
        ->and($entry->meta['gross_amount'])->toBe($attempt->grossAmount());
});

it('credits only what the SSB actually keeps when the fee is split with the student', function (): void {
    app(PaymentFeePolicyService::class)->update(qrisStudentBillPolicy(), [
        'platform_fee_mode' => 'fixed',
        'platform_fee_fixed_amount' => 2_500,
        'payer_share_basis_points' => 6_000,
    ], PlatformUser::factory()->create());
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);

    app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create());
    $attempt->refresh();

    expect($attempt->receiver_net_amount)->toBeLessThan(500_000)
        ->and($attempt->payer_fee_amount)->toBeGreaterThan(0)
        ->and($attempt->grossAmount())->toBe($attempt->mdr_amount + $attempt->platform_fee_amount + $attempt->receiver_net_amount)
        ->and(SsbWallet::query()->firstOrFail()->balance_amount)->toBe($attempt->receiver_net_amount);
});

it('partially pays a bill for a partial proof and accumulates the wallet across payments', function (): void {
    PlatformQris::factory()->create();
    [, $bill, $token] = qrisStudentBill($this->tenant);
    $verifier = app(StudentBillPaymentVerifier::class);
    $platformUser = PlatformUser::factory()->create();

    $first = FinancePaymentAttempt::query()->findOrFail(qrisProofRequest($this, $bill, $token, ['amount' => 200_000])->assertCreated()->json('data.id'));
    $verifier->approve($first, $platformUser);

    expect($bill->refresh()->status)->toBe('partially_paid');

    $second = FinancePaymentAttempt::query()->findOrFail(qrisProofRequest($this, $bill, $token)->assertCreated()->json('data.principal_amount') ? FinancePaymentAttempt::query()->where('status', 'pending')->value('id') : null);
    expect($second->principalAmount())->toBe(300_000);
    $verifier->approve($second, $platformUser);

    expect($bill->refresh()->status)->toBe('paid')
        ->and(SsbWallet::query()->firstOrFail()->balance_amount)->toBe(500_000)
        ->and(SsbWalletEntry::query()->count())->toBe(2)
        ->and(SsbWalletEntry::query()->max('balance_after'))->toBe(500_000);
});

it('does not decide the same proof twice', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $verifier = app(StudentBillPaymentVerifier::class);
    $platformUser = PlatformUser::factory()->create();

    $verifier->approve($attempt, $platformUser);

    expect(fn () => $verifier->approve($attempt->fresh(), $platformUser))->toThrow(ApiException::class, 'sudah diputuskan')
        ->and(fn () => $verifier->reject($attempt->fresh(), $platformUser, 'Terlambat'))->toThrow(ApiException::class, 'sudah diputuskan')
        ->and(SsbWalletEntry::query()->count())->toBe(1)
        ->and(SsbWallet::query()->firstOrFail()->balance_amount)->toBe(500_000);
});

it('rejects a proof with a reason, leaves the bill and wallet alone and lets the student resubmit', function (): void {
    [$student, $bill, $attempt, $token] = qrisPendingAttempt($this, $this->tenant);

    $admin = qrisAdmin($this->tenant);

    app(StudentBillPaymentVerifier::class)->reject($attempt, PlatformUser::factory()->create(), 'Nominal pada bukti tidak sesuai.');

    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'finance_proof_rejected')->exists())->toBeTrue();

    expect($attempt->refresh()->status)->toBe('failed')
        ->and($attempt->rejection_reason)->toBe('Nominal pada bukti tidak sesuai.')
        ->and($bill->refresh()->status)->toBe('issued')
        ->and(SsbWallet::query()->count())->toBe(0)
        ->and(Notification::query()->where('user_id', $student->id)->where('type', 'finance_payment_rejected')->exists())->toBeTrue();

    $this->app['auth']->forgetGuards();
    $this->withToken($token)
        ->getJson('/api/v1/pwa/student/bills/' . $bill->id . '/payment-proofs')
        ->assertOk()
        ->assertJsonPath('data.0.status', 'failed')
        ->assertJsonPath('data.0.rejection_reason', 'Nominal pada bukti tidak sesuai.');

    qrisProofRequest($this, $bill, $token)->assertCreated();
});

it('requires a rejection reason', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);

    expect(fn () => app(StudentBillPaymentVerifier::class)->reject($attempt, PlatformUser::factory()->create(), '   '))
        ->toThrow(ApiException::class, 'Alasan penolakan');
});

it('refuses to approve a proof once the bill can no longer take it', function (): void {
    [, $bill, $attempt] = qrisPendingAttempt($this, $this->tenant);
    $bill->forceFill(['status' => 'cancelled'])->save();

    expect(fn () => app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create()))
        ->toThrow(ApiException::class, 'tidak dapat menerima pembayaran ini');

    expect($attempt->refresh()->status)->toBe('pending')
        ->and(FinancePayment::query()->count())->toBe(0)
        ->and(SsbWalletEntry::query()->count())->toBe(0);
});

it('refuses to approve a proof that now exceeds the outstanding balance', function (): void {
    [, $bill, $attempt] = qrisPendingAttempt($this, $this->tenant);
    $other = FinancePaymentAttempt::factory()->create(['tenant_id' => $this->tenant->id, 'finance_bill_id' => $bill->id, 'status' => 'paid', 'amount' => 100_000]);
    FinancePayment::factory()->create(['tenant_id' => $this->tenant->id, 'finance_bill_id' => $bill->id, 'payment_attempt_id' => $other->id, 'amount_paid' => 100_000]);

    expect(fn () => app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create()))
        ->toThrow(ApiException::class);

    expect($attempt->refresh()->status)->toBe('pending');
});

it('refuses verification by an inactive platform user and of non-platform attempts', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $legacy = FinancePaymentAttempt::factory()->create(['tenant_id' => $this->tenant->id, 'status' => 'pending']);

    expect(fn () => app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create(['is_active' => false])))
        ->toThrow(ApiException::class, 'tidak aktif')
        ->and(fn () => app(StudentBillPaymentVerifier::class)->approve($legacy, PlatformUser::factory()->create()))
        ->toThrow(ApiException::class, 'tidak diverifikasi oleh Platform');
});

it('keeps SSB admins from settling a platform QRIS proof themselves', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);

    expect(fn () => app(SettleFinancePayment::class)(qrisAdmin($this->tenant), (string) $attempt->id))
        ->toThrow(ApiException::class, 'diverifikasi oleh Platform');

    expect($attempt->refresh()->status)->toBe('pending');
});

it('credits a wallet exactly once per payment and keeps ledger entries permanent', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $payment = app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create());

    $again = DB::transaction(fn (): SsbWalletEntry => app(SsbWalletLedger::class)->creditStudentPayment($payment, 500_000, 'Ulang'));
    $entry = SsbWalletEntry::query()->firstOrFail();

    expect($again->getKey())->toBe($entry->getKey())
        ->and(SsbWalletEntry::query()->count())->toBe(1)
        ->and(SsbWallet::query()->firstOrFail()->balance_amount)->toBe(500_000)
        ->and(fn () => $entry->update(['amount' => 1]))->toThrow(ValidationException::class)
        ->and(fn () => $entry->delete())->toThrow(ValidationException::class)
        ->and(fn () => app(SsbWalletLedger::class)->creditStudentPayment($payment, 0, 'x'))->toThrow(LogicException::class);
});

it('keeps one wallet per SSB and separates balances between SSBs', function (): void {
    $otherTenant = Tenant::factory()->create(['status' => 'active']);

    expect(fn () => SsbWallet::factory()->count(2)->create(['tenant_id' => $otherTenant->id]))->toThrow(UniqueConstraintViolationException::class);
    expect(app(SsbWalletLedger::class)->balanceFor((string) $otherTenant->id))->toBe(0);
});

it('serves proofs to the owning SSB admin and Platform only', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $adminUrl = route('app.finance-payment-proofs.download', ['attempt' => $attempt, 'inline' => 1]);
    $platformUrl = route('platform.finance-payment-proofs.download', ['attempt' => $attempt, 'inline' => 1]);
    $otherTenant = Tenant::factory()->create(['status' => 'active']);
    Role::query()->updateOrCreate(['tenant_id' => $otherTenant->id, 'code' => 'admin'], ['name' => 'Administrator', 'is_system' => true]);

    $this->actingAs(qrisAdmin($this->tenant), 'web')->get($adminUrl)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs(qrisAdmin($otherTenant), 'web')->get($adminUrl)->assertForbidden();
    $this->actingAs(User::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]), 'web')->get($adminUrl)->assertForbidden();

    $platformUser = PlatformUser::factory()->create();
    $this->actingAs($platformUser, 'platform')->get($platformUrl)->assertOk();
    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform')->get($platformUrl)->assertForbidden();
});

it('keeps proofs closed to anonymous visitors and to non-QRIS attempts', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $legacy = FinancePaymentAttempt::factory()->create(['tenant_id' => $this->tenant->id]);

    $this->get(route('app.finance-payment-proofs.download', ['attempt' => $attempt]))->assertRedirect();
    $this->get(route('platform.finance-payment-proofs.download', ['attempt' => $attempt]))->assertRedirect();
    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->get(route('platform.finance-payment-proofs.download', ['attempt' => $legacy]))
        ->assertForbidden();
});

it('lets Platform approve and reject from its verification screen', function (): void {
    [, $billA, $approve] = qrisPendingAttempt($this, $this->tenant);
    [, , $reject] = qrisPendingAttempt($this, $this->tenant);
    $platformUser = PlatformUser::factory()->create();
    $this->actingAs($platformUser, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ListStudentPaymentVerifications::class)
        ->assertCanSeeTableRecords([$approve, $reject])
        ->assertActionVisible(TestAction::make('viewProof')->table($approve))
        ->callAction(TestAction::make('approve')->table($approve))
        ->assertNotified('Pembayaran disetujui')
        ->callAction(TestAction::make('reject')->table($reject), ['reason' => 'Bukti buram.'])
        ->assertNotified('Bukti pembayaran ditolak')
        ->assertActionHidden(TestAction::make('approve')->table($approve->refresh()))
        ->assertTableColumnSummarySet('mdr_amount', 'sum', $approve->refresh()->mdr_amount);

    expect($billA->refresh()->status)->toBe('paid')
        ->and($reject->refresh()->status)->toBe('failed')
        ->and(SsbWallet::query()->firstOrFail()->balance_amount)->toBe(500_000);
});

it('shows Platform a readable error instead of a crash when a decision is no longer possible', function (): void {
    [, $bill, $attempt] = qrisPendingAttempt($this, $this->tenant);
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));
    $bill->forceFill(['status' => 'cancelled'])->save();

    Livewire::test(ListStudentPaymentVerifications::class)
        ->callAction(TestAction::make('approve')->table($attempt))
        ->assertNotified('Tidak dapat memproses pembayaran');

    expect($attempt->refresh()->status)->toBe('pending');
});

it('shows only platform QRIS proofs on the Platform verification screen', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $legacy = FinancePaymentAttempt::factory()->create(['tenant_id' => $this->tenant->id, 'status' => 'pending']);
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ListStudentPaymentVerifications::class)
        ->assertCanSeeTableRecords([$attempt])
        ->assertCanNotSeeTableRecords([$legacy]);
});

it('allows several platform QRIS and shows them to Platform only', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    PlatformQris::factory()->create();

    expect(PlatformQrisResource::canCreate())->toBeTrue();
    $this->get('/platform/platform-qris')->assertOk();
});

it('keeps only the newest platform QRIS active', function (): void {
    $first = PlatformQris::factory()->create();
    $second = PlatformQris::factory()->create();

    expect($first->refresh()->is_active)->toBeFalse()
        ->and(PlatformQris::activeFor(PlatformQrisUsage::StudentBill)?->getKey())->toBe($second->getKey());
});

it('lets the SSB see the proof and the fee breakdown but never approve on its own screen', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $this->actingAs(qrisAdmin($this->tenant), 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ManageFinancePaymentAttempts::class)
        ->assertCanSeeTableRecords([$attempt])
        ->assertActionVisible(TestAction::make('viewProof')->table($attempt))
        ->assertTableActionDoesNotExist('approve');
});

it('shows the SSB its wallet balance and mutations, and nobody else', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create());
    $foreign = SsbWalletEntry::factory()->create(['ssb_wallet_id' => SsbWallet::factory()->create()->id]);
    $own = SsbWalletEntry::query()->where('tenant_id', $this->tenant->id)->firstOrFail();
    $this->actingAs(qrisAdmin($this->tenant), 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(ListSsbWalletEntries::class)
        ->assertSee('Rp 500.000')
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);
});

it('hides the SSB wallet from users without finance permission', function (): void {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id, 'is_active' => true]);
    $this->actingAs($user, 'web');
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    expect(SsbWalletEntryResource::canViewAny())->toBeFalse();
});

it('lists every SSB wallet and its ledger for Platform', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create());
    $wallet = SsbWallet::query()->where('tenant_id', $this->tenant->id)->firstOrFail();
    $emptyWallet = SsbWallet::factory()->create();
    $this->actingAs(PlatformUser::factory()->create(), 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ListSsbWallets::class)
        ->assertCanSeeTableRecords([$wallet, $emptyWallet])
        ->assertTableColumnSummarySet('balance_amount', 'sum', 500_000);

    Livewire::test(EntriesRelationManager::class, ['ownerRecord' => $wallet, 'pageClass' => ViewSsbWallet::class])
        ->assertCanSeeTableRecords($wallet->entries);
});

function qrisAttemptForTenantWithoutApi(Tenant $tenant): FinancePaymentAttempt
{
    return FinancePaymentAttempt::factory()->create([
        'tenant_id' => $tenant->id,
        'provider' => FinancePaymentAttempt::PROVIDER_PLATFORM_QRIS,
        'status' => 'pending',
    ]);
}

function platformVerificationScreenUser(): PlatformUser
{
    $user = PlatformUser::factory()->create();
    test()->actingAs($user, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return $user;
}

it('filters verification proofs by status tab without an apply button', function (): void {
    [, , $pending] = qrisPendingAttempt($this, $this->tenant);
    [, , $approved] = qrisPendingAttempt($this, $this->tenant);
    [, , $rejected] = qrisPendingAttempt($this, $this->tenant);
    $reviewer = platformVerificationScreenUser();
    app(StudentBillPaymentVerifier::class)->approve($approved, $reviewer);
    app(StudentBillPaymentVerifier::class)->reject($rejected, $reviewer, 'Buram.');

    $component = Livewire::test(ListStudentPaymentVerifications::class)
        ->assertCanSeeTableRecords([$pending, $approved, $rejected])
        ->set('activeTab', 'pending')
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$approved, $rejected])
        ->set('activeTab', 'approved')
        ->assertCanSeeTableRecords([$approved])
        ->assertCanNotSeeTableRecords([$pending, $rejected])
        ->set('activeTab', 'rejected')
        ->assertCanSeeTableRecords([$rejected])
        ->assertCanNotSeeTableRecords([$pending, $approved]);

    expect($component->instance()->getTable()->hasDeferredFilters())->toBeFalse();
});

it('filters verification proofs by SSB and submission period immediately', function (): void {
    $otherTenant = Tenant::factory()->create();
    [, , $mine] = qrisPendingAttempt($this, $this->tenant);
    $theirs = qrisAttemptForTenantWithoutApi($otherTenant);
    $old = qrisPendingAttempt($this, $this->tenant)[2];
    $old->forceFill(['created_at' => now()->subDays(20)])->save();
    platformVerificationScreenUser();

    Livewire::test(ListStudentPaymentVerifications::class)
        ->filterTable('tenant_id', $otherTenant->getKey())
        ->assertCanSeeTableRecords([$theirs])
        ->assertCanNotSeeTableRecords([$mine, $old])
        ->resetTableFilters()
        ->filterTable('period', 'last_7_days')
        ->assertCanSeeTableRecords([$mine, $theirs])
        ->assertCanNotSeeTableRecords([$old])
        ->resetTableFilters()
        ->filterTable('submitted_range', ['from' => now()->subDays(30)->toDateString(), 'until' => now()->subDays(10)->toDateString()])
        ->assertCanSeeTableRecords([$old])
        ->assertCanNotSeeTableRecords([$mine, $theirs]);
});

it('summarizes verification proofs in cards that follow the table filters', function (): void {
    $otherTenant = Tenant::factory()->create();
    [, , $approved] = qrisPendingAttempt($this, $this->tenant);
    qrisPendingAttempt($this, $this->tenant);
    qrisAttemptForTenantWithoutApi($otherTenant);
    $reviewer = platformVerificationScreenUser();
    app(StudentBillPaymentVerifier::class)->approve($approved, $reviewer);
    $approved->refresh();

    Livewire::test(StudentPaymentSummaryStats::class, ['tableFilters' => null])
        ->assertSeeText('Perlu diverifikasi')
        ->assertSeeText('Disetujui')
        ->assertSeeText('Ditolak')
        ->assertSeeText('Masuk dompet SSB')
        ->assertSeeText(RupiahFormatter::format($approved->netReceivedAmount()))
        ->assertSeeText('Total dibayar siswa ' . RupiahFormatter::format($approved->grossAmount()))
        ->assertSeeInOrder(['MDR QRIS', RupiahFormatter::format($approved->mdr_amount), 'Keuntungan bersih platform', RupiahFormatter::format($approved->platform_fee_amount), 'Dari biaya layanan per transaksi'])
        ->assertDontSeeText('MDR + fee platform');

    $filtered = Livewire::test(StudentPaymentSummaryStats::class, ['tableFilters' => ['tenant_id' => ['value' => $otherTenant->getKey()]]]);
    $filtered->assertDontSeeText('Total dibayar siswa ' . RupiahFormatter::format($approved->grossAmount()))
        ->assertSeeText('Total dibayar siswa ' . RupiahFormatter::format(0));
});

it('renders the verification screen with summary cards, status tabs and inline filters', function (): void {
    qrisPendingAttempt($this, $this->tenant);
    platformVerificationScreenUser();

    $this->get('/platform/student-payment-verifications')
        ->assertOk()
        ->assertSee('Perlu diverifikasi')
        ->assertSee('Masuk dompet SSB')
        ->assertSee('Disetujui')
        ->assertSeeInOrder(['Atur ulang filter', 'Periode diajukan', 'Keuntungan bersih platform'])
        ->assertDontSee('Terapkan filter');
});

it('filters SSB wallets by SSB and balance state immediately', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create());
    $funded = SsbWallet::query()->where('tenant_id', $this->tenant->id)->firstOrFail();
    $empty = SsbWallet::factory()->create(['balance_amount' => 0]);
    platformVerificationScreenUser();

    $component = Livewire::test(ListSsbWallets::class)
        ->filterTable('tenant_id', $empty->tenant_id)
        ->assertCanSeeTableRecords([$empty])
        ->assertCanNotSeeTableRecords([$funded])
        ->resetTableFilters()
        ->filterTable('balance_state', 'funded')
        ->assertCanSeeTableRecords([$funded])
        ->assertCanNotSeeTableRecords([$empty])
        ->filterTable('balance_state', 'empty')
        ->assertCanSeeTableRecords([$empty])
        ->assertCanNotSeeTableRecords([$funded]);

    expect($component->instance()->getTable()->hasDeferredFilters())->toBeFalse();

    $component->callAction(TestAction::make('resetFilters')->schemaComponent('table-filters', schema: 'content'))
        ->assertCanSeeTableRecords([$funded, $empty]);
});

it('summarizes SSB wallets in cards that follow the SSB filter', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    app(StudentBillPaymentVerifier::class)->approve($attempt, PlatformUser::factory()->create());
    $funded = SsbWallet::query()->where('tenant_id', $this->tenant->id)->firstOrFail();
    $other = SsbWallet::factory()->create(['balance_amount' => 0]);
    SsbWithdrawal::factory()->create(['tenant_id' => $this->tenant->id, 'ssb_wallet_id' => $funded->id, 'amount' => 100_000, 'status' => SsbWithdrawal::STATUS_REQUESTED]);
    SsbWithdrawal::factory()->create(['tenant_id' => $this->tenant->id, 'ssb_wallet_id' => $funded->id, 'amount' => 50_000, 'status' => SsbWithdrawal::STATUS_PAID]);
    SsbWithdrawal::factory()->create(['tenant_id' => $other->tenant_id, 'ssb_wallet_id' => $other->id, 'amount' => 70_000, 'status' => SsbWithdrawal::STATUS_REQUESTED]);
    platformVerificationScreenUser();

    Livewire::test(SsbWalletSummaryStats::class, ['tableFilters' => null])
        ->assertSeeText('Total saldo dompet')
        ->assertSeeText(RupiahFormatter::format(500_000))
        ->assertSeeText('2 dompet SSB')
        ->assertDontSeeText('SSB punya saldo')
        ->assertSeeText(RupiahFormatter::format(170_000))
        ->assertSeeText(RupiahFormatter::format(50_000));

    Livewire::test(SsbWalletSummaryStats::class, ['tableFilters' => ['tenant_id' => ['value' => $other->tenant_id]]])
        ->assertSeeText('1 dompet SSB')
        ->assertSeeText(RupiahFormatter::format(70_000))
        ->assertDontSeeText(RupiahFormatter::format(170_000))
        ->assertDontSeeText(RupiahFormatter::format(500_000));
});

it('renders the SSB wallet screen with summary cards and inline filters', function (): void {
    platformVerificationScreenUser();

    $this->get('/platform/ssb-wallets')
        ->assertOk()
        ->assertSeeInOrder(['Atur ulang filter', 'Kondisi saldo', 'Total saldo dompet'])
        ->assertDontSee('SSB punya saldo')
        ->assertDontSee('Terapkan filter');
});

it('stores a transfer time sent with a local offset as the same instant', function (): void {
    PlatformQris::factory()->create();
    [, $bill, $token] = qrisStudentBill($this->tenant);
    $transferredAt = now()->subMinutes(5)->startOfSecond();

    qrisProofRequest($this, $bill, $token, ['paid_at' => $transferredAt->copy()->setTimezone('Asia/Jakarta')->toIso8601String()])
        ->assertCreated()
        ->assertJsonPath('data.paid_at', $transferredAt->copy()->setTimezone('UTC')->toIso8601String());

    expect(FinancePaymentAttempt::query()->firstOrFail()->paid_at->getTimestamp())->toBe($transferredAt->getTimestamp());
});

it('does not quote a bill the student can no longer pay, so no money is sent for a rejected upload', function (): void {
    [, $bill, , $token] = qrisPendingAttempt($this, $this->tenant);
    $url = '/api/v1/pwa/student/bills/' . $bill->id . '/payment-quote';

    app('auth')->forgetGuards();
    $this->withToken($token)->getJson($url)->assertStatus(409)->assertJsonPath('error_code', 'PAYMENT_ALREADY_SUBMITTED');

    FinancePaymentAttempt::query()->where('finance_bill_id', $bill->id)->update(['status' => 'failed']);
    $bill->update(['status' => 'cancelled']);
    $this->getJson($url)->assertStatus(422)->assertJsonPath('error_code', 'BILL_NOT_PAYABLE');

    $bill->update(['status' => 'paid']);
    $this->getJson($url)->assertStatus(409)->assertJsonPath('error_code', 'BILL_ALREADY_PAID');
});

it('records the type and size of the WebP proof it stores, not of the upload', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);

    expect($attempt->proof_mime_type)->toBe('image/webp')
        ->and($attempt->proof_file_size)->toBe(Storage::disk('s3')->size($attempt->proof_path));
});

it('downloads an older proof as the WebP it is, whatever type was recorded', function (): void {
    [, , $attempt] = qrisPendingAttempt($this, $this->tenant);
    $attempt->forceFill(['proof_mime_type' => 'image/png', 'proof_original_name' => 'bukti.png'])->saveQuietly();

    $this->actingAs(qrisAdmin($this->tenant), 'web')
        ->get(route('app.finance-payment-proofs.download', ['attempt' => $attempt]))
        ->assertDownload('bukti.webp')
        ->assertHeader('Content-Type', 'image/webp');
});
