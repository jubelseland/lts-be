<?php

use App\Enums\OneTimeCodePurpose;
use App\Models\TenantApplication;
use App\Notifications\OneTimeCodeNotification;
use App\Services\TenantApplicationEmailVerification;
use Illuminate\Support\Facades\Notification;

test('the SSB application form offers email verification next to the contact email', function (): void {
    seedTenantApplicationRegionData();

    $this->get(route('tenant-applications.create'))
        ->assertOk()
        ->assertSee('name="email_verification_token"', false)
        ->assertSee('tenantApplicationEmailVerification(', false)
        ->assertSee('Kirim kode verifikasi');
});

test('the SSB application form takes the emailed code in six boxes that a pasted or autofilled code fills', function (): void {
    seedTenantApplicationRegionData();

    $page = $this->get(route('tenant-applications.create'))->assertOk();

    expect(substr_count($page->getContent(), 'data-code-digit'))->toBe(6)
        ->and(substr_count($page->getContent(), 'autocomplete="one-time-code"'))->toBe(1);

    $page->assertSee('verificationCodeDigits(', false)
        ->assertSee('Masukkan kode verifikasi');
});

test('an applicant verifies the contact email with the emailed code and then submits', function (): void {
    Notification::fake();
    seedTenantApplicationRegionData();

    $this->postJson(route('tenant-applications.email-code.send'), ['email' => 'BUDI@garudamuda.example'])
        ->assertSuccessful()
        ->assertJsonPath('retry_after', 60);

    $code = sentOneTimeCode('budi@garudamuda.example', OneTimeCodePurpose::TenantApplicationEmail);

    $proof = $this->postJson(route('tenant-applications.email-code.verify'), [
        'email' => 'budi@garudamuda.example',
        'otp' => $code,
    ])->assertSuccessful()->json('token');

    expect($proof)->toBeString()->not->toBeEmpty();

    $this->post(route('tenant-applications.store'), validTenantApplicationPayload(['email_verification_token' => $proof]))
        ->assertRedirect(route('tenant-applications.submitted'));

    expect(TenantApplication::query()->where('email', 'budi@garudamuda.example')->exists())->toBeTrue();
});

test('an application without a verified contact email is refused', function (?string $proof): void {
    seedTenantApplicationRegionData();

    $this->from(route('tenant-applications.create'))
        ->post(route('tenant-applications.store'), validTenantApplicationPayload(['email_verification_token' => $proof]))
        ->assertRedirect(route('tenant-applications.create'))
        ->assertSessionHasErrors('email_verification_token');

    expect(TenantApplication::query()->count())->toBe(0);
})->with([
    'missing' => [null],
    'forged' => ['not-a-real-proof'],
    'for another email' => [fn (): string => app(TenantApplicationEmailVerification::class)->proofFor('lain@example.com')],
]);

test('a verification proof expires after two hours', function (): void {
    $verification = app(TenantApplicationEmailVerification::class);
    $proof = $verification->proofFor('budi@garudamuda.example');

    expect($verification->isVerified($proof, 'BUDI@garudamuda.example'))->toBeTrue();

    $this->travel(TenantApplicationEmailVerification::PROOF_LIFETIME_MINUTES + 1)->minutes();

    expect($verification->isVerified($proof, 'budi@garudamuda.example'))->toBeFalse();
});

test('a wrong code does not verify the email', function (): void {
    Notification::fake();

    $this->postJson(route('tenant-applications.email-code.send'), ['email' => 'budi@garudamuda.example'])->assertSuccessful();
    $code = sentOneTimeCode('budi@garudamuda.example', OneTimeCodePurpose::TenantApplicationEmail);

    $this->postJson(route('tenant-applications.email-code.verify'), [
        'email' => 'budi@garudamuda.example',
        'otp' => $code === '000000' ? '111111' : '000000',
    ])->assertUnprocessable()->assertJsonValidationErrors('otp');
});

test('no code is sent to an email that already has an application under review', function (): void {
    Notification::fake();
    makeTenantApplication(['email' => 'budi@garudamuda.example']);

    $this->postJson(route('tenant-applications.email-code.send'), ['email' => 'budi@garudamuda.example'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => 'Email ini sudah dipakai pengajuan SSB yang sedang ditinjau atau sudah disetujui.']);

    Notification::assertNothingSent();
});

test('asking for another verification code within a minute is refused with the wait time', function (): void {
    Notification::fake();

    $this->postJson(route('tenant-applications.email-code.send'), ['email' => 'budi@garudamuda.example'])->assertSuccessful();

    $this->postJson(route('tenant-applications.email-code.send'), ['email' => 'budi@garudamuda.example'])
        ->assertTooManyRequests()
        ->assertJsonPath('retry_after', 60);

    Notification::assertSentOnDemandTimes(OneTimeCodeNotification::class, 1);
});

test('one device can ask for only a few verification codes a minute', function (): void {
    Notification::fake();

    foreach (['satu', 'dua', 'tiga'] as $name) {
        $this->postJson(route('tenant-applications.email-code.send'), ['email' => "{$name}@garudamuda.example"])->assertSuccessful();
    }

    $this->postJson(route('tenant-applications.email-code.send'), ['email' => 'empat@garudamuda.example'])
        ->assertTooManyRequests();
});
