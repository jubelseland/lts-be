<?php

use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionInvoiceType;
use App\Models\Notification;
use App\Models\PlatformSetting;
use App\Models\PlatformUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPaymentProof;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantSubscription;
use App\Services\SubscriptionInvoiceService;
use App\Services\SubscriptionPaymentService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

function activeSubscription(array $attributes = []): TenantSubscription
{
    return TenantSubscription::factory()->create([
        'period_starts_on' => '2026-12-01',
        'active_until' => '2026-12-30',
        'period_value' => 100_000,
        ...$attributes,
    ]);
}

function approveProof(SubscriptionPaymentProof $proof): void
{
    app(SubscriptionPaymentService::class)->approve($proof, PlatformUser::factory()->create());
}

beforeEach(function (): void {
    Storage::fake('s3');
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');
});

it('extends from the old end when a renewal is paid before expiry', function (): void {
    $subscription = activeSubscription();
    $proof = SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 100_000)->create();
    $admin = subscriptionAdmin($proof->tenant_id);

    approveProof($proof);

    $subscription->refresh();
    $proof->refresh();
    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'subscription_payment_approved')->exists())->toBeTrue();
    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'subscription_payment_approved')->firstOrFail()->message_id)->toContain($proof->invoice->number);
    expect($subscription->active_until->toDateString())->toBe('2027-01-30')
        ->and($subscription->period_starts_on->toDateString())->toBe('2026-12-16')
        ->and($subscription->period_value)->toBe(150_000)
        ->and($proof->status)->toBe(SubscriptionPaymentProof::STATUS_APPROVED)
        ->and($proof->reviewed_at)->not->toBeNull()
        ->and($proof->invoice->status)->toBe(SubscriptionInvoiceStatus::Paid)
        ->and($proof->invoice->paid_at)->not->toBeNull()
        ->and($proof->invoice->period_starts_on->toDateString())->toBe('2026-12-31')
        ->and($proof->invoice->period_ends_on->toDateString())->toBe('2027-01-30')
        ->and($subscription->histories()->where('action', 'renewed')->exists())->toBeTrue();
});

it('starts a new period today when paid after the SSB was locked', function (): void {
    $subscription = activeSubscription(['period_starts_on' => '2026-11-01', 'active_until' => '2026-11-30']);

    approveProof(SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 100_000)->create());

    expect($subscription->refresh()->active_until->toDateString())->toBe('2027-01-15')
        ->and($subscription->period_starts_on->toDateString())->toBe('2026-12-16')
        ->and($subscription->period_value)->toBe(100_000);
});

it('keeps the old end when the proof was sent in time but verified late', function (int $grace, string $sentAt, string $expected): void {
    PlatformSetting::query()->whereKey(1)->update(['subscription_grace_days' => $grace]);
    $subscription = activeSubscription(['period_starts_on' => '2026-11-11', 'active_until' => '2026-12-10']);
    CarbonImmutable::setTestNow($sentAt);
    $proof = SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 100_000)->create();
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');

    approveProof($proof);

    expect($subscription->refresh()->active_until->toDateString())->toBe($expected);
})->with([
    'sent on the last active day' => [0, '2026-12-10 03:00:00', '2027-01-10'],
    'sent during the grace days' => [3, '2026-12-13 03:00:00', '2027-01-10'],
    'sent after the SSB locked' => [0, '2026-12-11 03:00:00', '2027-01-15'],
]);

it('activates a first payment from today', function (): void {
    $subscription = activeSubscription(['period_starts_on' => null, 'active_until' => null, 'period_value' => 0, 'month_count' => 12]);

    approveProof(SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 1_000_000)->create());

    expect($subscription->refresh()->active_until->toDateString())->toBe('2027-12-15')
        ->and($subscription->period_value)->toBe(1_000_000);
});

it('turns what is left of a paid period into bonus days on upgrade', function (): void {
    $subscription = activeSubscription(['period_starts_on' => '2026-12-01', 'active_until' => '2026-12-30']);
    $full = SubscriptionPlan::factory()->create();
    $proof = SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 300_000)->create();
    $proof->invoice->update(['type' => SubscriptionInvoiceType::Upgrade, 'plan_id' => $full->id]);

    approveProof($proof);

    $subscription->refresh();
    $invoice = $proof->invoice->refresh();
    expect($subscription->plan_id)->toBe($full->id)
        ->and($invoice->bonus_days)->toBe(6)
        ->and($subscription->active_until->toDateString())->toBe('2027-01-21')
        ->and($subscription->period_starts_on->toDateString())->toBe('2026-12-16')
        ->and($subscription->period_value)->toBe(350_000)
        ->and($subscription->histories()->where('action', 'upgraded')->exists())->toBeTrue();
});

it('adds the remaining trial days on upgrade and ends the trial', function (): void {
    $subscription = activeSubscription(['active_until' => '2026-12-20', 'trial_ends_on' => '2026-12-20', 'period_value' => 0]);
    $proof = SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 300_000)->create();
    $proof->invoice->update(['type' => SubscriptionInvoiceType::Upgrade]);

    approveProof($proof);

    expect($proof->invoice->refresh()->bonus_days)->toBe(5)
        ->and($subscription->refresh()->active_until->toDateString())->toBe('2027-01-20')
        ->and($subscription->trial_ends_on)->toBeNull();
});

it('applies a payment only once when approved twice', function (): void {
    $proof = SubscriptionPaymentProof::factory()->create();
    $actor = PlatformUser::factory()->create();
    app(SubscriptionPaymentService::class)->approve($proof, $actor);
    $activeUntil = $proof->invoice->subscription->refresh()->active_until;

    expect(fn () => app(SubscriptionPaymentService::class)->approve($proof->refresh(), $actor))->toThrow(ValidationException::class)
        ->and($proof->invoice->subscription->refresh()->active_until->equalTo($activeUntil))->toBeTrue();
});

it('stores a private proof and waits for verification', function (): void {
    $qris = subscriptionQris();
    $invoice = app(SubscriptionInvoiceService::class)->issueRenewal(activeSubscription());
    $user = subscriptionAdmin($invoice->tenant_id);
    $platformAdmin = PlatformUser::factory()->create();

    $proof = app(SubscriptionPaymentService::class)->submit($user, $invoice, UploadedFile::fake()->image('bukti.jpg'));

    expect($platformAdmin->notifications()->sole()->data['viewData']['category'])->toBe('subscription')
        ->and($platformAdmin->notifications()->sole()->data['body'])->toContain($invoice->invoice_number);

    expect($proof->status)->toBe(SubscriptionPaymentProof::STATUS_PENDING)
        ->and($proof->proof_path)->toStartWith('subscription-payment-proofs/' . $invoice->tenant_id . '/' . $invoice->id . '/')
        ->and($proof->proof_original_name)->toBe('bukti.jpg')
        ->and($proof->platform_qris_id)->toBe($qris->id)
        ->and($proof->submitted_by_user_id)->toBe($user->id)
        ->and($invoice->refresh()->status)->toBe(SubscriptionInvoiceStatus::PendingVerification);
    Storage::disk('s3')->assertExists($proof->proof_path);
});

it('refuses a proof for an invoice that is not open', function (SubscriptionInvoiceStatus $status): void {
    subscriptionQris();
    $invoice = SubscriptionInvoice::factory()->create(['status' => $status]);

    expect(fn () => app(SubscriptionPaymentService::class)->submit(subscriptionAdmin($invoice->tenant_id), $invoice, UploadedFile::fake()->image('bukti.jpg')))
        ->toThrow(ValidationException::class);

    expect(Storage::disk('s3')->allFiles())->toBeEmpty()
        ->and(SubscriptionPaymentProof::query()->count())->toBe(0);
})->with([SubscriptionInvoiceStatus::Cancelled, SubscriptionInvoiceStatus::Paid, SubscriptionInvoiceStatus::PendingVerification]);

it('refuses a proof from someone who is not an admin of that SSB', function (bool $sameTenant, string $role): void {
    subscriptionQris();
    $invoice = SubscriptionInvoice::factory()->create();
    $user = subscriptionAdmin($sameTenant ? $invoice->tenant_id : Tenant::factory()->create()->id, $role);

    expect(fn () => app(SubscriptionPaymentService::class)->submit($user, $invoice, UploadedFile::fake()->image('bukti.jpg')))
        ->toThrow(AuthorizationException::class);

    expect(Storage::disk('s3')->allFiles())->toBeEmpty();
})->with([
    'admin of another SSB' => [false, 'admin'],
    'staff of the same SSB' => [true, 'pelatih'],
]);

it('refuses a proof while Platform has no subscription QRIS', function (): void {
    $invoice = SubscriptionInvoice::factory()->create();

    expect(fn () => app(SubscriptionPaymentService::class)->submit(subscriptionAdmin($invoice->tenant_id), $invoice, UploadedFile::fake()->image('bukti.jpg')))
        ->toThrow(ValidationException::class);

    expect(Storage::disk('s3')->allFiles())->toBeEmpty();
});

it('reopens the invoice and keeps the reason when a proof is rejected', function (): void {
    $proof = SubscriptionPaymentProof::factory()->create();
    $actor = PlatformUser::factory()->create();
    $service = app(SubscriptionPaymentService::class);

    expect(fn () => $service->reject($proof, $actor, '   '))->toThrow(ValidationException::class);

    $admin = subscriptionAdmin($proof->tenant_id);

    $service->reject($proof, $actor, 'Nominal tidak sesuai.');

    $proof->refresh();
    expect(Notification::query()->where('user_id', $admin->id)->where('type', 'subscription_payment_rejected')->exists())->toBeTrue();
    expect($proof->status)->toBe(SubscriptionPaymentProof::STATUS_REJECTED)
        ->and($proof->rejection_reason)->toBe('Nominal tidak sesuai.')
        ->and($proof->reviewed_by_platform_user_id)->toBe($actor->id)
        ->and($proof->invoice->status)->toBe(SubscriptionInvoiceStatus::Open)
        ->and(fn () => $service->approve($proof, $actor))->toThrow(ValidationException::class);
});

it('records the type and size of the WebP file it stores, not of the upload', function (): void {
    subscriptionQris();
    $invoice = app(SubscriptionInvoiceService::class)->issueRenewal(activeSubscription());

    $proof = app(SubscriptionPaymentService::class)->submit(subscriptionAdmin($invoice->tenant_id), $invoice, UploadedFile::fake()->image('bukti.png', 300, 300));

    expect($proof->proof_mime_type)->toBe('image/webp')
        ->and($proof->proof_file_size)->toBe(Storage::disk('s3')->size($proof->proof_path));
});
