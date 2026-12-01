<?php

namespace App\Filament\Pages\Auth;

use App\Support\EmailNormalizer;
use Filament\Actions\Action;
use Filament\Auth\Pages\Login as FilamentLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

class SsbLogin extends FilamentLogin
{
    protected static string $layout = 'filament.auth.layout.login';

    protected bool $hasTopbar = false;

    /** @var array<string, mixed> */
    protected array $extraBodyAttributes = [
        'class' => 'sky-login-page',
    ];

    public function mount(): void
    {
        $this->clearIntendedUrlForAnotherPanel();

        parent::mount();
    }

    public function getMaxWidth(): Width | string | null
    {
        return Width::Full;
    }

    public function hasLogo(): bool
    {
        return false;
    }

    public function getHeading(): string | Htmlable | null
    {
        return 'Selamat datang';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Masukkan email dan kata sandi untuk melanjutkan ke dashboard Liga TopSkor.';
    }

    /** @return array<string, mixed> */
    protected function getLayoutData(): array
    {
        return [
            ...parent::getLayoutData(),
            'productBrand' => true,
        ];
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('email')
            ->label('Email')
            ->email()
            ->required()
            ->autocomplete('email')
            ->autofocus();
    }

    protected function getRememberFormComponent(): Component
    {
        return Hidden::make('remember')
            ->default(true);
    }

    /** @param array<string, mixed> $data */
    protected function getCredentialsFromFormData(array $data): array
    {
        return [
            'email' => EmailNormalizer::normalize($data['email']) ?? '',
            'password' => $data['password'],
        ];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.email' => 'Email atau kata sandi salah.',
        ]);
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()
            ->label('Masuk');
    }

    private function clearIntendedUrlForAnotherPanel(): void
    {
        $panelPath = Filament::getCurrentPanel()?->getPath();
        $intendedUrl = session()->get('url.intended');

        if (! is_string($intendedUrl) || blank($panelPath)) {
            return;
        }

        $intendedPath = parse_url($intendedUrl, PHP_URL_PATH);
        $currentPanelPath = '/' . trim($panelPath, '/');

        if (
            ! is_string($intendedPath)
            || ($intendedPath !== $currentPanelPath && ! str_starts_with($intendedPath, $currentPanelPath . '/'))
        ) {
            session()->forget('url.intended');
        }
    }
}
