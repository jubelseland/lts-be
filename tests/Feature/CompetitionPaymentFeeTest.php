<?php

use App\Models\Notification;
use App\Enums\CompetitionPaymentMethod;
use App\Enums\CompetitionPaymentStatus;
use App\Enums\CompetitionStatus;
use App\Enums\CompetitionType;
use App\Enums\PaymentFeePurpose;
use App\Enums\PlatformFeeMode;
use App\Filament\App\Resources\CompetitionRegistrations\Pages\ManageCompetitionRegistrations;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use App\Filament\Platform\Resources\CompetitionPayments\CompetitionPaymentResource;
use App\Filament\Platform\Resources\CompetitionPayments\Pages\ListCompetitionPayments;
use App\Filament\Platform\Resources\CompetitionPayments\Widgets\CompetitionPaymentSummaryStats;
use App\Models\Competition;
use App\Models\CompetitionCategory;
use App\Models\CompetitionEntry;
use App\Models\CompetitionInvoice;
use App\Models\CompetitionPayment;
use App\Models\CompetitionQris;
use App\Models\LtsPermission;
use App\Models\LtsRole;
use App\Models\LtsUser;
use App\Models\PaymentFeePolicy;
use App\Models\PlatformUser;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\CompetitionFinanceService;
use App\Services\CompetitionLifecycleService;
use App\Services\CompetitionPaymentFeeQuoter;
use App\Services\CompetitionPaymentProofService;
use App\Services\LtsAuthorizationSynchronizer;
use App\Services\PaymentFeeCalculator;
use App\Services\PaymentFeePolicyService;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function feeTestSsbAdmin(?Tenant $tenant = null): User
{
    $tenant ??= Tenant::factory()->create(['status' => 'active']);
    $role = Role::query()->updateOrCreate(
        ['tenant_id' => $tenant->getKey(), 'code' => 'admin'],
        ['name' => 'Administrator', 'is_system' => true],
    );
    $user = User::factory()->create(['tenant_id' => $tenant->getKey(), 'is_active' => true]);
    $user->roles()->attach($role->getKey());

    return $user;
}

/** @return array{0: User, 1: CompetitionEntry, 2: CompetitionInvoice} */
function feeTestInvoice(int $registrationFee = 1_500_000, ?Competition $competition = null): array
{
    $user = feeTestSsbAdmin();
    $competition ??= Competition::factory()->create(['type' => CompetitionType::League]);
    $category = CompetitionCategory::factory()->for($competition)->create(['registration_fee' => $registrationFee]);

    if ($competition->refresh()->status !== CompetitionStatus::Registration) {
        app(CompetitionLifecycleService::class)->transition($competition, CompetitionStatus::Registration);
    }

    $entry = CompetitionEntry::factory()->for($category, 'category')->create(['tenant_id' => $user->tenant_id]);
    DB::table('competition_entries')->where('id', $entry->getKey())->update(['status' => 'submitted']);
    $invoice = CompetitionInvoice::factory()->create(['competition_entry_id' => $entry->getKey(), 'amount' => $registrationFee]);

    return [$user, $entry->refresh(), $invoice];
}

function feeTestSubmitProof(
    CompetitionInvoice $invoice,
    User $user,
    CompetitionPaymentMethod $method = CompetitionPaymentMethod::Qris,
): CompetitionPayment {
    return app(CompetitionPaymentProofService::class)->submit(
        $invoice,
        $user,
        UploadedFile::fake()->image('bukti.png', 300, 300),
        now()->subMinute()->toDateTimeString(),
        method: $method,
    );
}

function feeTestPolicy(): PaymentFeePolicy
{
    return PaymentFeePolicy::query()->where('purpose', PaymentFeePurpose::Competition->value)->whereNull('tenant_id')->firstOrFail();
}

function feeTestLtsFinanceActor(): LtsUser
{
    $user = LtsUser::factory()->create(['is_active' => true]);
    $role = LtsRole::factory()->create();

    foreach (['competition-finance.manage', 'competition-finance.view'] as $key) {
        $permission = LtsPermission::query()->firstOrCreate(
            ['key' => $key],
            ['label' => $key, 'permission_group' => 'test', 'description' => $key],
        );
        $role->permissions()->attach($permission);
    }

    $user->roles()->attach($role);

    return $user;
}

beforeEach(function (): void {
    Storage::fake('s3');
});

it('quotes a QRIS payment with the default policy so the SSB pays the MDR and LTS nets the full registration fee', function (): void {
    $quote = app(CompetitionPaymentFeeQuoter::class)->quote(1_500_000);

    expect($quote->breakdown->grossAmount)->toBe(1_510_574)
        ->and($quote->breakdown->mdrAmount)->toBe(10_574)
        ->and($quote->breakdown->platformFeeAmount)->toBe(0)
        ->and($quote->breakdown->payerFeeAmount)->toBe(10_574)
        ->and($quote->breakdown->receiverNetAmount)->toBe(1_500_000)
        ->and($quote->policy->purpose)->toBe(PaymentFeePurpose::Competition);
});

it('does not quote an empty amount for display', function (): void {
    expect(app(CompetitionPaymentFeeQuoter::class)->tryQuote(0))->toBeNull()
        ->and(app(CompetitionPaymentFeeQuoter::class)->tryQuote(-5))->toBeNull();
});

it('stores the fee breakdown and policy snapshot on a QRIS proof while the invoice amount stays the principal', function (): void {
    [$user, , $invoice] = feeTestInvoice();

    $payment = feeTestSubmitProof($invoice, $user);

    expect($payment->amount)->toBe(1_500_000)
        ->and($payment->payer_fee_amount)->toBe(10_574)
        ->and($payment->mdr_amount)->toBe(10_574)
        ->and($payment->platform_fee_amount)->toBe(0)
        ->and($payment->receiver_net_amount)->toBe(1_500_000)
        ->and($payment->mdr_basis_points)->toBe(70)
        ->and($payment->payer_share_basis_points)->toBe(10_000)
        ->and($payment->payment_fee_policy_id)->toBe(feeTestPolicy()->getKey())
        ->and($payment->payment_fee_policy_version)->toBe(1)
        ->and($payment->grossAmount())->toBe(1_510_574)
        ->and($payment->status)->toBe(CompetitionPaymentStatus::PendingVerification)
        ->and(app(CompetitionFinanceService::class)->invoiceSummary($invoice->refresh())['outstanding'])->toBe(1_500_000);
});

it('applies a configured split and platform fee, and keeps the snapshot after the policy changes', function (): void {
    $actor = PlatformUser::factory()->create();
    app(PaymentFeePolicyService::class)->update(feeTestPolicy(), [
        'platform_fee_mode' => 'fixed',
        'platform_fee_fixed_amount' => 5_000,
        'estimated_mdr_basis_points' => 70,
        'payer_share_basis_points' => 7_000,
    ], $actor);
    [$user, , $invoice] = feeTestInvoice();

    $payment = feeTestSubmitProof($invoice, $user);
    $expected = app(PaymentFeeCalculator::class)->calculate(1_500_000, PlatformFeeMode::Fixed, 5_000, 70, 7_000);

    expect($payment->payer_fee_amount)->toBe($expected->payerFeeAmount)
        ->and($payment->mdr_amount)->toBe($expected->mdrAmount)
        ->and($payment->platform_fee_amount)->toBe(5_000)
        ->and($payment->receiver_net_amount)->toBe($expected->receiverNetAmount)
        ->and($payment->payer_share_basis_points)->toBe(7_000)
        ->and($payment->payment_fee_policy_version)->toBe(2)
        ->and($payment->grossAmount())->toBe($expected->grossAmount)
        ->and($payment->grossAmount())->toBe($payment->mdr_amount + $payment->platform_fee_amount + $payment->receiver_net_amount);

    app(PaymentFeePolicyService::class)->update(feeTestPolicy(), ['payer_share_basis_points' => 0, 'platform_fee_fixed_amount' => 0], $actor);

    expect($payment->fresh()->payer_fee_amount)->toBe($expected->payerFeeAmount)
        ->and($payment->fresh()->platform_fee_amount)->toBe(5_000);
});

it('does not charge fees on a proof submitted as a bank transfer', function (): void {
    [$user, , $invoice] = feeTestInvoice();

    $payment = feeTestSubmitProof($invoice, $user, CompetitionPaymentMethod::BankTransfer);

    expect($payment->payer_fee_amount)->toBe(0)
        ->and($payment->mdr_amount)->toBe(0)
        ->and($payment->receiver_net_amount)->toBeNull()
        ->and($payment->grossAmount())->toBe(1_500_000)
        ->and($payment->netReceivedAmount())->toBe(1_500_000);
});

it('locks the fee breakdown against edits', function (): void {
    [$user, , $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $user);

    foreach (['payer_fee_amount' => 1, 'mdr_amount' => 1, 'platform_fee_amount' => 1, 'receiver_net_amount' => 1, 'mdr_basis_points' => 1] as $column => $value) {
        expect(fn () => $payment->fresh()->update([$column => $value]))->toThrow(ValidationException::class);
    }
});

it('verifies a QRIS proof against the principal and reports gross, MDR, platform fee and net per competition', function (): void {
    $actor = PlatformUser::factory()->create();
    app(PaymentFeePolicyService::class)->update(feeTestPolicy(), ['platform_fee_fixed_amount' => 2_000], $actor);
    [$user, $entry, $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $user);

    $verified = app(CompetitionFinanceService::class)->verifyPaymentProof($payment, feeTestLtsFinanceActor());
    $competition = $entry->category->competition;
    expect(Notification::query()->where('user_id', $user->id)->where('type', 'competition_payment_verified')->exists())->toBeTrue();
    $summary = app(CompetitionFinanceService::class)->feeSummary($competition);

    expect($verified->status)->toBe(CompetitionPaymentStatus::Verified)
        ->and(app(CompetitionFinanceService::class)->invoiceSummary($invoice->refresh())['outstanding'])->toBe(0)
        ->and($summary['gross_received'])->toBe($verified->grossAmount())
        ->and($summary['mdr_total'])->toBe($verified->mdr_amount)
        ->and($summary['platform_fee_due'])->toBe(2_000)
        ->and($summary['net_received'])->toBe($verified->receiver_net_amount)
        ->and($summary['gross_received'])->toBe($summary['mdr_total'] + $summary['platform_fee_due'] + $summary['net_received'])
        ->and(app(CompetitionFinanceService::class)->summary($competition)['total_received'])->toBe(1_500_000);
});

it('leaves fee totals out for rejected, pending and voided payments', function (): void {
    [$user, $entry, $invoice] = feeTestInvoice();
    $pending = feeTestSubmitProof($invoice, $user);
    $competition = $entry->category->competition;

    expect(app(CompetitionFinanceService::class)->feeSummary($competition))->toBe([
        'gross_received' => 0, 'mdr_total' => 0, 'platform_fee_due' => 0, 'net_received' => 0,
    ]);

    $finance = app(CompetitionFinanceService::class);
    $actor = feeTestLtsFinanceActor();
    $verified = $finance->verifyPaymentProof($pending, $actor);
    $finance->voidPayment($verified, 'Dana tidak masuk mutasi.', $actor);

    expect($finance->feeSummary($competition)['gross_received'])->toBe(0);
});

it('tells the SSB why its competition payment proof was rejected', function (): void {
    [$user, , $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $user);

    app(CompetitionFinanceService::class)->rejectPaymentProof($payment, 'Nominal kurang.', feeTestLtsFinanceActor());

    $notification = Notification::query()->where('user_id', $user->id)->where('type', 'competition_payment_rejected')->sole();

    expect($notification->message_id)->toContain('Nominal kurang.');
});

it('lets the owning SSB admin open its own proof but no other SSB', function (): void {
    [$owner, , $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $owner);
    $otherAdmin = feeTestSsbAdmin();
    $url = route('app.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]);

    $this->actingAs($owner)->get($url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($otherAdmin)->get($url)->assertForbidden();
});

it('requires an SSB admin role or team permission to open a proof', function (): void {
    [$owner, , $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $owner);
    $plainUser = User::factory()->create(['tenant_id' => $owner->tenant_id, 'is_active' => true]);

    $this->actingAs($plainUser)
        ->get(route('app.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]))
        ->assertForbidden();
});

it('lets active platform users open any proof and keeps the SSB route closed to them', function (): void {
    [$owner, , $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $owner);
    $platformUser = PlatformUser::factory()->create();

    $this->actingAs($platformUser, 'platform')
        ->get(route('platform.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]))
        ->assertOk();

    $this->actingAs($platformUser, 'platform')
        ->get(route('app.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]))
        ->assertRedirect();

    $this->actingAs(PlatformUser::factory()->create(['is_active' => false]), 'platform')
        ->get(route('platform.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]))
        ->assertForbidden();
});

it('keeps the proof closed to anonymous visitors on every route', function (): void {
    [$owner, , $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $owner);

    foreach (['app', 'platform', 'lts'] as $prefix) {
        $this->get(route($prefix . '.competition-payment-proofs.download', ['payment' => $payment]))->assertRedirect();
    }
});

it('still lets LTS finance users open the proof', function (): void {
    [$owner, , $invoice] = feeTestInvoice();
    $payment = feeTestSubmitProof($invoice, $owner);

    $this->actingAs(feeTestLtsFinanceActor(), 'lts')
        ->get(route('lts.competition-payment-proofs.download', ['payment' => $payment, 'inline' => 1]))
        ->assertOk();
});

it('shows the SSB the exact total to transfer and lets it reopen the proof it sent', function (): void {
    $qrisPath = ImageStorage::storeWithVisibility(UploadedFile::fake()->image('qris.png', 300, 300), 'competition/qris', 'public');
    CompetitionQris::query()->create(['name' => 'QRIS LTS', 'merchant_name' => 'Liga TopSkor', 'photo_qris' => $qrisPath]);
    [$user, $entry, $invoice] = feeTestInvoice();

    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($user->tenant);

    Livewire::test(ManageCompetitionRegistrations::class)
        ->assertTableActionHidden('viewPaymentProof', $entry)
        ->mountTableAction('submitPaymentProof', $entry)
        ->assertMountedActionModalSee('Total yang harus dibayar')
        ->assertMountedActionModalSee('Rp1.510.574')
        ->assertMountedActionModalSee('Biaya layanan');

    feeTestSubmitProof($invoice, $user);

    Livewire::test(ManageCompetitionRegistrations::class)
        ->assertTableActionVisible('viewPaymentProof', $entry->refresh());
});

it('does not show a fee breakdown to the SSB when the payer share is zero', function (): void {
    $qrisPath = ImageStorage::storeWithVisibility(UploadedFile::fake()->image('qris.png', 300, 300), 'competition/qris', 'public');
    CompetitionQris::query()->create(['name' => 'QRIS LTS', 'merchant_name' => 'Liga TopSkor', 'photo_qris' => $qrisPath]);
    app(PaymentFeePolicyService::class)->update(feeTestPolicy(), ['payer_share_basis_points' => 0], PlatformUser::factory()->create());
    [$user, $entry] = feeTestInvoice();

    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    Filament::setTenant($user->tenant);

    Livewire::test(ManageCompetitionRegistrations::class)
        ->mountTableAction('submitPaymentProof', $entry)
        ->assertMountedActionModalSee('Rp 1.500.000')
        ->assertMountedActionModalDontSee('Total yang harus dibayar');
});

it('shows LTS the total the SSB must have transferred and the net LTS receives', function (): void {
    app(LtsAuthorizationSynchronizer::class)->sync();
    $ltsAdmin = LtsUser::factory()->create(['is_active' => true]);
    $ltsAdmin->roles()->attach(LtsRole::query()->where('key', 'superadmin')->value('id'));
    [$user, $entry, $invoice] = feeTestInvoice();
    feeTestSubmitProof($invoice, $user);

    $this->actingAs($ltsAdmin, 'lts');
    Filament::setCurrentPanel(Filament::getPanel('lts'));

    Livewire::actingAs($ltsAdmin, 'lts')
        ->test(ListCompetitionEntries::class)
        ->mountTableAction('viewPaymentProof', $entry)
        ->assertMountedActionModalSee('Total yang harus ditransfer SSB')
        ->assertMountedActionModalSee('Rp1.510.574')
        ->assertMountedActionModalSee('MDR QRIS (0,7%)')
        ->assertMountedActionModalSee('Diterima bersih LTS');
});

it('lists competition payments for platform users with proofs, fee columns and fee totals', function (): void {
    $actor = PlatformUser::factory()->create();
    app(PaymentFeePolicyService::class)->update(feeTestPolicy(), ['platform_fee_fixed_amount' => 3_000], $actor);
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    [$userA, , $invoiceA] = feeTestInvoice(1_500_000, $competition);
    [$userB, , $invoiceB] = feeTestInvoice(800_000, $competition);
    $verified = app(CompetitionFinanceService::class)->verifyPaymentProof(feeTestSubmitProof($invoiceA, $userA), feeTestLtsFinanceActor());
    $pending = feeTestSubmitProof($invoiceB, $userB);
    $manual = CompetitionPayment::factory()->create(['competition_invoice_id' => feeTestInvoice(100_000)[2]->getKey()]);

    $this->actingAs($actor, 'platform')->get('/platform/competition-payments')->assertOk()->assertSee('Pembayaran Kompetisi');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(ListCompetitionPayments::class)
        ->assertCanSeeTableRecords([$verified, $pending, $manual])
        ->assertTableActionVisible('viewProof', $verified)
        ->assertTableActionHidden('viewProof', $manual)
        ->assertTableColumnSummarySet('platform_fee_amount', 'sum', 3_000)
        ->assertTableColumnSummarySet('mdr_amount', 'sum', $verified->mdr_amount)
        ->set('activeTab', CompetitionPaymentStatus::PendingVerification->value)
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$verified, $manual]);
});

it('makes the platform payments page read-only', function (): void {
    $actor = PlatformUser::factory()->create();
    $this->actingAs($actor, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    $resource = CompetitionPaymentResource::class;

    expect($resource::canCreate())->toBeFalse()
        ->and($resource::canEdit(new CompetitionPayment))->toBeFalse()
        ->and($resource::canDelete(new CompetitionPayment))->toBeFalse();
});

it('filters Platform competition payments by status tab, SSB and period immediately', function (): void {
    $actor = PlatformUser::factory()->create();
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    [$userA, , $invoiceA] = feeTestInvoice(1_500_000, $competition);
    [$userB, , $invoiceB] = feeTestInvoice(800_000, $competition);
    $verified = app(CompetitionFinanceService::class)->verifyPaymentProof(feeTestSubmitProof($invoiceA, $userA), feeTestLtsFinanceActor());
    $pending = feeTestSubmitProof($invoiceB, $userB);
    $old = CompetitionPayment::factory()->create(['competition_invoice_id' => feeTestInvoice(100_000, $competition)[2]->getKey(), 'paid_at' => now()->subDays(20), 'status' => CompetitionPaymentStatus::Rejected->value]);
    $this->actingAs($actor, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    $component = Livewire::test(ListCompetitionPayments::class)
        ->assertCanSeeTableRecords([$verified, $pending, $old])
        ->set('activeTab', CompetitionPaymentStatus::Verified->value)
        ->assertCanSeeTableRecords([$verified])
        ->assertCanNotSeeTableRecords([$pending, $old])
        ->set('activeTab', 'all')
        ->filterTable('tenant', $userB->tenant_id)
        ->assertCanSeeTableRecords([$pending])
        ->assertCanNotSeeTableRecords([$verified])
        ->resetTableFilters()
        ->filterTable('period', 'last_7_days')
        ->assertCanSeeTableRecords([$verified, $pending])
        ->assertCanNotSeeTableRecords([$old]);

    expect($component->instance()->getTable()->hasDeferredFilters())->toBeFalse();
});

it('summarizes Platform competition payments in cards that follow the filters', function (): void {
    $actor = PlatformUser::factory()->create();
    app(PaymentFeePolicyService::class)->update(feeTestPolicy(), ['platform_fee_fixed_amount' => 3_000], $actor);
    $competition = Competition::factory()->create(['type' => CompetitionType::League]);
    [$userA, , $invoiceA] = feeTestInvoice(1_500_000, $competition);
    [$userB, , $invoiceB] = feeTestInvoice(800_000, $competition);
    $verified = app(CompetitionFinanceService::class)->verifyPaymentProof(feeTestSubmitProof($invoiceA, $userA), feeTestLtsFinanceActor());
    $pending = feeTestSubmitProof($invoiceB, $userB);
    $this->actingAs($actor, 'platform');
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    Livewire::test(CompetitionPaymentSummaryStats::class, ['tableFilters' => null, 'activeTab' => CompetitionPaymentStatus::Verified->value])
        ->assertSeeText('Menunggu verifikasi')
        ->assertSeeText(RupiahFormatter::format($pending->grossAmount()) . ' menunggu keputusan LTS')
        ->assertSeeText('Total dibayar SSB ' . RupiahFormatter::format($verified->grossAmount()))
        ->assertSeeText('Rp3.000')
        ->assertSeeText(RupiahFormatter::format($verified->netReceivedAmount()));

    Livewire::test(CompetitionPaymentSummaryStats::class, ['tableFilters' => ['tenant' => ['value' => $userB->tenant_id]]])
        ->assertSeeText(RupiahFormatter::format($pending->grossAmount()) . ' menunggu keputusan LTS')
        ->assertSeeText('Total dibayar SSB ' . RupiahFormatter::format(0))
        ->assertDontSeeText(RupiahFormatter::format($verified->netReceivedAmount()));
});

it('renders the Platform competition payments screen with cards, tabs and inline filters', function (): void {
    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->get('/platform/competition-payments')
        ->assertOk()
        ->assertSee('Fee platform terutang')
        ->assertSeeInOrder(['Atur ulang filter', 'Periode bayar', 'Bukti ditolak petugas LTS'])
        ->assertDontSee('Terapkan filter');
});

test('an uploaded payment proof notifies the LTS finance staff', function (): void {
    Storage::fake('s3');
    $finance = LtsUser::factory()->create(['is_active' => true]);
    $role = LtsRole::factory()->create();
    $role->permissions()->attach(LtsPermission::query()->firstOrCreate(
        ['key' => 'competition-finance.manage'],
        ['label' => 'competition-finance.manage', 'permission_group' => 'test', 'description' => 'test'],
    ));
    $finance->roles()->attach($role);
    [$user, , $invoice] = feeTestInvoice();

    feeTestSubmitProof($invoice, $user, CompetitionPaymentMethod::BankTransfer);

    $data = $finance->notifications()->sole()->data;

    expect($data['title'])->toBe('Bukti pembayaran menunggu verifikasi')
        ->and($data['body'])->toContain($invoice->invoice_number)
        ->and($data['status'])->toBe('warning')
        ->and($data['viewData']['category'])->toBe('payment')
        ->and($data['actions'][0]['url'])->toContain($invoice->getKey());
});
