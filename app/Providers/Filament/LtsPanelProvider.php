<?php

namespace App\Providers\Filament;

use App\Filament\Lts\Pages\CompetitionBracket;
use App\Filament\Lts\Pages\CompetitionLeague;
use App\Filament\Lts\Pages\CompetitionStandings;
use App\Filament\Lts\Pages\CompetitionStatistics;
use App\Filament\Lts\Pages\FriendlyMatches;
use App\Filament\Lts\Pages\Overview;
use App\Filament\Lts\Resources\Cms\Banners\BannerResource;
use App\Filament\Lts\Resources\Cms\EcosystemPartners\EcosystemPartnerResource;
use App\Filament\Lts\Resources\Cms\FeaturedSsbs\FeaturedSsbResource;
use App\Filament\Lts\Resources\Cms\NewsArticles\NewsArticleResource;
use App\Filament\Lts\Resources\Cms\NewsCategories\NewsCategoryResource;
use App\Filament\Lts\Resources\Cms\Pages\PageResource;
use App\Filament\Lts\Resources\CompetitionAgeGroups\CompetitionAgeGroupResource;
use App\Filament\Lts\Resources\Competitions\CompetitionResource;
use App\Filament\Lts\Resources\Competitions\Groups\CompetitionGroupResource;
use App\Filament\Lts\Resources\Competitions\Qris\CompetitionQrisResource;
use App\Filament\Lts\Resources\CompetitionTemplates\CompetitionTemplateResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\CompetitionEntryResource;
use App\Filament\Lts\Resources\Entries\CompetitionEntries\Pages\ListCompetitionEntries;
use App\Filament\Lts\Resources\Finance\Expenses\CompetitionExpenses\CompetitionExpenseResource;
use App\Filament\Lts\Resources\Finance\Invoices\CompetitionInvoices\CompetitionInvoiceResource;
use App\Filament\Lts\Resources\Matches\CompetitionMatches\CompetitionMatchResource;
use App\Filament\Lts\Resources\Regions\LtsRegionResource;
use App\Filament\Lts\Resources\Roles\LtsRoleResource;
use App\Filament\Lts\Resources\Rosters\CompetitionRosterResource;
use App\Filament\Lts\Resources\Rosters\Pages\ListCompetitionRosters;
use App\Filament\Lts\Resources\TenantApplications\TenantApplicationResource;
use App\Filament\Lts\Resources\Tenants\TenantResource;
use App\Filament\Lts\Resources\Users\LtsUserResource;
use App\Filament\Lts\Resources\Venues\VenueResource;
use App\Filament\Lts\Resources\Zones\LtsZoneResource;
use App\Livewire\LtsDatabaseNotifications;
use App\Models\LtsUser;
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
use Filament\Support\Facades\FilamentView;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\View\TablesRenderHook;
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
use Livewire\Livewire;

class LtsPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        FilamentView::registerRenderHook(
            TablesRenderHook::TOOLBAR_BEFORE,
            function (): string {
                $livewire = Livewire::current();

                if (! $livewire instanceof ListCompetitionRosters && ! $livewire instanceof ListCompetitionEntries) {
                    return '';
                }

                return view('filament.lts.components.table-summary-widgets', [
                    'widgets' => $livewire->getTableSummaryWidgets(),
                    'data' => $livewire->getWidgetData(),
                ])->render();
            },
        );
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('lts')
            ->path('lts')
            ->authGuard('lts')
            ->brandName('Liga Top Skor')
            ->brandLogo(fn (): View => view('filament.ssb.logo'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('favicon.ico'))
            ->darkMode(false)
            ->viteTheme('resources/css/filament/lts/theme.css')
            ->topbar(false)
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('18rem')
            ->collapsedSidebarWidth('4rem')
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->databaseNotifications(
                livewireComponent: LtsDatabaseNotifications::class,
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
                function (): string {
                    $user = auth('lts')->user();

                    if (! $user instanceof LtsUser || ! $user->is_active || ! $user->hasRole('superadmin')) {
                        return '';
                    }

                    return view('filament.lts.sidebar-tenant-switcher')->render();
                },
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_LOGO_BEFORE,
                fn (): string => view('filament.ssb.sidebar-collapse-toggle')->render(),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => Vite::withEntryPoints(['resources/js/lts-tenant-switcher.js', 'resources/js/filament-firebase-messaging.js'])->toHtml(),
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
                Overview::class,
                CompetitionStandings::class,
                CompetitionStatistics::class,
                CompetitionBracket::class,
                CompetitionLeague::class,
                FriendlyMatches::class,
            ])
            ->resources([
                LtsUserResource::class,
                LtsRoleResource::class,
                LtsRegionResource::class,
                LtsZoneResource::class,
                CompetitionResource::class,
                CompetitionAgeGroupResource::class,
                CompetitionTemplateResource::class,
                CompetitionGroupResource::class,
                CompetitionQrisResource::class,
                CompetitionEntryResource::class,
                CompetitionInvoiceResource::class,
                CompetitionExpenseResource::class,
                CompetitionRosterResource::class,
                CompetitionMatchResource::class,
                VenueResource::class,
                NewsCategoryResource::class,
                NewsArticleResource::class,
                BannerResource::class,
                PageResource::class,
                EcosystemPartnerResource::class,
                FeaturedSsbResource::class,
                TenantResource::class,
                TenantApplicationResource::class,
            ])
            ->navigationGroups([
                NavigationGroup::make('Klub & Pemain')->icon(Heroicon::OutlinedUserGroup),
                NavigationGroup::make('Master Data Kompetisi')->icon(Heroicon::OutlinedRectangleStack),
                NavigationGroup::make('Kompetisi')->icon(Heroicon::OutlinedTrophy),
                NavigationGroup::make('Keuangan Kompetisi')->icon(Heroicon::OutlinedBanknotes),
                NavigationGroup::make('Wilayah LTS')->icon(Heroicon::OutlinedRectangleGroup),
                NavigationGroup::make('CMS')->icon(Heroicon::OutlinedMegaphone),
                NavigationGroup::make('Pengguna & Akses')->icon(Heroicon::OutlinedKey),
                NavigationGroup::make('Kelola SSB')->icon(Heroicon::OutlinedBuildingOffice2),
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
