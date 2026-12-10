<?php

namespace App\Filament\Pages\Auth;

use App\Support\EmailNormalizer;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as FilamentLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Filament\Schemas\Components\Component;
use Filament\Support\Enums\Width;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportRedirects\Redirector;

class SsbLogin extends FilamentLogin
{
    /** @var list<string> */
    private const PANEL_IDS = ['ssb', 'lts', 'platform'];

    protected static string $layout = 'filament.auth.layout.login';

    protected bool $hasTopbar = false;

    /** @var array<string, mixed> */
    protected array $extraBodyAttributes = [
        'class' => 'sky-login-page',
    ];

    public function mount(): void
    {
        $this->clearIntendedUrlNotMatchingPanel(Filament::getCurrentPanel());

        parent::mount();
    }

    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $data = $this->form->getState();
        $credentials = $this->getCredentialsFromFormData($data);
        $remember = (bool) ($data['remember'] ?? false);
        $timeboxDuration = (int) config('auth.timebox_duration', 200_000);

        /** @var array{panel: Panel, guard: SessionGuard, user: Authenticatable} $matched */
        $matched = app(Timebox::class)->call(function (Timebox $timebox) use ($credentials, $remember): array {
            foreach ($this->candidatePanelIds() as $panelId) {
                $panel = Filament::getPanel($panelId);

                /** @var SessionGuard $authGuard */
                $authGuard = auth($panel->getAuthGuard());
                $authProvider = $authGuard->getProvider();

                $this->fireAttemptingEvent($authGuard, $credentials, $remember);

                $user = $authProvider->retrieveByCredentials($credentials);

                if ((! $user) || (! $authProvider->validateCredentials($user, $credentials))) {
                    $this->fireFailedEvent($authGuard, $user, $credentials);

                    continue;
                }

                if (! $this->isUserAllowedToAccessTargetPanel($user, $panel)) {
                    $this->fireFailedEvent($authGuard, $user, $credentials);

                    continue;
                }

                $timebox->returnEarly();

                return [
                    'panel' => $panel,
                    'guard' => $authGuard,
                    'user' => $user,
                ];
            }

            $this->userUndertakingMultiFactorAuthentication = null;
            $this->throwFailureValidationException();
        }, $timeboxDuration);

        $targetPanel = $matched['panel'];
        $targetGuard = $matched['guard'];

        if (! $targetGuard->attemptWhen(
            $credentials,
            fn (Authenticatable $user): bool => $this->isUserAllowedToAccessTargetPanel($user, $targetPanel),
            $remember,
        )) {
            $this->throwFailureValidationException();
        }

        session()->regenerate();

        $this->clearIntendedUrlNotMatchingPanel($targetPanel);

        $targetUrl = $targetPanel->getUrl() ?? url('/' . trim($targetPanel->getPath(), '/'));

        return new class($targetUrl) implements LoginResponse
        {
            public function __construct(private readonly string $url) {}

            public function toResponse($request): RedirectResponse | Redirector
            {
                return redirect()->intended($this->url);
            }
        };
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

    /** @return list<string> */
    private function candidatePanelIds(): array
    {
        $currentPanelId = Filament::getCurrentPanel()?->getId();

        if ($currentPanelId === null || ! in_array($currentPanelId, self::PANEL_IDS, true)) {
            return self::PANEL_IDS;
        }

        return [
            $currentPanelId,
            ...array_values(array_filter(
                self::PANEL_IDS,
                static fn (string $panelId): bool => $panelId !== $currentPanelId,
            )),
        ];
    }

    private function isUserAllowedToAccessTargetPanel(Authenticatable $user, Panel $panel): bool
    {
        if (! ($user instanceof FilamentUser)) {
            return true;
        }

        return $user->canAccessPanel($panel);
    }

    private function clearIntendedUrlNotMatchingPanel(?Panel $panel): void
    {
        $panelPath = $panel?->getPath();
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
