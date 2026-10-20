<?php

namespace App\Providers\Filament;

use App\Filament\Platform\Pages\BtnMerchantConfirmations;
use App\Filament\Platform\Pages\BtnProviderHistory;
use App\Filament\Platform\Pages\DeploymentModeHistory;
use App\Filament\Platform\Pages\DeploymentModePreflight;
use App\Filament\Platform\Pages\DeploymentModeSettings;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class PlatformPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('platform')
            ->path('platform')
            ->authGuard('platform')
            ->login()
            ->brandName('Akademi Platform')
            ->favicon(secure_asset('images/landing/bb-logo.png'))
            ->darkMode(false)
            ->pages([
                Dashboard::class,
                DeploymentModeSettings::class,
                BtnMerchantConfirmations::class,
                BtnProviderHistory::class,
                DeploymentModeHistory::class,
                DeploymentModePreflight::class,
            ])
            ->discoverResources(in: app_path('Filament/Platform/Resources'), for: 'App\\Filament\\Platform\\Resources')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->colors([
                'primary' => Color::Sky,
            ]);
    }
}
