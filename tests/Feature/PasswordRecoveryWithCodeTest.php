<?php

use App\Enums\OneTimeCodePurpose;
use App\Exceptions\OneTimeCodeThrottledException;
use App\Filament\Pages\Auth\SsbRequestPasswordReset;
use App\Models\EmailOneTimeCode;
use App\Models\LtsUser;
use App\Models\PlatformUser;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\OneTimeCodeNotification;
use App\Services\OneTimeCodeService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('the API forgot-password response never contains a reset token and emails a code instead', function (): void {
    Notification::fake();
    $tenant = Tenant::factory()->create();
    User::factory()->asStudent()->create(['tenant_id' => $tenant->id, 'email' => 'siswa@example.com']);

    $response = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'siswa@example.com'])
        ->assertSuccessful()
        ->assertJsonPath('data', null);

    expect($response->json())->not->toHaveKey('data.token');
    expect(sentPasswordResetCode('siswa@example.com'))->toMatch('/^\d{6}$/');
});

test('the API forgot-password answers the same for an unknown email and sends nothing', function (): void {
    Notification::fake();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tidak-ada@example.com'])
        ->assertSuccessful()
        ->assertJsonPath('data', null)
        ->assertJsonPath('message', 'Jika email terdaftar, kode verifikasi telah dikirim ke email tersebut');

    Notification::assertNothingSent();
});

test('a wrong API reset code is refused and the account password stays the same', function (): void {
    Notification::fake();
    $tenant = Tenant::factory()->create();
    $user = User::factory()->asStudent()->create([
        'tenant_id' => $tenant->id,
        'email' => 'siswa@example.com',
        'password' => 'old-password-123',
    ]);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'siswa@example.com'])->assertSuccessful();
    $code = sentPasswordResetCode('siswa@example.com');
    $wrongCode = $code === '000000' ? '111111' : '000000';

    $this->postJson('/api/v1/auth/reset-password', [
        'email' => 'siswa@example.com',
        'otp' => $wrongCode,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertUnprocessable()->assertJsonPath('error_code', 'VALIDATION_ERROR');

    expect(Hash::check('old-password-123', $user->refresh()->password))->toBeTrue();
});

test('asking for another code within a minute is rate limited', function (): void {
    Notification::fake();
    $tenant = Tenant::factory()->create();
    User::factory()->asStudent()->create(['tenant_id' => $tenant->id, 'email' => 'siswa@example.com']);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'siswa@example.com'])->assertSuccessful();

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'siswa@example.com'])
        ->assertTooManyRequests()
        ->assertJsonPath('error_code', 'RATE_LIMITED');

    Notification::assertSentOnDemandTimes(OneTimeCodeNotification::class, 1);
});

test('a code stops working after five wrong guesses', function (): void {
    $codes = app(OneTimeCodeService::class);
    $code = $codes->issue(OneTimeCodePurpose::PasswordReset, 'akun@example.com');
    $wrongCode = $code === '000000' ? '111111' : '000000';

    foreach (range(1, OneTimeCodeService::MAX_FAILED_ATTEMPTS) as $attempt) {
        expect($codes->consume(OneTimeCodePurpose::PasswordReset, 'akun@example.com', $wrongCode))->toBeFalse();
    }

    expect($codes->consume(OneTimeCodePurpose::PasswordReset, 'akun@example.com', $code))->toBeFalse();
});

test('a code works once, expires, and is replaced by a newer code', function (): void {
    $codes = app(OneTimeCodeService::class);
    $first = $codes->issue(OneTimeCodePurpose::PasswordReset, 'akun@example.com');

    $this->travel(61)->seconds();
    $second = $codes->issue(OneTimeCodePurpose::PasswordReset, 'akun@example.com');

    expect($codes->consume(OneTimeCodePurpose::PasswordReset, 'akun@example.com', $first))->toBe($first === $second)
        ->and($codes->consume(OneTimeCodePurpose::TenantApplicationEmail, 'akun@example.com', $second))->toBeFalse()
        ->and($codes->consume(OneTimeCodePurpose::PasswordReset, 'akun@example.com', $second))->toBe($first !== $second)
        ->and($codes->consume(OneTimeCodePurpose::PasswordReset, 'akun@example.com', $second))->toBeFalse();

    $third = $codes->issue(OneTimeCodePurpose::PasswordReset, 'lain@example.com');
    $this->travel(OneTimeCodeService::LIFETIME_MINUTES + 1)->minutes();

    expect($codes->consume(OneTimeCodePurpose::PasswordReset, 'lain@example.com', $third))->toBeFalse();
});

test('one address gets at most five codes an hour', function (): void {
    $codes = app(OneTimeCodeService::class);

    foreach (range(1, OneTimeCodeService::MAX_CODES_PER_HOUR) as $request) {
        $codes->issue(OneTimeCodePurpose::PasswordReset, 'akun@example.com');
        $this->travel(OneTimeCodeService::RESEND_COOLDOWN_SECONDS + 1)->seconds();
    }

    expect(fn (): string => $codes->issue(OneTimeCodePurpose::PasswordReset, 'akun@example.com'))
        ->toThrow(OneTimeCodeThrottledException::class);

    expect(EmailOneTimeCode::query()->where('email', 'akun@example.com')->count())->toBe(OneTimeCodeService::MAX_CODES_PER_HOUR)
        ->and(EmailOneTimeCode::query()->value('code_hash'))->not->toMatch('/^\d{6}$/');
});

test('the login page links to the code-based forgot password page', function (): void {
    $this->get('/app/login')
        ->assertOk()
        ->assertSee(url('/app/password-reset/request'), false);

    $this->get('/app/password-reset/request')
        ->assertOk()
        ->assertSee('Lupa kata sandi?');
});

test('an LTS operator resets a forgotten password from the shared login page with an emailed code', function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $operator = LtsUser::factory()->create([
        'email' => 'operator@example.test',
        'password' => 'old-password-123',
        'is_active' => true,
    ]);

    $page = Livewire::test(SsbRequestPasswordReset::class)
        ->fillForm(['email' => 'OPERATOR@example.test'])
        ->call('request')
        ->assertHasNoFormErrors()
        ->assertSet('email', 'operator@example.test')
        ->assertSee('Cek email Anda');

    $code = sentPasswordResetCode('operator@example.test');

    $page->fillForm([
        'otp' => $code,
        'password' => 'new-password-123',
        'passwordConfirmation' => 'new-password-123',
    ])
        ->call('resetWithCode')
        ->assertHasNoFormErrors()
        ->assertRedirect(Filament::getPanel('ssb')->getLoginUrl());

    expect(Hash::check('new-password-123', $operator->refresh()->password))->toBeTrue();
});

test('the forgot password page refuses a wrong code and keeps the old password', function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $admin = PlatformUser::factory()->create([
        'email' => 'platform@example.test',
        'password' => 'old-password-123',
        'is_active' => true,
    ]);

    $page = Livewire::test(SsbRequestPasswordReset::class)
        ->fillForm(['email' => 'platform@example.test'])
        ->call('request');

    $code = sentPasswordResetCode('platform@example.test');

    $page->fillForm([
        'otp' => $code === '000000' ? '111111' : '000000',
        'password' => 'new-password-123',
        'passwordConfirmation' => 'new-password-123',
    ])
        ->call('resetWithCode')
        ->assertHasErrors(['data.otp'])
        ->assertNoRedirect();

    expect(Hash::check('old-password-123', $admin->refresh()->password))->toBeTrue();
});

test('the forgot password page does not reveal whether an email is registered', function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(SsbRequestPasswordReset::class)
        ->fillForm(['email' => 'tidak-ada@example.test'])
        ->call('request')
        ->assertSet('email', 'tidak-ada@example.test')
        ->assertNotified('Permintaan kode diproses');

    Notification::assertNothingSent();
});

test('the code step shows six code boxes, the address the code went to and a resend countdown', function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    $this->freezeTime();

    Livewire::test(SsbRequestPasswordReset::class)
        ->fillForm(['email' => 'Pelatih@Example.test'])
        ->call('request')
        ->assertSee('Cek email Anda')
        ->assertSee('pelatih@example.test')
        ->assertSeeHtml('fi-one-time-code-input-ctn')
        ->assertSeeHtml('data-resend-seconds="' . OneTimeCodeService::RESEND_COOLDOWN_SECONDS . '"');
});

test('a resend asked too soon counts down from the wait the server gives, then restarts after a new code', function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));
    User::factory()->create(['email' => 'pelatih@example.test', 'is_active' => true]);
    $this->freezeTime();

    $page = Livewire::test(SsbRequestPasswordReset::class)
        ->fillForm(['email' => 'pelatih@example.test'])
        ->call('request');

    $this->travel(20)->seconds();

    $page->call('resendCode')
        ->assertNotified('Tunggu 40 detik sebelum meminta kode baru.')
        ->assertSeeHtml('data-resend-seconds="40"');

    $this->travel(41)->seconds();

    $page->call('resendCode')
        ->assertSeeHtml('data-resend-seconds="' . OneTimeCodeService::RESEND_COOLDOWN_SECONDS . '"');

    Notification::assertSentTimes(OneTimeCodeNotification::class, 2);
});

test('changing the email goes back to the first step with the address still filled in', function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('ssb'));

    Livewire::test(SsbRequestPasswordReset::class)
        ->fillForm(['email' => 'pelatih@example.test'])
        ->call('request')
        ->call('useAnotherEmail')
        ->assertSet('email', null)
        ->assertFormSet(['email' => 'pelatih@example.test'])
        ->assertSee('Lupa kata sandi?');
});
