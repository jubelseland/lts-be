<?php

namespace App\Providers\Filament;

use App\Enums\SubscriptionState;
use App\Filament\App\Pages\ScholarshipStudents;
use App\Filament\App\Pages\Subscription;
use App\Filament\App\Pages\TenantProfile;
use App\Filament\Pages\Auth\SsbLogin;
use App\Filament\Pages\Auth\SsbRequestPasswordReset;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\EnsureLtsTenantImpersonation;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\RecordLtsTenantActions;
use App\Http\Middleware\SetSingleTenant;
use App\Livewire\SsbDatabaseNotifications;
use App\Services\LtsTenantImpersonationService;
use App\Services\SubscriptionAccess;
use App\Support\FilamentPanelChrome;
use App\Support\PanelNavigationSearch;
use App\Support\SsbAvatarProvider;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use CharrafiMed\GlobalSearchModal\GlobalSearchResults;
use Filament\Enums\DatabaseNotificationsPosition;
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

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        Vite::usePreloadTagAttributes(static function (?string $source, string $url): array | false {
            $path = parse_url($url, PHP_URL_PATH) ?: $source;

            return is_string($path) && str_ends_with($path, '.css') ? false : [];
        });

        return $panel
            ->id('ssb')
            ->path('app')
            ->login(SsbLogin::class)
            ->passwordReset(SsbRequestPasswordReset::class)
            ->brandName('SIMS-SSB')
            ->favicon(asset('favicon.ico'))
            ->font(null, null, null, [])
            ->viteTheme('resources/css/filament/ssb/theme.css')
            ->renderHook(PanelsRenderHook::HEAD_START, fn (): View => view('filament.ssb.clipboard-fallback'))
            ->darkMode(false)
            ->defaultAvatarProvider(SsbAvatarProvider::class)
            ->topbar(false)
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('18rem')
            ->collapsedSidebarWidth('4rem')
            ->brandLogo(fn (): View => view('filament.ssb.logo'))
            ->brandLogoHeight('2.5rem')
            ->globalSearch(false)
            ->databaseNotifications(
                livewireComponent: SsbDatabaseNotifications::class,
                isLazy: false,
                position: DatabaseNotificationsPosition::Topbar,
            )
            ->databaseNotificationsPolling('15s')
            ->plugins([
                GlobalSearchModalPlugin::make()
                    ->searchUsing(fn (string $query, GlobalSearchResults $results): GlobalSearchResults => app(PanelNavigationSearch::class)->search($query, $results)),
            ])
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => view('filament.ssb.page-toolbar')->render(),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => view('filament.ssb.tenant-impersonation-banner', [
                    'impersonation' => session(LtsTenantImpersonationService::SESSION_KEY),
                    'operator' => LtsTenantImpersonationService::operator(session(LtsTenantImpersonationService::SESSION_KEY)),
                ])->render(),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (array $scopes): string => $this->subscriptionBannerView(in_array(Subscription::class, $scopes, true)),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_LOGO_BEFORE,
                fn (): string => view('filament.ssb.sidebar-collapse-toggle')->render(),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_AFTER,
                fn (): string => $this->sidebarAccountFooterView(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => Vite::withEntryPoints([
                    'resources/js/ssb-tour.js',
                    'resources/js/filament-firebase-messaging.js',
                ])->toHtml(),
            )
            ->navigationItems([
                NavigationItem::make('Beranda')
                    ->group('Data Master')
                    ->icon(Heroicon::OutlinedHome)
                    ->url(fn (): string => route('home'))
                    ->sort(-2),
            ])
            ->navigationGroups([
                NavigationGroup::make('Data Master')
                    ->icon(Heroicon::OutlinedRectangleGroup)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-data-master']),
                NavigationGroup::make('Personel')
                    ->icon(Heroicon::OutlinedBriefcase)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-personel']),
                NavigationGroup::make('Siswa')
                    ->icon(Heroicon::OutlinedUserGroup)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-siswa']),
                NavigationGroup::make('Latihan')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-latihan']),
                NavigationGroup::make('Kompetisi')
                    ->icon(Heroicon::OutlinedTrophy)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-kompetisi']),
                NavigationGroup::make('Rapor & Prestasi')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-rapor-prestasi']),
                NavigationGroup::make('Keuangan')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-keuangan']),
                NavigationGroup::make('Dompet Digital')
                    ->icon(Heroicon::OutlinedWallet)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-dompet-digital']),
                NavigationGroup::make('Toko Merchandise')
                    ->icon(Heroicon::OutlinedShoppingBag)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-toko-merchandise']),
                NavigationGroup::make('Manajemen Konten')
                    ->icon(Heroicon::OutlinedMegaphone)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-manajemen-konten']),
                NavigationGroup::make('Akun & Akses')
                    ->icon(Heroicon::OutlinedKey)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-akun-akses']),
            ])
            ->tenantSwitcher(false)
            ->tenantMenu(false)
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\\Filament\\App\\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\\Filament\\App\\Pages')
            ->pages([
                Dashboard::class,
                TenantProfile::class,
                ScholarshipStudents::class,
            ])
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\\Filament\\App\\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                EnsureLtsTenantImpersonation::class,
                RecordLtsTenantActions::class,
                SetSingleTenant::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->persistentMiddleware([
                EnsureLtsTenantImpersonation::class,
                SetSingleTenant::class,
                EnsureSubscriptionActive::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                EnsureSubscriptionActive::class,
            ])
            ->spa()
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

    /** The admin's own plan page already says all of this, so only other staff see the banner there. */
    private function subscriptionBannerView(bool $onPlanPage): string
    {
        $user = auth('web')->user();

        if ($user?->tenant === null || ($onPlanPage && $user->hasRole('admin'))) {
            return '';
        }

        $access = app(SubscriptionAccess::class);
        $state = $access->state($user->tenant);

        if (! in_array($state, [SubscriptionState::Expiring, SubscriptionState::Grace, SubscriptionState::Locked], true)) {
            return '';
        }

        return view('filament.ssb.subscription-banner', [
            'state' => $state,
            'daysLeft' => $access->daysLeft($user->tenant),
            'activeUntil' => $user->tenant->subscription?->active_until,
            'isTrial' => $user->tenant->subscription?->trial_ends_on !== null,
            'isAdmin' => $user->hasRole('admin'),
        ])->render();
    }

    private function sidebarAccountFooterView(): string
    {
        return app(FilamentPanelChrome::class)->sidebarAccountFooter();
    }
}
