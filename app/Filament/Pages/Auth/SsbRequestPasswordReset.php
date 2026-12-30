<?php

namespace App\Filament\Pages\Auth;

use App\Exceptions\OneTimeCodeThrottledException;
use App\Services\OneTimeCodeService;
use App\Services\PasswordRecoveryService;
use App\Support\EmailNormalizer;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/**
 * Forgot-password page for the shared dashboard login. Step one emails a six-digit code;
 * step two takes the code with the new password. Works for SSB, LTS and Platform accounts.
 */
class SsbRequestPasswordReset extends RequestPasswordReset
{
    protected static string $layout = 'filament.auth.layout.login';

    protected bool $hasTopbar = false;

    /** @var array<string, mixed> */
    protected array $extraBodyAttributes = [
        'class' => 'sky-login-page',
    ];

    /** The address a code was requested for; null while the visitor is still on step one. */
    #[Locked]
    public ?string $email = null;

    /** Unix time from which another code may be asked for; drives the countdown on the resend link. */
    #[Locked]
    public ?int $resendAvailableAt = null;

    public function request(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        $data = $this->form->getState();
        $email = EmailNormalizer::normalize($data['email'] ?? null) ?? '';

        $this->sendCodeTo($email);
        $this->showStep($email);
    }

    public function resendCode(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        if ($this->email !== null) {
            $this->sendCodeTo($this->email);
        }
    }

    public function useAnotherEmail(): void
    {
        $previousEmail = $this->email;

        $this->showStep(null);
        $this->form->fill(['email' => $previousEmail]);
    }

    public function resetWithCode(): void
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return;
        }

        if ($this->email === null) {
            return;
        }

        $data = $this->form->getState();

        $reset = app(PasswordRecoveryService::class)->reset(
            $this->email,
            (string) $data['otp'],
            (string) $data['password'],
            PasswordRecoveryService::DASHBOARD_ACCOUNTS,
        );

        if (! $reset) {
            throw ValidationException::withMessages([
                'data.otp' => 'Kode verifikasi salah atau sudah kedaluwarsa. Minta kode baru bila perlu.',
            ]);
        }

        Notification::make()
            ->title('Kata sandi berhasil diubah')
            ->body('Silakan masuk dengan kata sandi baru Anda.')
            ->success()
            ->send();

        $this->redirect(filament()->getLoginUrl());
    }

    public function form(Schema $schema): Schema
    {
        if ($this->email === null) {
            return $schema->components([
                $this->getEmailFormComponent(),
            ]);
        }

        return $schema->components([
            OneTimeCodeInput::make('otp')
                ->label('Kode verifikasi')
                ->required()
                ->validationMessages([
                    'digits' => 'Kode verifikasi terdiri dari 6 angka.',
                    'numeric' => 'Kode verifikasi terdiri dari 6 angka.',
                ])
                ->autofocus(),
            View::make('filament.auth.password-reset.resend-code')
                ->viewData(fn (): array => [
                    'resendAvailableAt' => $this->resendAvailableAt,
                    'secondsUntilResend' => $this->secondsUntilResend(),
                ]),
            TextInput::make('password')
                ->label('Kata sandi baru')
                ->password()
                ->revealable()
                ->required()
                ->minLength(8)
                ->maxLength(100)
                ->same('passwordConfirmation')
                ->validationMessages(['same' => 'Konfirmasi kata sandi tidak cocok.'])
                ->autocomplete('new-password'),
            TextInput::make('passwordConfirmation')
                ->label('Ulangi kata sandi baru')
                ->password()
                ->revealable()
                ->required()
                ->dehydrated(false)
                ->autocomplete('new-password'),
        ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email akun')
            ->email()
            ->required()
            ->maxLength(150)
            ->autocomplete('email')
            ->autofocus();
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler($this->email === null ? 'request' : 'resetWithCode')
            ->footer([
                Actions::make($this->getFormActions())
                    ->alignment($this->getFormActionsAlignment())
                    ->fullWidth($this->hasFullWidthFormActions())
                    ->key('form-actions'),
                Actions::make($this->getSecondaryActions())
                    ->alignment(Alignment::Center)
                    ->key('secondary-actions'),
            ]);
    }

    /**
     * @return array<Action | ActionGroup>
     */
    protected function getFormActions(): array
    {
        if ($this->email === null) {
            return [
                Action::make('request')
                    ->label('Kirim kode verifikasi')
                    ->submit('request'),
            ];
        }

        return [
            Action::make('resetWithCode')
                ->label('Simpan kata sandi baru')
                ->submit('resetWithCode'),
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getSecondaryActions(): array
    {
        return [$this->loginAction];
    }

    public function getTitle(): string | Htmlable
    {
        return 'Lupa kata sandi';
    }

    public function getHeading(): string | Htmlable | null
    {
        return $this->email === null ? 'Lupa kata sandi?' : 'Cek email Anda';
    }

    public function getSubheading(): string | Htmlable | null
    {
        if ($this->email === null) {
            return 'Masukkan email akun Anda. Kami akan mengirim kode verifikasi 6 angka ke email tersebut.';
        }

        return new HtmlString(view('filament.auth.password-reset.code-sent-to', ['email' => $this->email])->render());
    }

    public function getMaxWidth(): Width | string | null
    {
        return Width::Full;
    }

    public function hasLogo(): bool
    {
        return false;
    }

    /** @return array<string, mixed> */
    protected function getLayoutData(): array
    {
        return [
            ...parent::getLayoutData(),
            'productBrand' => true,
        ];
    }

    /** The form fields depend on the step, so the schemas built for the previous step are dropped. */
    private function showStep(?string $email): void
    {
        $this->email = $email;
        $this->cachedSchemas = [];
        $this->form->fill();
    }

    private function secondsUntilResend(): int
    {
        return max(0, ($this->resendAvailableAt ?? 0) - now()->getTimestamp());
    }

    private function sendCodeTo(string $email): void
    {
        try {
            app(PasswordRecoveryService::class)->sendCode($email, PasswordRecoveryService::DASHBOARD_ACCOUNTS);
        } catch (OneTimeCodeThrottledException $exception) {
            $this->resendAvailableAt = now()->addSeconds($exception->retryAfterSeconds)->getTimestamp();

            Notification::make()
                ->title($exception->userMessage())
                ->warning()
                ->send();

            return;
        }

        $this->resendAvailableAt = now()->addSeconds(OneTimeCodeService::RESEND_COOLDOWN_SECONDS)->getTimestamp();

        Notification::make()
            ->title('Permintaan kode diproses')
            ->body('Jika email terdaftar, kode verifikasi akan masuk dalam beberapa menit. Cek juga folder spam.')
            ->success()
            ->send();
    }
}
