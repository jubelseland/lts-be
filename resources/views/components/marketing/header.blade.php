@php
    $isLoggedIn = auth()->check() || auth('platform')->check();
    $dashboardUrl = auth('platform')->check() ? url('/platform') : url('/app');
    $ctaUrl = $isLoggedIn ? $dashboardUrl : url('/app/login');
    $ctaLabel = $isLoggedIn ? 'Masuk ke Dashboard' : 'Masuk';
    $isHome = request()->routeIs('home');
    $prefix = $isHome ? '' : route('home');
    $links = [
        ['id' => 'fitur', 'href' => $prefix . '#fitur', 'label' => 'Fitur', 'active' => true],
        ['id' => 'temukan-ssb', 'href' => $prefix . '#temukan-ssb', 'label' => 'Temukan SSB', 'active' => false],
        ['id' => 'turnamen', 'href' => $prefix . '#turnamen', 'label' => 'Turnamen', 'active' => false],
        ['id' => 'news', 'href' => $prefix . '#news', 'label' => 'News', 'active' => false],
    ];
@endphp

<header
    x-data="{ 
        open: false,
        activeTab: '',
        init() {
            const sectionIds = ['temukan-ssb', 'fitur', 'turnamen', 'news'];
            const observer = new IntersectionObserver((entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        this.activeTab = entry.target.id;
                    }
                }
            }, {
                rootMargin: '-80px 0px -60% 0px',
                threshold: 0.05
            });

            sectionIds.forEach(id => {
                const el = document.getElementById(id);
                if (el) observer.observe(el);
            });

            window.addEventListener('scroll', () => {
                if (window.pageYOffset < 180) {
                    this.activeTab = '';
                }
            }, { passive: true });
        }
    }"
    {{ $attributes->merge(['class' => 'pointer-events-none fixed inset-x-0 top-0 z-50 p-4 md:py-5 md:px-8']) }}
>
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4">
        {{-- Logo Brand --}}
        <div class="pointer-events-auto flex items-center">
            <a
                href="{{ route('home') }}"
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
                                :class="activeTab === '{{ $link['id'] }}' 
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
                href="{{ $ctaUrl }}"
                rel="prefetch"
                class="hidden h-10 items-center justify-center rounded-full bg-[#C91D2E] px-7 text-sm font-semibold text-white shadow-md shadow-red-900/15 transition-all duration-200 hover:bg-[#a81524] hover:shadow-lg hover:shadow-red-900/20 active:scale-95 md:inline-flex"
            >
                {{ $ctaLabel }}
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
                        :class="activeTab === '{{ $link['id'] }}'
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
                    href="{{ $ctaUrl }}"
                    rel="prefetch"
                    class="flex h-11 w-full items-center justify-center rounded-full bg-[#C91D2E] text-sm font-semibold text-white shadow-md shadow-red-900/15 transition-all hover:bg-[#a81524]"
                >
                    {{ $ctaLabel }}
                </a>
            </div>
        </div>
    </div>
</header>
