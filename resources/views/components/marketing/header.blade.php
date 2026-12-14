@php
    $isTenantPortal = request()->routeIs('tenant-portal.*');
    $platformOrigin = $isTenantPortal ? request()->getScheme() . '://' . config('tenancy.base_domain') : null;
    $platformRoute = function (string $routeName) use ($isTenantPortal, $platformOrigin): string {
        return $isTenantPortal ? $platformOrigin . route($routeName, [], false) : route($routeName);
    };
    $platformPath = function (string $path) use ($isTenantPortal, $platformOrigin): string {
        return $isTenantPortal ? $platformOrigin . '/' . ltrim($path, '/') : url($path);
    };
    $loginUrl = $platformPath('/app/login');
    $dashboardUrl = null;
    $webUser = auth('web')->user();
    $ltsUser = auth('lts')->user();
    $platformUser = auth('platform')->user();

    if ($webUser instanceof \App\Models\User && $webUser->canAccessPanel(\Filament\Facades\Filament::getPanel('ssb'))) {
        $dashboardUrl = $platformPath('/app');
    } elseif ($ltsUser instanceof \App\Models\LtsUser && $ltsUser->canAccessPanel(\Filament\Facades\Filament::getPanel('lts'))) {
        $dashboardUrl = $platformPath('/lts');
    } elseif ($platformUser instanceof \App\Models\PlatformUser && $platformUser->canAccessPanel(\Filament\Facades\Filament::getPanel('platform'))) {
        $dashboardUrl = $platformPath('/platform');
    }

    $hasDashboardSession = $dashboardUrl !== null;
    $authActionUrl = $dashboardUrl ?? $loginUrl;
    $authActionLabel = $hasDashboardSession ? 'Dashboard' : 'Masuk';
    $isHome = request()->routeIs('home');
    $homeUrl = $platformRoute('home');
    $links = [
        ['id' => 'beranda', 'href' => $isHome ? '#main-content' : $homeUrl . '#main-content', 'label' => 'Beranda', 'active' => false],
        ['id' => 'temukan-ssb', 'href' => $isHome ? '#temukan-ssb' : $homeUrl . '#temukan-ssb', 'label' => 'Temukan SSB', 'active' => false],
        ['id' => 'fitur', 'href' => $isHome ? '#fitur' : $homeUrl . '#fitur', 'label' => 'Fitur', 'active' => false],
    ];
    $links = array_merge($links, [
        ['id' => 'join-ssb', 'href' => $platformRoute('tenant-applications.create'), 'label' => 'Daftar SSB', 'active' => request()->routeIs('tenant-applications.*')],
        ['id' => 'competitions', 'href' => $platformRoute('public.competitions.index'), 'label' => 'Kompetisi', 'active' => request()->routeIs('public.competitions.*')],
        ['id' => 'matches', 'href' => $platformRoute('public.matches.index'), 'label' => 'Pertandingan', 'active' => request()->routeIs('public.matches.*')],
        ['id' => 'news', 'href' => $platformRoute('news.index'), 'label' => 'Berita', 'active' => request()->routeIs('news.*')],
    ]);
@endphp

<header
    x-data="{
        open: false,
        activeTab: '',
        scrollFrame: null,
        init() {
            if (document.querySelectorAll('[data-nav-section]').length === 0) {
                return
            }

            this.updateActiveTab()
            this.scrollListener = () => {
                if (this.scrollFrame !== null) {
                    cancelAnimationFrame(this.scrollFrame)
                }

                this.scrollFrame = requestAnimationFrame(() => this.updateActiveTab())
            }

            window.addEventListener('scroll', this.scrollListener, { passive: true })
            window.addEventListener('hashchange', this.scrollListener, { passive: true })
        },
        updateActiveTab() {
            const sections = Array.from(document.querySelectorAll('[data-nav-section]'))
            const activeSection = sections.reverse().find((section) => section.getBoundingClientRect().top <= 160)

            this.activeTab = activeSection?.dataset.navSection ?? 'beranda'
        }
    }"
    {{ $attributes->merge(['class' => 'pointer-events-none fixed inset-x-0 top-0 z-50 p-4 md:py-5 md:px-8']) }}
>
    {{-- Keeps the logo readable once the page scrolls under the header. --}}
    <div
        x-data="{ scrolled: false }"
        x-init="scrolled = window.scrollY > 8"
        @scroll.window.passive="scrolled = window.scrollY > 8"
        :class="scrolled ? 'opacity-100' : 'opacity-0'"
        class="absolute inset-0 -z-10 border-b border-slate-200/70 bg-white/90 opacity-0 shadow-sm backdrop-blur-md transition-opacity duration-300"
        aria-hidden="true"
    ></div>

    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4">
        {{-- Logo Brand --}}
        <div class="pointer-events-auto flex items-center">
            <a
                href="{{ $platformRoute('home') }}"
                class="inline-flex items-center transition-transform duration-200 hover:scale-[1.02]"
                aria-label="Liga Top Skor Beranda"
            >
                <img
                    src="{{ asset('images/landing/logo-lts.png') }}"
                    alt="Liga Top Skor"
                    class="h-10 w-auto object-contain md:h-12"
                >
            </a>
        </div>

        {{-- Desktop Navigation Capsule --}}
        <nav class="pointer-events-auto hidden md:block" aria-label="Navigasi utama">
            <div class="inline-flex items-center gap-1 rounded-full border border-slate-200/90 bg-white/95 p-1.5 shadow-[0_2px_12px_rgba(0,0,0,0.06)] backdrop-blur-md">
                <ul class="flex items-center gap-1">
                    @foreach ($links as $link)
                        <li>
                            <a
                                href="{{ $link['href'] }}"
                                @click="activeTab = '{{ $link['id'] }}'"
                                :class="activeTab === '{{ $link['id'] }}' || {{ $link['active'] ? 'true' : 'false' }}
                                    ? 'bg-[#293B91] text-white shadow-xs font-semibold'
                                    : 'text-[#172033] hover:text-[#293B91] hover:bg-slate-100/80 font-medium'"
                                class="inline-flex h-9 items-center justify-center rounded-full px-5 text-sm transition-all duration-200"
                            >
                                {{ $link['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </nav>

        {{-- Right CTA / Action Button --}}
        <div class="pointer-events-auto flex items-center gap-3">
            <a
                href="{{ $authActionUrl }}"
                @if (! $hasDashboardSession) rel="prefetch" @endif
                @class([
                    'hidden h-10 items-center justify-center gap-2 rounded-full px-6 text-sm font-semibold text-white shadow-md transition-all duration-200 hover:shadow-lg active:scale-95 md:inline-flex',
                    'bg-[#293B91] shadow-blue-900/15 hover:bg-[#1f2d70] hover:shadow-blue-900/20' => $hasDashboardSession,
                    'bg-[#C91D2E] px-7 shadow-red-900/15 hover:bg-[#a81524] hover:shadow-red-900/20' => ! $hasDashboardSession,
                ])
            >
                @if ($hasDashboardSession)
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                    </svg>
                @endif
                <span>{{ $authActionLabel }}</span>
            </a>

            {{-- Mobile Menu Trigger --}}
            <button
                type="button"
                class="inline-flex size-10 items-center justify-center rounded-full border border-slate-200 bg-white/95 text-[#172033] shadow-sm backdrop-blur-md md:hidden"
                @click="open = true"
                aria-label="Buka menu"
            >
                <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                </svg>
            </button>
        </div>
    </div>

    {{-- Mobile Drawer Navigation --}}
    <div
        x-show="open"
        x-cloak
        class="pointer-events-auto fixed inset-0 z-50 bg-[#172033]/40 backdrop-blur-xs md:hidden"
        @click.self="open = false"
    >
        <div class="absolute inset-y-0 right-0 flex w-72 flex-col bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <img
                    src="{{ asset('images/landing/logo-lts.png') }}"
                    alt="Liga Top Skor"
                    class="h-8 w-auto object-contain"
                >
                <button
                    type="button"
                    class="rounded-full p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-800"
                    @click="open = false"
                    aria-label="Tutup menu"
                >
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" />
                    </svg>
                </button>
            </div>

            <nav class="flex flex-col gap-1.5 p-4" aria-label="Menu seluler">
                @foreach ($links as $link)
                    <a
                        href="{{ $link['href'] }}"
                        @click="activeTab = '{{ $link['id'] }}'; open = false"
                        :class="activeTab === '{{ $link['id'] }}' || {{ $link['active'] ? 'true' : 'false' }}
                            ? 'bg-[#E8EEFF] text-[#293B91] font-semibold'
                            : 'text-[#172033] hover:bg-slate-100 font-medium'"
                        class="flex items-center rounded-xl px-4 py-2.5 text-sm transition-colors"
                    >
                        {{ $link['label'] }}
                    </a>
                @endforeach
            </nav>

            <div class="mt-auto border-t border-slate-100 p-4">
                <a
                    href="{{ $authActionUrl }}"
                    @if (! $hasDashboardSession) rel="prefetch" @endif
                    @class([
                        'flex h-11 w-full items-center justify-center gap-2 rounded-full text-sm font-semibold text-white shadow-md transition-all',
                        'bg-[#293B91] shadow-blue-900/15 hover:bg-[#1f2d70]' => $hasDashboardSession,
                        'bg-[#C91D2E] shadow-red-900/15 hover:bg-[#a81524]' => ! $hasDashboardSession,
                    ])
                >
                    <span>{{ $authActionLabel }}</span>
                </a>
            </div>
        </div>
    </div>
</header>
