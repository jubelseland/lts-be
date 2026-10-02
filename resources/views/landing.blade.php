@extends('layouts.marketing')

@section('content')
    <x-marketing.header />

    <main id="main-content">
        {{-- Banner Slide Home (Paling Awal / Paling Atas) --}}
        <section class="relative w-full overflow-hidden bg-white pt-24 md:pt-28 pb-4 sm:pb-6">
            <div class="mx-auto w-full max-w-7xl px-4 sm:px-6 md:px-8">
                <x-marketing.banner-slider />
            </div>
        </section>

        {{-- Hero Section (Setelah Banner - Static & Permanently Visible) --}}
        <section class="relative overflow-hidden bg-white pt-4 pb-6 sm:pt-6 sm:pb-8 md:pt-8 md:pb-10">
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
                        @php
                            $isUserLoggedIn = auth()->check() || auth('platform')->check();
                            $heroCtaUrl = $isUserLoggedIn
                                ? (auth('platform')->check() ? url('/platform') : url('/app'))
                                : url('/app/login');
                            $heroCtaLabel = $isUserLoggedIn ? 'Masuk ke Dashboard' : 'Daftar Sekarang';
                        @endphp
                        {{-- Button Daftar / Dashboard --}}
                        <a
                            href="{{ $heroCtaUrl }}"
                            class="group inline-flex h-12 md:h-13 items-center justify-center gap-2.5 rounded-full bg-gradient-to-r from-[#C91D2E] to-[#A31624] px-8 text-base font-bold text-white shadow-lg shadow-red-900/25 transition-all duration-200 hover:scale-105 hover:shadow-xl hover:shadow-red-900/35 active:scale-95"
                        >
                            <span>{{ $heroCtaLabel }}</span>
                            <svg class="size-4.5 transition-transform duration-200 group-hover:translate-x-1" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M10.293 3.293a1 1 0 011.414 0l6 6a1 1 0 010 1.414l-6 6a1 1 0 01-1.414-1.414L14.586 11H3a1 1 0 110-2h11.586l-4.293-4.293a1 1 0 010-1.414z" clip-rule="evenodd" />
                            </svg>
                        </a>

                        {{-- Connected Stats with Vertical Divider --}}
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

        </section>

        {{-- PARTNER & EKOSISTEM MARQUEE (CLEAN SOLID WHITE SECTION - NO BORDER) --}}
        <section class="relative z-10 w-full bg-[#FFFFFF] py-7 sm:py-8" aria-label="Mitra visual">
            <p class="px-6 text-center text-xs md:text-sm font-extrabold tracking-widest text-[#172033]/85 uppercase">
                Dirancang untuk Ekosistem Sepak Bola Indonesia
            </p>

                <div class="landing-logo-mask relative mt-6 sm:mt-7 flex w-full overflow-hidden select-none">
                    <div class="landing-logo-marquee flex shrink-0 items-center">
                        @foreach ([['pssi.png', 'PSSI'], ['bri-liga.svg', 'BRI Liga 1'], ['kemenpora.png', 'Kemenpora'], ['bb-logo.png', 'Bina Banua'], ['pssi.png', 'PSSI'], ['bri-liga.svg', 'BRI Liga 1'], ['kemenpora.png', 'Kemenpora'], ['bb-logo.png', 'Bina Banua']] as [$file, $name])
                            <div class="mx-6 sm:mx-8 md:mx-10 flex shrink-0 items-center gap-2.5">
                                <img src="{{ asset('images/landing/' . $file) }}" alt="{{ $name }}"
                                    class="h-8 w-auto object-contain md:h-9">
                                <span class="text-base md:text-lg font-bold tracking-tight text-[#172033] whitespace-nowrap">{{ $name }}</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="landing-logo-marquee flex shrink-0 items-center" aria-hidden="true">
                        @foreach ([['pssi.png', 'PSSI'], ['bri-liga.svg', 'BRI Liga 1'], ['kemenpora.png', 'Kemenpora'], ['bb-logo.png', 'Bina Banua'], ['pssi.png', 'PSSI'], ['bri-liga.svg', 'BRI Liga 1'], ['kemenpora.png', 'Kemenpora'], ['bb-logo.png', 'Bina Banua']] as [$file, $name])
                            <div class="mx-6 sm:mx-8 md:mx-10 flex shrink-0 items-center gap-2.5">
                                <img src="{{ asset('images/landing/' . $file) }}" alt="{{ $name }}"
                                    class="h-8 w-auto object-contain md:h-9">
                                <span class="text-base md:text-lg font-bold tracking-tight text-[#172033] whitespace-nowrap">{{ $name }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
        </section>

        {{-- DIREKTORI RESMI TEMUKAN SSB (SECTION 2: SOLID WHITE #FFFFFF) --}}
        <section
            id="temukan-ssb"
            class="landing-reveal relative z-10 scroll-mt-28 bg-[#FFFFFF] py-16 md:py-24"
            data-landing-reveal
            x-data="{
                search: '',
                selectedCity: '',
                cityDropdownOpen: false,
                citySearchQuery: '',
                cities: {{ json_encode($cities ?? ['Jakarta Selatan', 'Jakarta Timur', 'Kota Bogor', 'Kota Depok', 'Kota Tangerang', 'Kota Tangerang Selatan', 'Kota Bekasi', 'Kota Bandung', 'Kota Banjarmasin', 'Kota Surabaya']) }},
                ssbList: {{ json_encode($ssbList ?? []) }},
                get filteredCities() {
                    if (!this.citySearchQuery.trim()) return this.cities;
                    return this.cities.filter(c => c.toLowerCase().includes(this.citySearchQuery.toLowerCase().trim()));
                },
                get filteredList() {
                    const q = this.search.toLowerCase().trim();
                    const city = this.selectedCity;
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
                        const matchCity = !city || item.city === city;
                        return matchQuery && matchCity;
                    });
                },
                selectCity(city) {
                    this.selectedCity = city;
                    this.cityDropdownOpen = false;
                    this.citySearchQuery = '';
                },
                resetFilter() {
                    this.search = '';
                    this.selectedCity = '';
                    this.citySearchQuery = '';
                    this.cityDropdownOpen = false;
                }
            }"
        >
            <div class="relative z-10 mx-auto flex w-full max-w-7xl flex-col gap-10 px-4 sm:px-6 md:px-8">
                {{-- Section Header --}}
                <div class="relative text-center max-w-3xl mx-auto py-2" data-headline-reveal>
                    <div class="relative z-10">
                        {{-- Eyebrow Badge --}}
                        <x-marketing.brush-badge text="Direktori Resmi SSB" class="mb-4" />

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
                            <span>Menampilkan <strong class="text-[#293B91]" x-text="filteredList.length"></strong> dari <span x-text="ssbList.length"></span> SSB Terdaftar</span>
                        </div>
                    </div>
                </div>

                {{-- Unified Modern Search & Filter Capsule --}}
                <div class="reveal-content mx-auto w-full max-w-4xl relative z-30">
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
                                    <span class="truncate max-w-[140px] md:max-w-[160px]" x-text="selectedCity ? selectedCity : 'Semua Wilayah'"></span>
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
                                class="absolute left-0 right-0 md:left-auto md:right-0 top-full mt-2 w-full md:w-72 rounded-2xl bg-white shadow-2xl border border-slate-200 p-2 z-50 ring-1 ring-black/5"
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
                                        @click="selectCity('')"
                                        class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-xs font-semibold transition-colors cursor-pointer"
                                        :class="selectedCity === '' ? 'bg-[#293B91]/10 text-[#293B91]' : 'text-slate-700 hover:bg-slate-50'"
                                    >
                                        <span>Semua Wilayah</span>
                                        <svg x-show="selectedCity === ''" class="size-4 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                    </button>

                                    <template x-for="cityName in filteredCities" :key="cityName">
                                        <button
                                            type="button"
                                            @click="selectCity(cityName)"
                                            class="flex w-full items-center justify-between rounded-xl px-3 py-2 text-left text-xs font-medium transition-colors cursor-pointer"
                                            :class="selectedCity === cityName ? 'bg-[#293B91]/10 text-[#293B91] font-bold' : 'text-slate-700 hover:bg-slate-50'"
                                        >
                                            <span x-text="cityName"></span>
                                            <svg x-show="selectedCity === cityName" class="size-4 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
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
                            @click="selectCity('')"
                            class="shrink-0 rounded-full px-3.5 py-1.5 transition-all cursor-pointer font-medium"
                            :class="selectedCity === '' ? 'bg-[#293B91] text-white font-bold shadow-xs' : 'bg-white border border-slate-200/80 text-slate-600 hover:border-slate-300 hover:bg-slate-50'"
                        >
                            Semua
                        </button>
                        @foreach (['Jakarta Selatan', 'Tangerang Selatan', 'Jakarta Timur', 'Kota Banjarmasin', 'Kota Bandung'] as $quickCity)
                            <button
                                type="button"
                                @click="selectedCity === '{{ $quickCity }}' ? selectCity('') : selectCity('{{ $quickCity }}')"
                                class="shrink-0 rounded-full px-3.5 py-1.5 transition-all cursor-pointer"
                                :class="selectedCity === '{{ $quickCity }}' ? 'bg-[#293B91] text-white font-bold shadow-xs' : 'bg-white border border-slate-200/80 text-slate-600 hover:border-slate-300 hover:bg-slate-50'"
                            >
                                {{ $quickCity }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Cards Grid (3 Columns on Desktop) --}}
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8 items-stretch" x-show="filteredList.length > 0">
                    <template x-for="ssb in filteredList" :key="ssb.id">
                        <article class="reveal-card relative flex flex-col h-full overflow-hidden rounded-[2rem] bg-white border border-slate-200/90 shadow-sm transition-all duration-500 hover:-translate-y-2 hover:shadow-xl hover:border-slate-300 group">
                            
                            {{-- 1/4 Top Banner Image --}}
                            <a :href="ssb.external_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))" class="relative h-44 sm:h-48 w-full overflow-hidden bg-slate-900 shrink-0 block">
                                <img
                                    :src="ssb.image"
                                    :alt="ssb.name"
                                    class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105"
                                >
                                {{-- Subtle Gradient Overlay --}}
                                <div class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/25 to-black/35"></div>

                                {{-- Top Left Tagline --}}
                                <div class="absolute top-3.5 left-3.5 z-10" x-show="ssb.tagline">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-black/40 backdrop-blur-md px-2.5 py-1 text-[11px] font-medium text-white/90 border border-white/20">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                        <span x-text="ssb.tagline"></span>
                                    </span>
                                </div>

                                {{-- Top Right Badge "Tersedia" --}}
                                <div class="absolute top-3.5 right-3.5 z-10">
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-500/95 backdrop-blur-md px-3 py-1 text-xs font-bold text-white shadow-sm ring-1 ring-white/20">
                                        <span class="w-2 h-2 rounded-full bg-white animate-pulse"></span>
                                        <span x-text="ssb.badge || 'Tersedia'"></span>
                                    </span>
                                </div>
                            </a>

                            {{-- Card Body Content --}}
                            <div class="p-5 sm:p-6 flex-1 flex flex-col justify-between">
                                <div>
                                    {{-- Overlapping Logo & Rating Row --}}
                                    <div class="flex items-end justify-between -mt-12 sm:-mt-14 mb-4 relative z-10">
                                        {{-- Logo Avatar --}}
                                        <a :href="ssb.external_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))" class="w-16 h-16 sm:w-20 sm:h-20 rounded-2xl bg-white p-2 shadow-md ring-1 ring-slate-900/5 shrink-0 flex items-center justify-center overflow-hidden border border-slate-100 transition-transform group-hover:scale-105">
                                            <img :src="ssb.logo" :alt="ssb.name" class="w-full h-full object-contain rounded-xl">
                                        </a>

                                        {{-- Right Header Badges: Resmi & Rating --}}
                                        <div class="flex items-center gap-1.5 flex-wrap justify-end">
                                            {{-- Badge Resmi --}}
                                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 border border-emerald-200/80 px-2.5 py-1 text-xs font-bold text-emerald-700 shadow-2xs">
                                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                                                </svg>
                                                <span>Resmi</span>
                                            </span>

                                            {{-- Rating & Ulasan --}}
                                            <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 border border-amber-200/80 px-2.5 py-1 text-xs font-bold text-amber-800 shadow-2xs">
                                                <svg class="w-3.5 h-3.5 text-amber-500 fill-amber-500" viewBox="0 0 20 20">
                                                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
                                                </svg>
                                                <span x-text="ssb.rating"></span>
                                                <span class="text-amber-700/80 font-normal text-xs" x-text="'(' + (ssb.reviews_count || '120 ulasan') + ')'"></span>
                                            </span>
                                        </div>
                                    </div>

                                    {{-- Title & Location --}}
                                    <div>
                                        <a :href="ssb.external_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))">
                                            <h3 class="text-lg sm:text-xl font-bold tracking-tight text-[#172033] group-hover:text-[#293B91] transition-colors line-clamp-1" x-text="ssb.name"></h3>
                                        </a>
                                        <div class="mt-1.5 flex items-center gap-1.5 text-xs font-medium text-slate-500">
                                            <svg class="w-3.5 h-3.5 text-[#C91D2E] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                            </svg>
                                            <span class="font-semibold text-slate-700 truncate" x-text="ssb.city"></span>
                                            <span class="text-slate-300">•</span>
                                            <span class="text-slate-500 truncate" x-text="ssb.province"></span>
                                        </div>
                                        <p class="mt-2 text-xs text-slate-600 line-clamp-2 leading-relaxed" x-text="ssb.description"></p>
                                    </div>

                                    {{-- 4 Info Grid / Specifications --}}
                                    <div class="mt-4 grid grid-cols-2 gap-2 rounded-2xl bg-slate-50/90 p-3 border border-slate-200/60">
                                        {{-- 1. Homebase --}}
                                        <div class="flex items-start gap-2 min-w-0">
                                            <div class="flex w-7 h-7 shrink-0 items-center justify-center rounded-lg bg-white shadow-2xs border border-slate-200/70 text-[#293B91]">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                                                </svg>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Homebase</p>
                                                <p class="text-xs font-semibold text-slate-800 truncate" x-text="ssb.homebase"></p>
                                            </div>
                                        </div>

                                        {{-- 2. Kelompok Usia --}}
                                        <div class="flex items-start gap-2 min-w-0">
                                            <div class="flex w-7 h-7 shrink-0 items-center justify-center rounded-lg bg-white shadow-2xs border border-slate-200/70 text-[#C91D2E]">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 18.72a9.094 9.094 0 0 0 3.741-.479 3 3 0 0 0-4.682-2.72m.94 3.198.001.031c0 .225-.012.447-.037.666A11.944 11.944 0 0 1 12 21c-2.17 0-4.207-.576-5.963-1.584A6.062 6.062 0 0 1 6 18.719m12 0a5.971 5.971 0 0 0-.941-3.197m0 0A5.995 5.995 0 0 0 12 12.75a5.995 5.995 0 0 0-5.058 2.772m0 0a3 3 0 0 0-4.681 2.72 8.986 8.986 0 0 0 3.74.477m.94-3.197a5.971 5.971 0 0 0-.94 3.197M15 6.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm6 3a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Zm-13.5 0a2.25 2.25 0 1 1-4.5 0 2.25 2.25 0 0 1 4.5 0Z" />
                                                </svg>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Kelompok Usia</p>
                                                <p class="text-xs font-semibold text-slate-800 truncate" x-text="ssb.ku"></p>
                                            </div>
                                        </div>

                                        {{-- 3. Pelatih Kepala --}}
                                        <div class="flex items-start gap-2 min-w-0">
                                            <div class="flex w-7 h-7 shrink-0 items-center justify-center rounded-lg bg-white shadow-2xs border border-slate-200/70 text-emerald-600">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                                                </svg>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Pelatih Kepala</p>
                                                <p class="text-xs font-semibold text-slate-800 truncate" x-text="ssb.head_coach"></p>
                                            </div>
                                        </div>

                                        {{-- 4. Siswa Aktif --}}
                                        <div class="flex items-start gap-2 min-w-0">
                                            <div class="flex w-7 h-7 shrink-0 items-center justify-center rounded-lg bg-white shadow-2xs border border-slate-200/70 text-purple-600">
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                </svg>
                                            </div>
                                            <div class="min-w-0">
                                                <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Siswa Aktif</p>
                                                <p class="text-xs font-semibold text-slate-800 truncate" x-text="ssb.active_students"></p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Card Footer: Status & Button Daftar Trial --}}
                                <div class="mt-5 pt-4 border-t border-slate-100 flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5 min-w-0">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
                                        <span class="text-xs font-bold text-emerald-700 truncate">Trial Terbuka</span>
                                    </div>

                                    <a
                                        :href="ssb.external_url || ('{{ url('/ssb') }}/' + (ssb.slug || ssb.id))"
                                        class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-[#293B91] to-[#1E2B6B] px-4 py-2 text-xs font-bold text-white shadow-sm transition-all duration-200 hover:from-[#C91D2E] hover:to-[#A31624] hover:shadow-md hover:scale-[1.02] active:scale-[0.98] cursor-pointer shrink-0"
                                    >
                                        <span>Daftar Trial</span>
                                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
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

        {{-- SECTION KOMPETISI & TURNAMEN USIA DINI --}}
        <x-marketing.tournaments-section />

        {{-- SECTION NEWS & BERITA ARTIKEL TERBARU --}}
        <x-marketing.news-section />
    </main>

    <x-marketing.footer />
@endsection
