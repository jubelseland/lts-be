<?php

namespace App\Providers\Filament;

use App\Filament\App\Pages\ListTeams;
use App\Filament\App\Pages\ScholarshipStudents;
use App\Filament\App\Pages\TenantProfile;
use App\Filament\Pages\Auth\SsbLogin;
use App\Filament\Pages\Dashboard;
use App\Http\Middleware\SetSingleTenant;
use App\Livewire\SsbDatabaseNotifications;
use App\Models\User;
use CharrafiMed\GlobalSearchModal\GlobalSearchModalPlugin;
use CharrafiMed\GlobalSearchModal\GlobalSearchResult;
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
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Arrayable;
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
            ->passwordReset()
            ->brandName('SIMS-SSB')
            ->viteTheme('resources/css/filament/ssb/theme.css')
            ->renderHook(
                PanelsRenderHook::HEAD_START,
                fn (): string => request()->routeIs('filament.ssb.auth.*')
                    ? ''
                    : '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" media="print" onload="this.media=\'all\'" referrerpolicy="no-referrer">',
            )
            ->darkMode(false)
            ->topbar(false)
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('18rem')
            ->collapsedSidebarWidth('4rem')
            ->brandLogo(fn (): View => view('filament.ssb.logo'))
            ->brandLogoHeight('2.5rem')
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->databaseNotifications(
                livewireComponent: SsbDatabaseNotifications::class,
                isLazy: false,
                position: DatabaseNotificationsPosition::Topbar,
            )
            ->databaseNotificationsPolling('15s')
            ->plugins([
                GlobalSearchModalPlugin::make()
                    ->searchUsing(function (string $query, GlobalSearchResults $results): GlobalSearchResults {
                        $navigationResults = $this->navigationSearchResults($query);

                        if ($navigationResults !== []) {
                            $results->category('Menu Sidebar', $navigationResults);
                        }

                        return $results;
                    }),
            ])
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => view('filament.ssb.page-toolbar')->render(),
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
                fn (): string => request()->routeIs('filament.ssb.auth.*')
                    ? ''
                    : Vite::withEntryPoints([
                        'resources/js/ssb-tour.js',
                        'resources/js/ssb-google-map-picker.js',
                        'resources/js/training-session-calendar.js',
                    ])->toHtml(),
            )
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
                NavigationGroup::make('Turnamen')
                    ->icon(Heroicon::OutlinedTrophy)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-turnamen']),
                NavigationGroup::make('Kesehatan')
                    ->icon(Heroicon::OutlinedHeart)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-kesehatan']),
                NavigationGroup::make('Rapor & Prestasi')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-rapor-prestasi']),
                NavigationGroup::make('Keuangan')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->extraSidebarAttributes(['id' => 'ssb-tour-keuangan']),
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
                ListTeams::class,
                ScholarshipStudents::class,
            ])
            ->discoverWidgets(in: app_path('Filament/App/Widgets'), for: 'App\\Filament\\App\\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                SetSingleTenant::class,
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
            ->spa()
            ->colors([
                'primary' => Color::hex('#293B91'),
                'secondary' => Color::hex('#C91D2E'),
            ]);
    }

    /** @return array<GlobalSearchResult> */
    private function navigationSearchResults(string $query): array
    {
        $results = [];
        $search = mb_strtolower(trim($query));

        foreach (filament()->getNavigation() as $group) {
            $this->appendNavigationSearchResults($group->getItems(), $group->getLabel() ?? 'Menu', $search, $results);
        }

        return $results;
    }

    /**
     * @param  array<NavigationItem> | Arrayable<int|string, NavigationItem>  $items
     * @param  array<GlobalSearchResult>  $results
     */
    private function appendNavigationSearchResults(array | Arrayable $items, string $groupName, string $search, array &$results): void
    {
        foreach (is_array($items) ? $items : $items->toArray() as $item) {
            if (! $item instanceof NavigationItem) {
                continue;
            }

            $label = $item->getLabel();
            $url = $item->getUrl();
            $searchableText = mb_strtolower($label . ' ' . $groupName);

            if ($url !== null && $url !== '' && str_contains($searchableText, $search)) {
                $results[] = new GlobalSearchResult(
                    title: $label,
                    url: $url,
                    details: ['Modul' => $groupName],
                );
            }

            $childItems = $item->getChildItems();
            if (filled($childItems)) {
                $this->appendNavigationSearchResults($childItems, $groupName, $search, $results);
            }
        }
    }

    private function sidebarAccountFooterView(): string
    {
        $authenticated = auth()->user();
        $user = $authenticated instanceof User ? $authenticated : null;

        $displayName = $user?->student?->name ?? $user?->employee?->full_name ?? $user?->email ?? '';
        $nameParts = preg_split('/\s+/', trim($displayName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = collect($nameParts)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->take(2)
            ->implode('');

        return view('filament.ssb.sidebar-account-footer', [
            'user' => $user,
            'roleName' => $user instanceof User ? $user->roles()->value('roles.name') : null,
            'mascotUrl' => null,
            'avatarUrl' => null,
            'initials' => $initials,
        ])->render();
    }
}
