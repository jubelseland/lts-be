<?php

namespace App\Providers\Filament;

use App\Filament\Platform\Pages\ApplicationLogs;
use App\Filament\Platform\Pages\BtnMerchantConfirmations;
use App\Filament\Platform\Pages\BtnProviderHistory;
use App\Filament\Platform\Pages\Dashboard;
use App\Filament\Platform\Pages\DeploymentModeHistory;
use App\Filament\Platform\Pages\DeploymentModePreflight;
use App\Filament\Platform\Pages\DeploymentModeSettings;
use App\Filament\Platform\Pages\PaymentFeeConfiguration;
use App\Filament\Platform\Pages\WalletReconciliation;
use App\Livewire\PlatformDatabaseNotifications;
use App\Services\LtsTenantImpersonationService;
use App\Support\FilamentPanelChrome;
use App\Support\PanelNavigationSearch;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use CharrafiMed\GlobalSearchModal\GlobalSearchResults;
use Filament\Enums\DatabaseNotificationsPosition;
use Filament\Enums\GlobalSearchPosition;
use Filament\Enums\UserMenuPosition;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Vite;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class PlatformPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('platform')
            ->path('platform')
            ->authGuard('platform')
            ->brandName('Jubelse Platform')
            ->brandLogo(fn (): View => view('filament.ssb.logo'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.ico'))
            ->darkMode(false)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->topbar(false)
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('18rem')
            ->collapsedSidebarWidth('4rem')
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->databaseNotifications(
                livewireComponent: PlatformDatabaseNotifications::class,
                isLazy: false,
                position: DatabaseNotificationsPosition::Topbar,
            )
            ->databaseNotificationsPolling('30s')
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => view('filament.ssb.page-toolbar')->render(),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn (): string => LtsTenantImpersonationService::mayImpersonate(auth('platform')->user())
                    ? view('filament.platform.sidebar-tenant-switcher')->render()
                    : '',
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => Vite::withEntryPoints(['resources/js/lts-tenant-switcher.js', 'resources/js/filament-firebase-messaging.js'])->toHtml(),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_LOGO_BEFORE,
                fn (): string => view('filament.ssb.sidebar-collapse-toggle')->render(),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_AFTER,
                fn (): string => app(FilamentPanelChrome::class)->sidebarAccountFooter(),
            )
            ->plugins([
                GlobalSearchModalPlugin::make()
                    ->searchUsing(fn (string $query, GlobalSearchResults $results): GlobalSearchResults => app(PanelNavigationSearch::class)->search($query, $results)),
            ])
            ->navigationItems([
                NavigationItem::make('Halaman Beranda')
                    ->icon(Heroicon::OutlinedGlobeAlt)
                    ->url(fn (): string => route('home'))
                    ->sort(-1),
            ])
            ->pages([
                Dashboard::class,
                DeploymentModeSettings::class,
                BtnMerchantConfirmations::class,
                BtnProviderHistory::class,
                DeploymentModeHistory::class,
                DeploymentModePreflight::class,
                ApplicationLogs::class,
                PaymentFeeConfiguration::class,
                WalletReconciliation::class,
            ])
            ->discoverResources(in: app_path('Filament/Platform/Resources'), for: 'App\\Filament\\Platform\\Resources')
            ->discoverWidgets(in: app_path('Filament/Platform/Widgets'), for: 'App\\Filament\\Platform\\Widgets')
            ->navigationGroups([
                NavigationGroup::make('Kelola SSB')->icon(Heroicon::OutlinedBuildingOffice2),
                NavigationGroup::make('Langganan SaaS')->icon(Heroicon::OutlinedCube),
                NavigationGroup::make('Dompet & Transaksi')->icon(Heroicon::OutlinedWallet),
                NavigationGroup::make('Pengaturan Pembayaran')->icon(Heroicon::OutlinedAdjustmentsHorizontal),
                NavigationGroup::make('CMS')->icon(Heroicon::OutlinedMegaphone),
                NavigationGroup::make('Operasional Platform')->icon(Heroicon::OutlinedCog6Tooth),
            ])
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
                'primary' => [
                    50 => '#eef2f8',
                    100 => '#d4deec',
                    200 => '#a9bdd9',
                    300 => '#6e8fb8',
                    400 => '#3d6491',
                    500 => '#002454',
                    600 => '#001d45',
                    700 => '#001636',
                    800 => '#000f26',
                    900 => '#000a1a',
                    950 => '#000510',
                ],
            ]);
    }
}
