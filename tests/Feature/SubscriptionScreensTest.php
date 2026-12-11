<?php

use App\Enums\BillingCycle;
use App\Enums\DeploymentMode;
use App\Enums\SubscriptionInvoiceStatus;
use App\Filament\App\Pages\Subscription;
use App\Filament\Platform\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Platform\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Models\User;
use App\Services\SubscriptionInvoiceService;
use App\Services\SubscriptionPaymentService;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function billedSubscription(): SubscriptionInvoice
{
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi', 'monthly_price' => 275_000]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create(['active_until' => '2026-12-20']);

    return app(SubscriptionInvoiceService::class)->issueRenewal($subscription);
}

function subscriptionPage(User $user): mixed
{
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    return Livewire::actingAs($user)->test(Subscription::class);
}

function platformInvoices(): mixed
{
    Filament::setCurrentPanel(Filament::getPanel('platform'));

    return Livewire::actingAs(PlatformUser::factory()->create(), 'platform')->test(ListSubscriptionInvoices::class);
}

function submittedProof(): SubscriptionPaymentProof
{
    subscriptionQris();
    $invoice = billedSubscription();

    return app(SubscriptionPaymentService::class)->submit(subscriptionAdmin($invoice->tenant_id), $invoice, UploadedFile::fake()->image('bukti.png'));
}

beforeEach(function (): void {
    Storage::fake('s3');
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');
    enableSubscriptionBilling();
});

it('shows the SSB admin the plan, the bill and the QRIS, and takes a proof', function (): void {
    // Livewire drops temporary uploads that look a day old, so this one runs on the real clock.
    CarbonImmutable::setTestNow();
    subscriptionQris();
    $invoice = billedSubscription();

    subscriptionPage(subscriptionAdmin($invoice->tenant_id))
        ->assertSee('Paket Prestasi')
        ->assertSee('20 Desember 2026')
        ->assertSee($invoice->number)
        ->assertSee('Rp275.000')
        ->assertSee('QRIS Langganan')
        ->assertActionVisible('uploadProof')
        ->mountAction('uploadProof')
        ->set('mountedActions.0.data.proof_file', [UploadedFile::fake()->image('bukti.png', 300, 300)])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Bukti pembayaran terkirim')
        ->assertSee('Menunggu verifikasi')
        ->assertActionHidden('uploadProof');

    expect($invoice->refresh()->status)->toBe(SubscriptionInvoiceStatus::PendingVerification);
});

it('tells the SSB why its last proof was rejected', function (): void {
    $proof = submittedProof();
    app(SubscriptionPaymentService::class)->reject($proof, PlatformUser::factory()->create(), 'Nominal transfer kurang.');

    subscriptionPage(subscriptionAdmin($proof->tenant_id))
        ->assertSee('Nominal transfer kurang.')
        ->assertActionVisible('uploadProof');
});

it('hides amounts and payment from staff who are not admins', function (): void {
    subscriptionQris();
    $invoice = billedSubscription();

    subscriptionPage(subscriptionAdmin($invoice->tenant_id, 'pelatih'))
        ->assertSee('Paket Prestasi')
        ->assertSee('Hubungi admin SSB')
        ->assertDontSee('Rp275.000')
        ->assertDontSee($invoice->number)
        ->assertActionHidden('uploadProof');
});

it('says when the SSB has no plan yet', function (): void {
    subscriptionPage(subscriptionAdmin(Tenant::factory()->create()->id))
        ->assertSee('belum diberi paket')
        ->assertActionHidden('uploadProof');
});

it('does not offer the page in dedicated mode', function (): void {
    $user = subscriptionAdmin(Tenant::factory()->create()->id);
    $this->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    expect(Subscription::canAccess())->toBeTrue()
        ->and(Subscription::shouldRegisterNavigation())->toBeTrue();

    PlatformSetting::query()->whereKey(1)->update(['deployment_mode' => DeploymentMode::DedicatedTenant->value]);

    expect(Subscription::canAccess())->toBeFalse();
});

it('lets Platform approve a proof from the invoice list', function (): void {
    $proof = submittedProof();
    $invoice = $proof->invoice;

    expect(SubscriptionInvoiceResource::getNavigationBadge())->toBe('1');

    platformInvoices()
        ->assertCanSeeTableRecords([$invoice])
        ->assertSee($invoice->tenant->name)
        ->assertActionVisible(TestAction::make('viewProof')->table($invoice))
        ->callAction(TestAction::make('approve')->table($invoice))
        ->assertNotified('Pembayaran disetujui')
        ->assertActionHidden(TestAction::make('approve')->table($invoice));

    expect($invoice->refresh()->status)->toBe(SubscriptionInvoiceStatus::Paid)
        ->and(SubscriptionInvoiceResource::getNavigationBadge())->toBeNull();
});

it('lets Platform reject a proof only with a reason', function (): void {
    $proof = submittedProof();

    platformInvoices()
        ->callAction(TestAction::make('reject')->table($proof->invoice), ['reason' => ''])
        ->assertHasActionErrors(['reason' => 'required'])
        ->setActionData(['reason' => 'Bukti buram.'])
        ->callMountedAction()
        ->assertNotified('Bukti pembayaran ditolak');

    expect($proof->refresh()->rejection_reason)->toBe('Bukti buram.')
        ->and($proof->invoice->status)->toBe(SubscriptionInvoiceStatus::Open);
});

it('serves a proof to its SSB admin and Platform only', function (): void {
    $proof = submittedProof();
    $other = subscriptionAdmin(Tenant::factory()->create()->id);
    $staff = subscriptionAdmin($proof->tenant_id, 'pelatih');
    $owner = subscriptionAdmin($proof->tenant_id);

    $this->actingAs($other)->get(route('app.subscription-proofs.download', $proof))->assertForbidden();
    $this->actingAs($staff)->get(route('app.subscription-proofs.download', $proof))->assertForbidden();
    $this->actingAs($owner)->get(route('app.subscription-proofs.download', $proof))->assertOk();
    $this->actingAs(PlatformUser::factory()->create(), 'platform')
        ->get(route('platform.subscription-proofs.download', ['proof' => $proof, 'inline' => 1]))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('gives the invoice PDF to its SSB admin only', function (): void {
    $invoice = billedSubscription();
    $other = subscriptionAdmin(Tenant::factory()->create()->id);

    $this->actingAs($other)->get(route('app.subscription-invoices.pdf', $invoice))->assertForbidden();
    $this->actingAs(subscriptionAdmin($invoice->tenant_id))
        ->get(route('app.subscription-invoices.pdf', $invoice))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('refuses a proof when the bill changed after the page was opened', function (): void {
    // Livewire drops temporary uploads that look a day old, so this one runs on the real clock.
    CarbonImmutable::setTestNow();
    subscriptionQris();
    $renewal = billedSubscription();
    $page = subscriptionPage(subscriptionAdmin($renewal->tenant_id));
    $bigger = SubscriptionPlan::factory()->create(['monthly_price' => 900_000]);
    app(SubscriptionService::class)->changePlan($renewal->subscription, $bigger, BillingCycle::Monthly, 1, PlatformUser::factory()->create());

    $page->mountAction('uploadProof')
        ->set('mountedActions.0.data.proof_file', [UploadedFile::fake()->image('bukti.png', 300, 300)])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified(Notification::make()->danger()->title('Bukti tidak dapat dikirim')->body('Tagihan ini sudah diganti. Periksa nominal tagihan terbaru, lalu unggah lagi.'));

    expect(SubscriptionPaymentProof::query()->count())->toBe(0)
        ->and(SubscriptionInvoice::query()->unsettled()->sole()->status)->toBe(SubscriptionInvoiceStatus::Open);
});
