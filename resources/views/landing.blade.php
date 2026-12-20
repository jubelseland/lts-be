@extends('layouts.marketing')

@section('page_preloads')
    @if ($banners->isEmpty())
        <link rel="preload" href="{{ asset('images/lts/bg.webp') }}" as="image" fetchpriority="high">
        <link rel="preload" href="{{ asset('images/lts/lts-player.webp') }}" as="image">
    @endif
@endsection

@section('content')
    <x-marketing.header />

    <main id="main-content">
        {{-- Banner Slide Home (Paling Awal / Paling Atas) --}}
        @if ($banners->isNotEmpty())
            <section class="relative w-full overflow-hidden bg-white pt-24 md:pt-28 pb-4 sm:pb-6">
                <div class="mx-auto w-full max-w-7xl px-4 sm:px-6 md:px-8">
                    <x-marketing.banner-slider :banners="$banners" />
                </div>
            </section>
        @endif

        {{-- Hero Section (Setelah Banner) --}}
        <section @class(['landing-reveal is-visible relative overflow-hidden bg-white pb-6 sm:pb-8 md:pb-10', 'pt-4 sm:pt-6 md:pt-8' => $banners->isNotEmpty(), 'pt-24 md:pt-28' => $banners->isEmpty()]) data-landing-reveal>
            <x-marketing.hero-sky />
            <x-marketing.splash-cursor />

            <div class="relative z-10 mx-auto w-full max-w-7xl px-4 sm:px-6 md:px-8">
                <div class="flex max-w-3xl flex-col items-start text-left">
                    <h1 class="text-4xl leading-[1.08] font-bold tracking-tight text-[#172033] md:text-6xl lg:text-7xl">
                        Platform Digital
                        <span class="mt-1 block whitespace-nowrap bg-gradient-to-r from-[#293B91] via-[#6B2C5C] to-[#C91D2E] bg-clip-text text-transparent">
                            Football Community
                        </span>
                    </h1>

                    <p class="mt-6 max-w-2xl text-lg font-semibold text-[#1e293b] md:text-2xl leading-relaxed">
                        Modernisasi akademi, pantau perkembangan pemain, dan daftar kompetisi bergengsi secara terpadu.
                    </p>

                    {{-- Action & Animated Stats --}}
                    <div class="mt-8 md:mt-10 flex flex-wrap items-center gap-6 sm:gap-8">
                        {{-- Button Daftar --}}
                        <a
                            href="{{ url('/app/login') }}"
                            class="group inline-flex h-12 md:h-13 items-center justify-center gap-2.5 rounded-full bg-gradient-to-r from-[#C91D2E] to-[#A31624] px-8 text-base font-bold text-white shadow-lg shadow-red-900/25 transition-all duration-200 hover:scale-105 hover:shadow-xl hover:shadow-red-900/35 active:scale-95"
                        >
                            <span>Daftar Sekarang</span>
                            <svg class="size-4.5 transition-transform duration-200 group-hover:translate-x-1" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10.293 3.293a1 1 0 011.414 0l6 6a1 1 0 010 1.414l-6 6a1 1 0 01-1.414-1.414L14.586 11H3a1 1 0 110-2h11.586l-4.293-4.293a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>
                        </a>

                        {{-- Stats Dividers & Counters --}}
                        <div class="flex items-center gap-6 sm:gap-8 sm:border-l sm:border-slate-300/80 sm:pl-8">
                            {{-- Stat 1: Siswa Terdaftar --}}
                            <div
                                x-data="{
                                    count: 0,
                                    target: {{ $studentCount ?? 2500 }},
                                    init() {
                                        let start = performance.now();
                                        let step = (now) => {
                                            let p = Math.min((now - start) / 1800, 1);
                                            let ease = 1 - Math.pow(1 - p, 3);
                                            this.count = Math.floor(ease * this.target);
                                            if (p < 1) requestAnimationFrame(step);
                                        };
                                        requestAnimationFrame(step);
                                    }
                                }"
                                class="flex flex-col"
                            >
                                <span class="font-extrabold text-2xl md:text-3xl text-[#172033] tracking-tight">
                                    <span x-text="count.toLocaleString('id-ID')">{{ number_format($studentCount ?? 2500, 0, ',', '.') }}</span>+
                                </span>
                                <span class="text-xs md:text-sm font-semibold text-[#64748B]">Siswa Terdaftar</span>
                            </div>

                            <div class="h-8 w-px bg-slate-300/80"></div>

                            {{-- Stat 2: SSB & Akademi --}}
                            <div
                                x-data="{
                                    count: 0,
                                    target: {{ $academyCount ?? 150 }},
                                    init() {
                                        let start = performance.now();
                                        let step = (now) => {
                                            let p = Math.min((now - start) / 1800, 1);
                                            let ease = 1 - Math.pow(1 - p, 3);
                                            this.count = Math.floor(ease * this.target);
                                            if (p < 1) requestAnimationFrame(step);
                                        };
                                        requestAnimationFrame(step);
                                    }
                                }"
                                class="flex flex-col"
                            >
                                <span class="font-extrabold text-2xl md:text-3xl text-[#293B91] tracking-tight">
                                    <span x-text="count.toLocaleString('id-ID')">{{ number_format($academyCount ?? 150, 0, ',', '.') }}</span>+
                                </span>
                                <span class="text-xs md:text-sm font-semibold text-[#64748B]">SSB & Akademi</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="relative z-10 pt-10 sm:pt-16 md:pt-24 pb-2 sm:pb-3 md:pb-4" aria-label="Mitra visual">
                <p class="px-6 text-center text-xl font-bold text-mute">Dirancang untuk ekosistem sepak bola Indonesia</p>
                @if ($ecosystemPartners->isNotEmpty())
                    <div class="landing-logo-mask relative mt-8 flex w-full overflow-hidden select-none">
                        @foreach ([false, true] as $isDecorativeCopy)
                            <div class="landing-logo-marquee flex shrink-0 items-center" @if ($isDecorativeCopy) aria-hidden="true" @endif>
                                @foreach ($ecosystemPartners->concat($ecosystemPartners) as $partner)
                                    <div class="mx-7 md:mx-10 flex shrink-0 items-center gap-2.5 opacity-80">
                                        <img src="{{ $partner->getFirstMediaUrl('logo') }}" alt=""
                                            class="h-8 w-auto object-contain md:h-9">
                                        <span class="text-lg font-semibold tracking-tight text-ink/70">{{ $partner->name }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

        {{-- DIREKTORI RESMI TEMUKAN SSB --}}
        <section
            id="temukan-ssb"
            class="landing-reveal relative scroll-mt-0 overflow-hidden bg-[#F8FAFC]/80 pt-24 pb-16 md:pt-28 md:pb-24"
            data-landing-reveal
            data-nav-section="temukan-ssb"
            x-data="{
                search: '',
                selectedCity: '',
                selectedCityCode: '',
                cityDropdownOpen: false,
                citySearchQuery: '',
                cities: {{ json_encode($cities ?? []) }},
                ssbList: {{ json_encode($ssbList ?? []) }},
                limit: {{ (int) ($ssbLimit ?? 9) }},
                normalizeCityName(value) {
                    return String(value || '')
                        .toLowerCase()
                        .trim()
                        .replace(/^(kota\s+administrasi|kota\s+adm\.?|kota|kabupaten|kab\.?)\s+/i, '')
                        .replace(/\s+/g, ' ');
                },
                get filteredCities() {
                    const q = this.citySearchQuery.toLowerCase().trim();
                    if (!q) return this.cities;
                    return this.cities.filter(c => String(c.name || '').toLowerCase().includes(q));
                },
                get filteredList() {
                    const q = this.search.toLowerCase().trim();
                    const city = this.selectedCity;
                    const cityCode = this.selectedCityCode;
                    return this.ssbList.filter(item => {
                        const matchQuery = !q || 
                            item.name.toLowerCase().includes(q) || 
                            item.city.toLowerCase().includes(q) || 
                            item.province.toLowerCase().includes(q) || 
                            (item.homebase && item.homebase.toLowerCase().includes(q)) ||
                            (item.head_coach && item.head_coach.toLowerCase().includes(q)) ||
                            item.ku.toLowerCase().includes(q) ||
                            item.tagline.toLowerCase().includes(q) || 
                            item.description.toLowerCase().includes(q) ||
                            (item.features && item.features.some(f => f.toLowerCase().includes(q)));

                        let matchCity = true;
                        if (city || cityCode) {
                            if (cityCode && item.regency_code) {
                                matchCity = item.regency_code === cityCode;
                            } else {
                                const itemCityRaw = String(item.city || '').toLowerCase().trim();
                                const selectedRaw = String(city || '').toLowerCase().trim();
                                matchCity = itemCityRaw === selectedRaw
                                    || this.normalizeCityName(item.city) === this.normalizeCityName(city);
                            }
                        }

                        return matchQuery && matchCity;
                    });
                },
                get visibleList() {
                    const hasActiveFilter = this.search.trim().length > 0 || this.selectedCity !== '' || this.selectedCityCode !== '';

                    if (hasActiveFilter) {
                        return this.filteredList;
                    }

                    const featured = this.ssbList.filter(item => item.is_featured);

                    return (featured.length > 0 ? featured : this.ssbList).slice(0, this.limit);
                },
                selectCity(cityName, cityCode = '') {
                    this.selectedCity = cityName;
                    this.selectedCityCode = cityCode;
                    this.cityDropdownOpen = false;
                    this.citySearchQuery = '';
                },
                selectQuickCity(cityName) {
                    if (this.selectedCity === cityName && !this.selectedCityCode) {
                        this.selectCity('', '');
                        return;
                    }

                    this.selectCity(cityName, '');
                },
                isCityOptionSelected(cityOption) {
                    if (this.selectedCityCode && cityOption.code) {
                        return this.selectedCityCode === cityOption.code;
                    }

                    return this.selectedCity === cityOption.name;
                },
                resetFilter() {
                    this.search = '';
                    this.selectedCity = '';
                    this.selectedCityCode = '';
                    this.citySearchQuery = '';
                    this.cityDropdownOpen = false;
                }
            }"
        >
            {{-- FULL-WIDTH Sky and Clouds Animation Banner across Section Header --}}
            <x-marketing.headline-clouds variant="light" class="pointer-events-none absolute top-0 inset-x-0 h-[480px] sm:h-[540px] md:h-[580px] z-0" />

            <div class="relative z-10 mx-auto flex w-full max-w-6xl flex-col gap-10 px-4 sm:px-6">
                {{-- Section Header --}}
                <div class="relative text-center max-w-3xl mx-auto py-2" data-headline-reveal>
                    <div class="relative z-10">
                        {{-- Eyebrow Badge --}}
                        <div class="reveal-badge inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-[#293B91]/10 via-[#293B91]/5 to-[#C91D2E]/10 px-4 py-1.5 border border-[#293B91]/15 mb-4 shadow-2xs">
                            <svg class="size-3.5 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                            </svg>
                            <span class="text-xs font-extrabold uppercase tracking-widest bg-gradient-to-r from-[#293B91] to-[#C91D2E] bg-clip-text text-transparent">
                                Direktori Resmi SSB
                            </span>
                        </div>

                        {{-- Headline 1 & 2 --}}
                        <h2 class="reveal-title text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-[#172033] leading-[1.15]">
                            <span class="headline-line block overflow-hidden">
                                <span class="headline-line-inner block">TEMUKAN SSB TERBAIK</span>
                            </span>
                            <span class="headline-line block overflow-hidden mt-1">
                                <span class="headline-line-inner block bg-gradient-to-r from-[#293B91] via-[#6B2C5C] to-[#C91D2E] bg-clip-text text-transparent headline-gradient-shimmer">
                                    DI KOTAMU
                                </span>
                            </span>
                        </h2>

                        {{-- Subheadline --}}
                        <p class="reveal-subtitle mt-5 text-base sm:text-lg text-slate-600 leading-relaxed font-medium">
                            Pilih sekolah sepak bola berlisensi resmi dengan sistem penilaian rapor digital, pantau jadwal latihan, dan daftarkan anak Anda dengan transparan.
                        </p>

                        {{-- Live Count Indicator Badge --}}
                        <div class="reveal-subtitle mt-5 inline-flex items-center gap-2 rounded-full border border-slate-200/90 bg-white px-4 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs">
                            <span class="size-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            <span x-show="!search.trim() && !selectedCity">Menampilkan <strong class="text-[#293B91]" x-text="visibleList.length"></strong> dari <span x-text="ssbList.length"></span> SSB Terdaftar</span>
                            <span x-show="search.trim() || selectedCity">Menampilkan <strong class="text-[#293B91]" x-text="filteredList.length"></strong> SSB sesuai pencarian</span>
                        </div>
                    </div>
                </div>

                {{-- Unified Modern Search & Filter Capsule --}}
                <div class="reveal-content relative z-20 mx-auto w-full max-w-4xl">
                    <div class="relative flex flex-col md:flex-row items-stretch md:items-center rounded-2xl md:rounded-full bg-white p-2 shadow-lg shadow-slate-200/60 border border-slate-200/90 transition-all focus-within:border-[#293B91]/50 focus-within:ring-4 focus-within:ring-[#293B91]/10">
                        
                        {{-- 1. Input Pencarian --}}
                        <div class="relative flex flex-1 items-center min-w-0">
                            <div class="pointer-events-none pl-3.5 pr-2.5 flex items-center text-slate-400">
                                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                </svg>
                            </div>
                            <input
                                type="text"
                                x-model="search"
                                placeholder="Cari nama SSB, kurikulum, KU 8-16..."
                                class="w-full bg-transparent py-2.5 pr-8 text-sm font-medium text-slate-800 placeholder:text-slate-400 focus:outline-none"
                            >
                            {{-- Clear Search Text Button --}}
                            <button
                                type="button"
                                x-show="search.length > 0"
                                @click="search = ''"
                                class="absolute right-2 p-1 text-slate-400 hover:text-slate-600 hover:bg-slate-100 rounded-full transition-colors cursor-pointer"
                                style="display: none;"
                                title="Hapus pencarian"
                            >
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        {{-- Vertical Divider (Desktop) --}}
                        <div class="hidden md:block h-7 w-px bg-slate-200 shrink-0 my-auto mx-1"></div>

                        {{-- 2. Dropdown Filter Wilayah / Kota --}}
                        <div class="relative shrink-0 mt-1 md:mt-0" @click.away="cityDropdownOpen = false">
                            <button
                                type="button"
                                @click="cityDropdownOpen = !cityDropdownOpen; if(cityDropdownOpen) $nextTick(() => $refs.cityFilterInput?.focus())"
                                class="w-full md:w-auto flex h-11 items-center justify-between gap-3 rounded-xl md:rounded-full px-4 text-xs md:text-sm font-semibold transition-colors border border-slate-200/80 md:border-none cursor-pointer select-none"
                                :class="selectedCity ? 'bg-[#293B91]/10 text-[#293B91] hover:bg-[#293B91]/15' : 'bg-slate-50 md:bg-transparent text-slate-700 hover:bg-slate-100/80'"
                            >
                                <div class="flex items-center gap-2 truncate">
                                    <svg class="size-4 text-[#C91D2E] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                    </svg>
                                    <span class="truncate max-w-[140px] md:max-w-[180px]" x-text="selectedCity ? selectedCity : 'Pilih Kota'"></span>
                                </div>
                                <svg class="size-4 text-slate-400 shrink-0 transition-transform duration-200" :class="{ 'rotate-180': cityDropdownOpen }" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </button>

                            {{-- Dropdown Popover List --}}
                            <div
                                x-show="cityDropdownOpen"
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 translate-y-1 scale-95"
                                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                x-transition:leave="transition ease-in duration-100"
                                x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                                x-transition:leave-end="opacity-0 translate-y-1 scale-95"
                                class="absolute left-0 md:left-auto md:right-0 top-full mt-2 w-full md:w-68 rounded-2xl bg-white shadow-2xl border border-slate-200/80 p-2 z-50 ring-1 ring-black/5"
                                style="display: none;"
                            >
                                {{-- Mini Search Bar inside Dropdown --}}
                                <div class="relative pb-2 border-b border-slate-100">
                                    <div class="pointer-events-none absolute left-2.5 top-2 flex items-center text-slate-400">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                                        </svg>
                                    </div>
                                    <input
                                        type="text"
                                        x-ref="cityFilterInput"
                                        x-model="citySearchQuery"
                                        placeholder="Cari nama kota..."
                                        class="w-full rounded-lg bg-slate-50 py-1.5 pl-8 pr-2.5 text-xs text-slate-800 placeholder:text-slate-400 border border-slate-200/80 focus:border-[#293B91] focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#293B91]"
                                    >
                                </div>

                                {{-- City Options List --}}
                                <div class="max-h-52 overflow-y-auto pt-1.5 space-y-0.5">
                                    <button
                                        type="button"
                                        @click="selectCity('', '')"
                                        class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-xs font-semibold transition-colors cursor-pointer"
                                        :class="selectedCity === '' ? 'bg-[#293B91]/10 text-[#293B91]' : 'text-slate-700 hover:bg-slate-50'"
                                    >
                                        <span>Semua Kota</span>
                                        <svg x-show="selectedCity === ''" class="size-4 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                    </button>

                                    <template x-for="cityOption in filteredCities" :key="cityOption.code || cityOption.name">
                                        <button
                                            type="button"
                                            @click="selectCity(cityOption.name, cityOption.code || '')"
                                            class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-xs font-medium transition-colors cursor-pointer"
                                            :class="isCityOptionSelected(cityOption) ? 'bg-[#293B91]/10 text-[#293B91] font-bold' : 'text-slate-700 hover:bg-slate-50'"
                                        >
                                            <span x-text="cityOption.name"></span>
                                            <svg x-show="isCityOptionSelected(cityOption)" class="size-4 shrink-0 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                            </svg>
                                        </button>
                                    </template>

                                    <div x-show="filteredCities.length === 0" class="py-3 text-center text-xs text-slate-400">
                                        Kota tidak ditemukan
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- 3. Reset Button (When Filter Active) --}}
                        <div class="flex items-center gap-1.5 mt-1 md:mt-0 shrink-0">
                            <button
                                type="button"
                                x-show="search || selectedCity"
                                @click="resetFilter()"
                                class="w-full md:w-auto flex h-11 items-center justify-center gap-1.5 rounded-xl md:rounded-full px-3.5 text-xs font-bold text-slate-600 hover:text-[#C91D2E] hover:bg-red-50 transition-colors cursor-pointer"
                                style="display: none;"
                                title="Reset filter"
                            >
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                                </svg>
                                <span>Reset</span>
                            </button>
                        </div>
                    </div>

                    {{-- Quick City Chips --}}
                    <div class="mt-3.5 flex items-center gap-2 overflow-x-auto pb-1 text-xs font-medium text-slate-600 no-scrollbar">
                        <span class="text-slate-400 shrink-0 hidden sm:inline text-xs font-semibold">Pilihan Cepat:</span>
                        <button
                            type="button"
                            @click="selectCity('', '')"
                            class="shrink-0 rounded-full px-3.5 py-1.5 transition-all cursor-pointer font-medium"
                            :class="selectedCity === '' ? 'bg-[#293B91] text-white font-bold shadow-xs' : 'bg-white border border-slate-200/80 text-slate-600 hover:border-slate-300 hover:bg-slate-50'"
                        >
                            Semua
                        </button>
                        @foreach (['Jakarta Selatan', 'Tangerang Selatan', 'Jakarta Timur', 'Kota Banjarmasin', 'Kota Bandung'] as $quickCity)
                            <button
                                type="button"
                                @click="selectQuickCity('{{ $quickCity }}')"
                                class="shrink-0 rounded-full px-3.5 py-1.5 transition-all cursor-pointer"
                                :class="selectedCity === '{{ $quickCity }}' && !selectedCityCode ? 'bg-[#293B91] text-white font-bold shadow-xs' : 'bg-white border border-slate-200/80 text-slate-600 hover:border-slate-300 hover:bg-slate-50'"
                            >
                                {{ $quickCity }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Cards Grid (1/4 Image Banner + Metadata Layout) --}}
                <div class="grid gap-6 md:grid-cols-2 md:gap-7 lg:grid-cols-3" x-show="visibleList.length > 0">
                    <template x-for="ssb in visibleList" :key="ssb.id">
                        <article class="group relative flex flex-col overflow-hidden rounded-[1.75rem] border border-slate-200/80 bg-white shadow-[0_4px_20px_-6px_rgba(15,23,42,0.06)] transition-all duration-300 hover:-translate-y-1 hover:border-slate-300/90 hover:shadow-[0_20px_40px_-15px_rgba(23,32,51,0.14)]">
                            
                            {{-- 1/4 Top Banner Image --}}
                            <a :href="ssb.external_url || ssb.portal_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))" class="relative block h-40 sm:h-44 w-full shrink-0 overflow-hidden bg-slate-900">
                                <img
                                    :src="ssb.image"
                                    :alt="ssb.name"
                                    class="size-full object-cover transition-transform duration-700 ease-out group-hover:scale-105"
                                    loading="lazy"
                                    decoding="async"
                                >
                                {{-- Subtle Editorial Gradient Overlay --}}
                                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/75 via-slate-950/20 to-slate-950/35"></div>

                                {{-- Top Badges Row --}}
                                <div class="absolute inset-x-3.5 top-3.5 z-10 flex items-center justify-between gap-2">
                                    <div class="min-w-0 max-w-[65%]" x-show="ssb.tagline">
                                        <span class="inline-flex max-w-full items-center gap-1.5 rounded-full border border-white/15 bg-slate-950/45 px-2.5 py-1 text-[11px] font-medium text-white/95 backdrop-blur-md">
                                            <span class="size-1.5 shrink-0 rounded-full bg-emerald-400"></span>
                                            <span class="truncate" x-text="ssb.tagline"></span>
                                        </span>
                                    </div>

                                    <span
                                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-bold tracking-wide text-white shadow-xs ring-1 ring-white/20 backdrop-blur-md"
                                        :class="ssb.registration_available ? 'bg-emerald-500/95' : 'bg-slate-900/65'"
                                    >
                                        <span
                                            class="size-1.5 rounded-full"
                                            :class="ssb.registration_available ? 'bg-white animate-pulse' : 'bg-emerald-400'"
                                        ></span>
                                        <span x-text="ssb.badge || 'TERSEDIA'"></span>
                                    </span>
                                </div>
                            </a>

                            {{-- Card Body Content --}}
                            <div class="flex flex-1 flex-col p-5 sm:p-6">
                                
                                {{-- Overlapping Bare Logo & Rating Row --}}
                                <div class="relative z-10 -mt-12 sm:-mt-13 mb-3.5 flex items-end justify-between gap-3">
                                    {{-- Direct Logo (No Box Wrapper) --}}
                                    <a
                                        :href="ssb.external_url || ssb.portal_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))"
                                        class="relative inline-flex h-16 w-16 sm:h-[4.5rem] sm:w-[4.5rem] shrink-0 items-center justify-center transition-transform duration-300 group-hover:scale-105"
                                    >
                                        <img
                                            x-show="ssb.logo"
                                            :src="ssb.logo || null"
                                            :alt="ssb.name"
                                            class="size-full object-contain drop-shadow-[0_6px_14px_rgba(15,23,42,0.28)]"
                                            loading="lazy"
                                            decoding="async"
                                        >
                                        <span
                                            x-show="!ssb.logo"
                                            x-text="ssb.initials || ssb.name.charAt(0)"
                                            aria-hidden="true"
                                            class="flex size-full items-center justify-center rounded-full bg-[#293B91] text-xl font-extrabold tracking-wide text-white drop-shadow-[0_6px_14px_rgba(15,23,42,0.28)] sm:text-2xl"
                                        ></span>
                                    </a>

                                    {{-- Right Header Badge: Rating --}}
                                    <div class="flex items-center justify-end pb-0.5">
                                        <span class="inline-flex items-center gap-1 rounded-full border border-amber-200/80 bg-amber-50/90 px-2.5 py-1 text-xs font-bold text-amber-900 shadow-2xs">
                                            <svg class="size-3.5 fill-amber-400 text-amber-400" viewBox="0 0 20 20" aria-hidden="true">
                                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
                                            </svg>
                                            <span class="tabular-nums" x-text="ssb.rating"></span>
                                            <span class="text-[11px] font-medium text-amber-800/75" x-text="'(' + (ssb.reviews_count || 'Belum ada ulasan') + ')'"></span>
                                        </span>
                                    </div>
                                </div>

                                {{-- Title & Location --}}
                                <div>
                                    <a :href="ssb.external_url || ssb.portal_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))" class="block">
                                        <h3 class="flex items-center gap-1.5 text-lg sm:text-[1.25rem] font-extrabold leading-snug tracking-tight text-[#172033] transition-colors group-hover:text-[#293B91]">
                                            <span class="truncate" :title="ssb.name" x-text="ssb.name"></span>
                                            <span
                                                x-show="ssb.verified !== false"
                                                class="inline-flex shrink-0 items-center text-[#1D9BF0]"
                                                title="SSB Resmi Terverifikasi"
                                                aria-label="SSB Resmi Terverifikasi"
                                            >
                                                <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M8.603 3.799A4.49 4.49 0 0 1 12 2.25c1.357 0 2.573.6 3.397 1.549a4.49 4.49 0 0 1 3.498 1.307 4.491 4.491 0 0 1 1.307 3.497A4.49 4.49 0 0 1 21.75 12a4.49 4.49 0 0 1-1.549 3.397 4.491 4.491 0 0 1-1.307 3.497 4.491 4.491 0 0 1-3.497 1.307A4.49 4.49 0 0 1 12 21.75a4.49 4.49 0 0 1-3.397-1.549 4.49 4.49 0 0 1-3.498-1.306 4.491 4.491 0 0 1-1.307-3.498A4.49 4.49 0 0 1 2.25 12c0-1.357.6-2.573 1.549-3.397a4.49 4.49 0 0 1 1.307-3.497 4.49 4.49 0 0 1 3.497-1.307Zm7.007 6.387a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" />
                                                </svg>
                                            </span>
                                        </h3>
                                    </a>
                                    <div class="mt-1 flex items-center gap-1.5 text-xs font-medium text-slate-500">
                                        <svg class="size-3.5 shrink-0 text-[#C91D2E]" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                        </svg>
                                        <span class="truncate font-semibold text-slate-700" x-text="ssb.city"></span>
                                        <span class="text-slate-300">•</span>
                                        <span class="truncate text-slate-500" x-text="ssb.province"></span>
                                    </div>
                                    <p class="mt-2.5 min-h-[2.5rem] line-clamp-2 text-[13px] leading-relaxed text-slate-500" x-text="ssb.description"></p>
                                </div>

                                {{-- 4 Info Grid / Specifications --}}
                                <div class="mt-4 mb-5 grid grid-cols-2 gap-x-3 gap-y-3 rounded-2xl border border-slate-200/70 bg-slate-50/75 p-3.5">
                                    {{-- 1. Homebase --}}
                                    <div class="flex items-start gap-2 min-w-0">
                                        <div class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-md bg-[#293B91]/10 text-[#293B91]">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                                            </svg>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Homebase</p>
                                            <p class="truncate text-xs font-semibold text-slate-800" :title="ssb.homebase" x-text="ssb.homebase"></p>
                                        </div>
                                    </div>

                                    {{-- 2. Kelompok Usia --}}
                                    <div class="flex items-start gap-2 min-w-0">
                                        <div class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-md bg-[#C91D2E]/10 text-[#C91D2E]">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
                                            </svg>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Kelompok Usia</p>
                                            <p class="truncate text-xs font-semibold text-slate-800" :title="ssb.ku" x-text="ssb.ku"></p>
                                        </div>
                                    </div>

                                    {{-- 3. Pelatih Kepala --}}
                                    <div class="flex items-start gap-2 min-w-0">
                                        <div class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-md bg-emerald-500/10 text-emerald-600">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                            </svg>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Pelatih Kepala</p>
                                            <p class="truncate text-xs font-semibold text-slate-800" :title="ssb.head_coach" x-text="ssb.head_coach"></p>
                                        </div>
                                    </div>

                                    {{-- 4. Siswa Aktif --}}
                                    <div class="flex items-start gap-2 min-w-0">
                                        <div class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-md bg-indigo-500/10 text-indigo-600">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                            </svg>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Siswa Aktif</p>
                                            <p class="truncate text-xs font-semibold tabular-nums text-slate-800" :title="ssb.active_students" x-text="ssb.active_students"></p>
                                        </div>
                                    </div>
                                </div>

                                {{-- Card Footer: Status & Action CTA --}}
                                <div class="mt-auto flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                    <div class="flex min-w-0 items-center gap-2">
                                        <span
                                            class="size-2 shrink-0 rounded-full"
                                            :class="!ssb.registration_available ? 'bg-slate-300' : (ssb.trial_enabled ? 'bg-emerald-500 animate-pulse' : 'bg-emerald-500')"
                                        ></span>
                                        <span
                                            class="truncate text-xs font-semibold"
                                            :class="!ssb.registration_available ? 'text-slate-500' : 'text-emerald-700'"
                                            x-text="!ssb.registration_available ? 'Pendaftaran Ditutup' : (ssb.trial_enabled ? `Trial · ${ssb.trial_duration_days} hari` : 'Pendaftaran Dibuka')"
                                        ></span>
                                    </div>

                                    <a
                                        :href="ssb.registration_url || ssb.external_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))"
                                        :class="ssb.registration_available ? 'bg-[#293B91] hover:bg-[#1e2d73] shadow-blue-900/15' : 'bg-[#172033] hover:bg-[#293B91] shadow-slate-900/10'"
                                        class="group/btn inline-flex shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-full px-4 py-2 text-xs font-bold text-white shadow-sm transition-all duration-200 hover:shadow-md active:scale-95"
                                    >
                                        <span x-text="!ssb.registration_available ? 'Lihat Akademi' : (ssb.trial_enabled ? 'Daftar Trial' : 'Daftar Akademi')"></span>
                                        <svg class="size-3.5 transition-transform duration-200 group-hover/btn:translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                        </svg>
                                    </a>
                                </div>
                            </div>
                        </article>
                    </template>
                </div>

                {{-- Empty Search State --}}
                <div
                    x-show="filteredList.length === 0"
                    class="rounded-3xl border border-dashed border-slate-300 bg-white p-12 text-center shadow-xs"
                    style="display: none;"
                >
                    <div class="mx-auto flex size-14 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                        <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                    </div>
                    <h3 class="mt-4 text-lg font-bold text-slate-800">SSB Tidak Ditemukan</h3>
                    <p class="mt-1 text-sm text-slate-500 max-w-md mx-auto">
                        Tidak ada sekolah sepak bola yang cocok dengan pencarian <span class="font-semibold text-slate-700" x-text="search ? '“' + search + '”' : ''"></span> <span x-show="selectedCity" x-text="'di wilayah ' + selectedCity"></span>.
                    </p>
                    <button
                        type="button"
                        @click="resetFilter()"
                        class="mt-5 inline-flex items-center gap-2 rounded-full bg-[#293B91] px-6 py-2.5 text-xs font-bold text-white hover:bg-[#1f2d70] transition-colors shadow-sm cursor-pointer"
                    >
                        Reset Filter & Tampilkan Semua
                    </button>
                </div>
            </div>
        </section>

        {{-- FITUR EKOSISTEM UNGGULAN (10 FITUR LENGKAP) --}}
        <x-marketing.features-ecosystem />

        <x-marketing.app-download-section />

        {{-- SECTION NEWS & BERITA ARTIKEL TERBARU --}}
        <x-marketing.news-section :articles="$newsArticles" />


        <section class="px-4 pb-20 pt-10 sm:px-8" aria-labelledby="join-ssb-heading">
            <div class="relative mx-auto max-w-7xl overflow-hidden rounded-[2rem] bg-[#111d38] px-6 py-10 text-white shadow-[0_24px_80px_rgba(17,29,56,0.2)] sm:px-10 sm:py-12 lg:flex lg:items-center lg:justify-between lg:gap-12">
                <div class="pointer-events-none absolute -right-16 -top-24 size-72 rounded-full border border-white/10" aria-hidden="true"></div>
                <div class="pointer-events-none absolute -right-4 -top-12 size-52 rounded-full border border-[#C91D2E]/40" aria-hidden="true"></div>
                <div class="relative max-w-2xl">
                    <p class="text-sm font-semibold text-blue-200">Untuk akademi sepak bola</p>
                    <h2 id="join-ssb-heading" class="mt-3 text-3xl font-extrabold tracking-tight sm:text-4xl">Mari bergabung sebagai SSB</h2>
                    <p class="mt-4 max-w-xl text-sm leading-6 text-slate-300 sm:text-base">
                        Perkenalkan akademi Anda kepada Liga TopSkor. Tim kami akan meninjau pengajuan dan menghubungi narahubung yang didaftarkan.
                    </p>
                </div>
                <a href="{{ route('tenant-applications.create') }}" class="relative mt-7 inline-flex min-h-12 shrink-0 items-center justify-center gap-3 rounded-xl bg-[#C91D2E] px-6 py-3 text-sm font-bold text-white transition-colors hover:bg-[#a81524] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white lg:mt-0">
                    Daftarkan SSB Anda
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </a>
            </div>
        </section>
    </main>

    <x-marketing.footer />
@endsection
