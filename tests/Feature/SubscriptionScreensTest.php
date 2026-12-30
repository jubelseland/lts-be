<?php

use App\Enums\DeploymentMode;
use App\Enums\SubscriptionFeature;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Filament\App\Pages\Subscription;
use App\Filament\Platform\Resources\SubscriptionInvoices\Pages\ListSubscriptionInvoices;
use App\Filament\Platform\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use App\Models\PaymentFeePolicy;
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
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi', 'cycles' => cycles([1 => 275_000])]);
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
        ->assertSee('Paket Anda')
        ->assertDontSee('QRIS Langganan')
        ->assertActionVisible('payInvoice')
        ->mountAction('payInvoice', ['invoice' => $invoice->id])
        ->assertMountedActionModalSee(['QRIS Langganan', $invoice->number])
        ->set('mountedActions.0.data.proof_file', [UploadedFile::fake()->image('bukti.png', 300, 300)])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Bukti pembayaran terkirim')
        ->assertSee('Menunggu verifikasi')
        ->assertActionHidden('payInvoice');

    expect($invoice->refresh()->status)->toBe(SubscriptionInvoiceStatus::PendingVerification);
});

it('tells the SSB why its last proof was rejected', function (): void {
    $proof = submittedProof();
    app(SubscriptionPaymentService::class)->reject($proof, PlatformUser::factory()->create(), 'Nominal transfer kurang.');

    subscriptionPage(subscriptionAdmin($proof->tenant_id))
        ->assertSee('Nominal transfer kurang.')
        ->assertActionVisible('payInvoice');
});

it('opens the Platform notification on the invoices table searched by the number, also after the review', function (): void {
    $platformAdmin = PlatformUser::factory()->create();
    $invoice = submittedProof()->invoice;
    $other = SubscriptionInvoice::factory()->create(['status' => SubscriptionInvoiceStatus::PendingVerification]);

    $notification = $platformAdmin->notifications()->sole();
    $url = $notification->data['actions'][0]['url'];
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($notification->data['body'])->toBe($invoice->tenant->name . ' · ' . $invoice->number . ' · Rp275.000')
        ->and(parse_url($url, PHP_URL_PATH))->toBe('/platform/subscription-invoices')
        ->and($query)->toBe(['search' => $invoice->number]);

    Filament::setCurrentPanel(Filament::getPanel('platform'));
    $this->actingAs($platformAdmin, 'platform')
        ->get(route('platform.notifications.open', ['notification' => $notification->getKey()]))
        ->assertRedirect($url);

    foreach ([SubscriptionInvoiceStatus::PendingVerification, SubscriptionInvoiceStatus::Paid] as $status) {
        SubscriptionInvoice::query()->whereKey($invoice->getKey())->update(['status' => $status]);

        Livewire::withQueryParams($query)
            ->test(ListSubscriptionInvoices::class)
            ->assertCanSeeTableRecords([$invoice])
            ->assertCanNotSeeTableRecords([$other]);
    }
});

it('hides amounts and payment from staff who are not admins', function (): void {
    subscriptionQris();
    $invoice = billedSubscription();

    subscriptionPage(subscriptionAdmin($invoice->tenant_id, 'pelatih'))
        ->assertSee('Paket Prestasi')
        ->assertSee('Hubungi admin SSB')
        ->assertDontSee('Rp275.000')
        ->assertDontSee($invoice->number)
        ->assertActionHidden('payInvoice');
});

it('says when the SSB has no plan yet', function (): void {
    subscriptionPage(subscriptionAdmin(Tenant::factory()->create()->id))
        ->assertSee('belum diberi paket')
        ->assertActionHidden('payInvoice');
});

it('lays out every plan on offer with the running one marked', function (): void {
    subscriptionQris();
    $current = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi', 'cycles' => cycles([1 => 275_000]), 'sort_order' => 1]);
    $other = SubscriptionPlan::factory()->create(['name' => 'Paket Juara', 'cycles' => cycles([1 => 400_000, 12 => 4_000_000]), 'sort_order' => 2]);
    $subscription = TenantSubscription::factory()->for($current, 'plan')->create(['active_until' => '2026-12-25']);

    subscriptionPage(subscriptionAdmin($subscription->tenant_id))
        ->assertSee('Paket Anda sekarang')
        ->assertSee('Absensi siswa dengan scan QR')
        ->assertSee('Paket aktif')
        ->assertSee('9 hari lagi')
        ->assertSee('Paket Juara')
        ->assertSee('Rp400.000')
        ->set('shownMonths', 12)
        ->assertSee('Tidak ada siklus 12 bulan')
        ->assertSee('Rp4.000.000')
        ->assertDontSee('Rp400.000')
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $other->id, 'month_count' => 12, 'total' => 4_000_000]))
        ->assertMountedActionModalSee(['Paket Juara, 12 bulan', 'Rp4.000.000']);
});

it('shows the plans to an SSB that has none yet, without a button to take one', function (): void {
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi']);

    subscriptionPage(subscriptionAdmin(Tenant::factory()->create()->id))
        ->assertSee('Paket Prestasi')
        ->assertActionHidden(TestAction::make('changePlan')->arguments(['plan' => $plan->id]));
});

it('lets the SSB admin move to another cycle of its own plan', function (): void {
    $plan = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 100_000, 3 => 270_000])]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create(['active_until' => '2026-12-25']);

    subscriptionPage(subscriptionAdmin($subscription->tenant_id))
        ->assertDontSee('Ganti siklus')
        ->set('shownMonths', 3)
        ->assertSee('Ganti siklus')
        ->callAction(TestAction::make('changePlan')->arguments(['plan' => $plan->id, 'month_count' => 3]))
        ->assertNotified('Perubahan paket dijadwalkan');

    expect($subscription->refresh()->next_month_count)->toBe(3);
});

it('tells what is scheduled and from when before cancelling the change', function (): void {
    CarbonImmutable::setTestNow('2026-12-11 10:00:00');
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi', 'cycles' => cycles([1 => 100_000, 4 => 360_000])]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create([
        'active_until' => '2027-01-10',
        'next_plan_id' => $plan->id,
        'next_month_count' => 4,
    ]);

    subscriptionPage(subscriptionAdmin($subscription->tenant_id))
        ->mountAction('cancelScheduledChange')
        ->assertMountedActionModalSee('Dijadwalkan: paket Paket Prestasi, siklus 4 bulan (Rp360.000 per 4 bulan), berlaku untuk masa aktif mulai 11 Januari 2027.')
        ->assertMountedActionModalSee('Jika dibatalkan, tetap paket Paket Prestasi, siklus 1 bulan.');
});

it('shows the configured QRIS fee on the plan cards', function (): void {
    PaymentFeePolicy::query()->where('purpose', 'subscription')->update(['payer_share_basis_points' => 10_000]);
    $plan = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 300_000])]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create(['active_until' => '2027-01-30']);

    subscriptionPage(subscriptionAdmin($subscription->tenant_id))
        ->assertSee('+ biaya QRIS Rp2.115, total transfer Rp302.115');
});

it('pays an upgrade with the QRIS in one step', function (): void {
    // Livewire drops temporary uploads that look a day old, so this one runs on the real clock.
    CarbonImmutable::setTestNow();
    subscriptionQris();
    $renewal = billedSubscription();
    $bigger = SubscriptionPlan::factory()->create(['name' => 'Paket Juara', 'cycles' => cycles([1 => 900_000])]);
    $total = app(SubscriptionInvoiceService::class)->quote(900_000)->grossAmount;

    $page = subscriptionPage(subscriptionAdmin($renewal->tenant_id))
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $bigger->id, 'month_count' => 1, 'total' => $total]))
        ->assertMountedActionModalSee(['QRIS Langganan', 'Paket Juara, 1 bulan']);

    expect(SubscriptionInvoice::query()->sole()->is($renewal))->toBeTrue();

    $page->set('mountedActions.0.data.proof_file', [UploadedFile::fake()->image('bukti.png', 300, 300)])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Bukti pembayaran terkirim');

    $upgrade = SubscriptionInvoice::query()->unsettled()->sole();
    expect($upgrade->plan_id)->toBe($bigger->id)
        ->and($upgrade->total_amount)->toBe($total)
        ->and($upgrade->status)->toBe(SubscriptionInvoiceStatus::PendingVerification)
        ->and($renewal->refresh()->status)->toBe(SubscriptionInvoiceStatus::Cancelled);
});

it('bills nothing when the total changed while the upgrade was being paid', function (): void {
    CarbonImmutable::setTestNow();
    subscriptionQris();
    $renewal = billedSubscription();
    $bigger = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 900_000])]);

    subscriptionPage(subscriptionAdmin($renewal->tenant_id))
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $bigger->id, 'month_count' => 1, 'total' => 1]))
        ->set('mountedActions.0.data.proof_file', [UploadedFile::fake()->image('bukti.png', 300, 300)])
        ->callMountedAction()
        ->assertNotified('Bukti tidak dapat dikirim');

    expect(SubscriptionInvoice::query()->sole()->status)->toBe(SubscriptionInvoiceStatus::Open)
        ->and(SubscriptionPaymentProof::query()->count())->toBe(0);
});

it('schedules an upgrade from the Paket page without a payment', function (): void {
    subscriptionQris();
    $renewal = billedSubscription();
    $bigger = SubscriptionPlan::factory()->create(['name' => 'Paket Juara', 'cycles' => cycles([1 => 900_000])]);

    subscriptionPage(subscriptionAdmin($renewal->tenant_id))
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $bigger->id, 'month_count' => 1, 'total' => 1]))
        ->set('mountedActions.0.data.timing', 'scheduled')
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Upgrade dijadwalkan');

    expect($renewal->subscription->refresh()->next_plan_id)->toBe($bigger->id)
        ->and($renewal->subscription->plan_id)->not->toBe($bigger->id)
        ->and(SubscriptionInvoice::query()->where('type', SubscriptionInvoiceType::Upgrade)->exists())->toBeFalse()
        ->and(SubscriptionPaymentProof::query()->count())->toBe(0);
});

it('schedules an upgrade while a payment waits for verification', function (): void {
    subscriptionQris();
    $renewal = billedSubscription();
    $renewal->update(['status' => SubscriptionInvoiceStatus::PendingVerification]);
    $bigger = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 900_000])]);

    subscriptionPage(subscriptionAdmin($renewal->tenant_id))
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $bigger->id, 'month_count' => 1, 'total' => 1]))
        ->assertMountedActionModalSee('Masih ada bukti pembayaran yang menunggu verifikasi.')
        ->set('mountedActions.0.data.timing', 'scheduled')
        ->callMountedAction()
        ->assertNotified('Upgrade dijadwalkan');

    expect($renewal->subscription->refresh()->next_plan_id)->toBe($bigger->id);
});

it('warns which days an immediate upgrade forfeits', function (): void {
    subscriptionQris();
    $plan = SubscriptionPlan::factory()->create(['name' => 'Paket Prestasi', 'cycles' => cycles([1 => 275_000])]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create(['active_until' => '2027-01-30']);
    $bigger = SubscriptionPlan::factory()->create(['name' => 'Paket Juara', 'cycles' => cycles([1 => 900_000])]);

    subscriptionPage(subscriptionAdmin($subscription->tenant_id))
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $bigger->id, 'month_count' => 1, 'total' => 1]))
        ->assertMountedActionModalSee([
            'Sisa 46 hari paket Paket Prestasi (berlaku sampai 30 Januari 2027) akan hangus saat pembayaran disetujui.',
            'Paket Juara berlaku 1 bulan sejak disetujui.',
        ]);
});

it('does not warn about forfeited days when the subscription has lapsed', function (): void {
    subscriptionQris();
    $plan = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 275_000])]);
    $subscription = TenantSubscription::factory()->for($plan, 'plan')->create(['active_until' => '2026-12-10']);
    $bigger = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 900_000])]);

    subscriptionPage(subscriptionAdmin($subscription->tenant_id))
        ->mountAction(TestAction::make('changePlan')->arguments(['plan' => $bigger->id, 'month_count' => 1, 'total' => 1]))
        ->assertMountedActionModalDontSee('akan hangus');
});

it('issues the due bill when the admin opens the page and the nightly job has not run', function (): void {
    subscriptionQris();
    $subscription = TenantSubscription::factory()->create(['active_until' => '2026-12-01']);
    $admin = subscriptionAdmin($subscription->tenant_id);

    subscriptionPage($admin)->assertActionVisible('payInvoice');
    subscriptionPage($admin);

    expect(SubscriptionInvoice::query()->sole()->status)->toBe(SubscriptionInvoiceStatus::Open);
});

it('issues no bill from the page before it is due or for staff', function (string $role, string $activeUntil): void {
    $subscription = TenantSubscription::factory()->create(['active_until' => $activeUntil]);

    subscriptionPage(subscriptionAdmin($subscription->tenant_id, $role));

    expect(SubscriptionInvoice::query()->count())->toBe(0);
})->with([
    'admin, not due yet' => ['admin', '2027-01-30'],
    'staff, already ended' => ['pelatih', '2026-12-01'],
]);

it('spells out what every module holds', function (SubscriptionFeature $feature): void {
    expect($feature->getPoints())->not->toBeEmpty();
})->with(SubscriptionFeature::cases());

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

it('gives the printable invoice to its SSB admin only', function (): void {
    $invoice = billedSubscription();
    $other = subscriptionAdmin(Tenant::factory()->create()->id);

    $this->actingAs($other)->get(route('app.subscription-invoices.show', $invoice))->assertForbidden();
    $this->actingAs(subscriptionAdmin($invoice->tenant_id))
        ->get(route('app.subscription-invoices.show', $invoice))
        ->assertOk()
        ->assertSee($invoice->number)
        ->assertSee($invoice->tenant->name)
        ->assertSee('Paket Prestasi')
        ->assertSee('Rp275.000')
        ->assertSee('Cetak invoice');
});

it('refuses a proof when the bill changed after the page was opened', function (): void {
    // Livewire drops temporary uploads that look a day old, so this one runs on the real clock.
    CarbonImmutable::setTestNow();
    subscriptionQris();
    $renewal = billedSubscription();
    $page = subscriptionPage(subscriptionAdmin($renewal->tenant_id));
    $bigger = SubscriptionPlan::factory()->create(['cycles' => cycles([1 => 900_000])]);
    app(SubscriptionService::class)->changePlan($renewal->subscription, $bigger, 1, PlatformUser::factory()->create());

    $page->mountAction('payInvoice', ['invoice' => $renewal->id])
        ->set('mountedActions.0.data.proof_file', [UploadedFile::fake()->image('bukti.png', 300, 300)])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified(Notification::make()->danger()->title('Bukti tidak dapat dikirim')->body('Tagihan ini sudah diganti. Periksa nominal tagihan terbaru, lalu unggah lagi.'));

    expect(SubscriptionPaymentProof::query()->count())->toBe(0)
        ->and(SubscriptionInvoice::query()->unsettled()->sole()->status)->toBe(SubscriptionInvoiceStatus::Open);
});
