@php
    $tournaments = [
        [
            'id' => 'lts-championship-2026',
            'title' => 'Liga TopSkor National Championship 2026',
            'age_group' => 'KU U-12 & U-14',
            'status' => 'open',
            'status_label' => 'Pendaftaran Terbuka',
            'status_badge' => 'bg-emerald-500 text-white shadow-emerald-500/25',
            'status_pill_dot' => 'bg-white animate-ping',
            'dates' => '25 Oktober - 15 November 2026',
            'location' => 'Stadion Madya GBK & Lapangan C Senayan, Jakarta',
            'slot_info' => 'Sisa 6 Slot dari 32 Kuota Tim',
            'slot_badge' => 'text-emerald-700 bg-emerald-50 border-emerald-200',
            'image' => asset('images/lts/afc-u20.webp'),
            'action_text' => 'Daftar Tim Sekarang',
            'action_url' => url('/app/login'),
            'action_class' => 'bg-gradient-to-r from-[#C91D2E] to-[#A31624] text-white hover:shadow-red-900/30 hover:scale-[1.02]',
            'category_tag' => 'open',
        ],
        [
            'id' => 'piala-menpora-2026',
            'title' => 'Piala Menpora Grassroots Youth Cup 2026',
            'age_group' => 'KU U-10 & U-12',
            'status' => 'ongoing',
            'status_label' => 'Sedang Berlangsung',
            'status_badge' => 'bg-[#293B91] text-white shadow-blue-900/25',
            'status_pill_dot' => 'bg-amber-400 animate-pulse',
            'dates' => '12 - 28 September 2026 (Pekan Ke-3)',
            'location' => 'Stadion Bea Cukai Rawamangun, Jakarta Timur',
            'slot_info' => 'Memasuki Babak 16 Besar (Fase Knockout)',
            'slot_badge' => 'text-blue-700 bg-blue-50 border-blue-200',
            'image' => asset('images/lts/final.webp'),
            'action_text' => 'Lihat Jadwal & Klasemen',
            'action_url' => url('/app/login'),
            'action_class' => 'bg-gradient-to-r from-[#293B91] to-[#1E2B6B] text-white hover:shadow-blue-900/30 hover:scale-[1.02]',
            'category_tag' => 'ongoing',
        ],
        [
            'id' => 'merdeka-cup-2026',
            'title' => 'Festival Sepak Bola Merdeka Cup Usia Dini',
            'age_group' => 'KU U-8 s/d U-16',
            'status' => 'completed',
            'status_label' => 'Turnamen Selesai',
            'status_badge' => 'bg-slate-900/90 text-white shadow-slate-900/25',
            'status_pill_dot' => 'bg-emerald-400',
            'dates' => '10 - 18 Agustus 2026',
            'location' => 'Sport Center BSD City, Tangerang Selatan',
            'slot_info' => 'Juara 1: Young Tigers FC • Runner-Up: Bina Taruna',
            'slot_badge' => 'text-amber-800 bg-amber-50 border-amber-200',
            'image' => asset('images/lts/champion.webp'),
            'action_text' => 'Lihat Hasil & Rekap Juara',
            'action_url' => url('/app/login'),
            'action_class' => 'bg-slate-900 text-white hover:bg-slate-800 hover:scale-[1.02]',
            'category_tag' => 'completed',
        ],
    ];
@endphp

<section
    id="turnamen"
    class="landing-reveal scroll-mt-28 relative bg-white py-20 sm:py-28 overflow-hidden"
    data-landing-reveal
    x-data="{
        activeFilter: 'all',
        setFilter(filter) {
            this.activeFilter = filter;
        },
        shouldShow(tag) {
            return this.activeFilter === 'all' || this.activeFilter === tag;
        }
    }"
>
    {{-- Ambient Decorative Lighting Background --}}
    <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden opacity-50">
        <div class="absolute -top-32 right-1/4 size-96 rounded-full bg-blue-100/50 blur-3xl"></div>
        <div class="absolute bottom-10 left-10 size-80 rounded-full bg-rose-100/40 blur-3xl"></div>
    </div>

    {{-- FULL-WIDTH Sky and Clouds Animation Banner across Section Header --}}
    <x-marketing.headline-clouds variant="light" class="pointer-events-none absolute top-0 inset-x-0 h-[480px] sm:h-[540px] md:h-[580px] z-0" />

    <div class="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        {{-- Section Header --}}
        <div class="relative text-center max-w-3xl mx-auto py-2" data-headline-reveal>
            <div class="relative z-10">
                {{-- Eyebrow Badge --}}
                <div class="reveal-badge inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-[#293B91]/10 via-[#293B91]/5 to-[#C91D2E]/10 px-4 py-1.5 border border-[#293B91]/15 mb-4 shadow-2xs">
                    <svg class="size-4 text-amber-500" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                    </svg>
                    <span class="text-xs font-extrabold uppercase tracking-widest bg-gradient-to-r from-[#293B91] to-[#C91D2E] bg-clip-text text-transparent">
                        Ajang Prestasi Resmi
                    </span>
                </div>

                {{-- Headline 1 --}}
                <h2 class="reveal-title text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-[#172033] leading-[1.15] uppercase">
                    <span class="headline-line block overflow-hidden">
                        <span class="headline-line-inner block">KOMPETISI & TURNAMEN</span>
                    </span>
                    <span class="headline-line block overflow-hidden mt-1">
                        <span class="headline-line-inner block bg-gradient-to-r from-[#293B91] via-[#6B2C5C] to-[#C91D2E] bg-clip-text text-transparent normal-case font-extrabold headline-gradient-shimmer">
                            USIA DINI
                        </span>
                    </span>
                </h2>

                {{-- Headline 2 --}}
                <p class="reveal-subtitle mt-5 text-base sm:text-lg text-slate-600 leading-relaxed font-medium">
                    Ikuti berbagai pilihan kompetisi resmi. Daftarkan tim SSB Anda, tingkatkan jam terbang pemain, dan raih prestasi di tingkat regional hingga nasional.
                </p>

                {{-- Filter Status Tabs (Alpine.js) --}}
                <div class="reveal-content mt-8 inline-flex items-center gap-1.5 p-1.5 rounded-2xl bg-slate-100/80 border border-slate-200/90 backdrop-blur-md overflow-x-auto max-w-full no-scrollbar shadow-2xs">
                    <button
                        type="button"
                        @click="setFilter('all')"
                        :class="activeFilter === 'all'
                            ? 'bg-white text-[#293B91] font-bold shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 font-medium'"
                        class="rounded-xl px-4 py-2 text-xs sm:text-sm transition-all duration-200 cursor-pointer whitespace-nowrap"
                    >
                        Semua Turnamen (3)
                    </button>
                    <button
                        type="button"
                        @click="setFilter('open')"
                        :class="activeFilter === 'open'
                            ? 'bg-white text-[#293B91] font-bold shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 font-medium'"
                        class="rounded-xl px-4 py-2 text-xs sm:text-sm transition-all duration-200 cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                    >
                        <span class="size-2 rounded-full bg-emerald-500"></span>
                        <span>Pendaftaran Terbuka</span>
                    </button>
                    <button
                        type="button"
                        @click="setFilter('ongoing')"
                        :class="activeFilter === 'ongoing'
                            ? 'bg-white text-[#293B91] font-bold shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 font-medium'"
                        class="rounded-xl px-4 py-2 text-xs sm:text-sm transition-all duration-200 cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                    >
                        <span class="size-2 rounded-full bg-blue-500 animate-pulse"></span>
                        <span>Sedang Berlangsung</span>
                    </button>
                    <button
                        type="button"
                        @click="setFilter('completed')"
                        :class="activeFilter === 'completed'
                            ? 'bg-white text-[#293B91] font-bold shadow-xs'
                            : 'text-slate-600 hover:text-slate-900 font-medium'"
                        class="rounded-xl px-4 py-2 text-xs sm:text-sm transition-all duration-200 cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                    >
                        <span class="size-2 rounded-full bg-slate-400"></span>
                        <span>Selesai</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- 3 Tournament Cards Grid (FULL IMAGE CINEMATIC CARDS) --}}
        <div class="reveal-content mt-12 sm:mt-16 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            @foreach ($tournaments as $t)
                <article
                    x-show="shouldShow('{{ $t['category_tag'] }}')"
                    x-transition:enter="transition ease-out duration-300 transform"
                    x-transition:enter-start="opacity-0 translate-y-4 scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                    class="group relative flex flex-col justify-between overflow-hidden rounded-[2.5rem] min-h-[520px] sm:min-h-[560px] p-6 sm:p-8 bg-slate-950 border border-slate-800/80 shadow-xl transition-all duration-500 hover:-translate-y-2.5 hover:shadow-2xl hover:shadow-blue-950/40 hover:border-white/30 cursor-pointer"
                >
                    {{-- FULL BACKGROUND IMAGE --}}
                    <div class="absolute inset-0 z-0">
                        <img
                            loading="lazy"
                            decoding="async"
                            src="{{ $t['image'] }}"
                            alt="{{ $t['title'] }}"
                            class="size-full object-cover object-center transition-transform duration-700 ease-out group-hover:scale-110"
                        >
                        {{-- Multi-layered Cinematic Gradients for Premium Depth & Legibility --}}
                        <div class="absolute inset-0 bg-gradient-to-t from-black via-slate-950/85 via-50% to-black/50 transition-opacity duration-300"></div>
                        <div class="absolute inset-0 bg-radial from-transparent via-black/30 to-black/75"></div>
                    </div>

                    {{-- TOP ROW: AGE BADGE & STATUS BADGE (FLOATING ON FULL IMAGE) --}}
                    <div class="relative z-10 flex items-center justify-between gap-3">
                        {{-- Top Left: Age Group (Kelompok Usia) Badge --}}
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/20 backdrop-blur-md px-3.5 py-1.5 text-xs font-bold text-white border border-white/30 shadow-md">
                            <svg class="size-3.5 text-amber-300" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                            </svg>
                            <span>{{ $t['age_group'] }}</span>
                        </span>

                        {{-- Top Right: Status Badge --}}
                        <span class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-bold backdrop-blur-md shadow-lg border border-white/20 {{ $t['status_badge'] }}">
                            <span class="size-2 rounded-full {{ $t['status_pill_dot'] }}"></span>
                            <span>{{ $t['status_label'] }}</span>
                        </span>
                    </div>

                    {{-- BOTTOM CONTENT (FLOATING OVER FULL IMAGE) --}}
                    <div class="relative z-10 mt-auto pt-24 space-y-4">
                        {{-- Slot / Stage Tag --}}
                        <div>
                            <span class="inline-flex items-center gap-2 rounded-xl px-3 py-1.5 text-xs font-bold bg-black/60 backdrop-blur-md text-white border border-white/20 shadow-sm">
                                <span class="size-1.5 rounded-full bg-blue-400"></span>
                                <span>{{ $t['slot_info'] }}</span>
                            </span>
                        </div>

                        {{-- Tournament Title --}}
                        <h3 class="text-2xl sm:text-3xl font-black text-white tracking-tight leading-snug group-hover:text-amber-300 transition-colors">
                            {{ $t['title'] }}
                        </h3>

                        {{-- Metadata Info: Dates & Location --}}
                        <div class="space-y-2.5 pt-3 text-xs sm:text-sm text-slate-200 border-t border-white/15">
                            {{-- Tanggal Turnamen --}}
                            <div class="flex items-center gap-3">
                                <div class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-white/15 text-amber-300 backdrop-blur-xs">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 9v7.5" />
                                    </svg>
                                </div>
                                <span class="font-bold text-white">{{ $t['dates'] }}</span>
                            </div>

                            {{-- Lokasi Turnamen --}}
                            <div class="flex items-center gap-3">
                                <div class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-white/15 text-rose-400 backdrop-blur-xs">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                    </svg>
                                </div>
                                <span class="font-medium text-slate-200 line-clamp-1">{{ $t['location'] }}</span>
                            </div>
                        </div>

                        {{-- Action Button --}}
                        <div class="pt-3">
                            <a
                                href="{{ $t['action_url'] }}"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-2xl py-3.5 px-5 text-xs sm:text-sm font-bold shadow-lg backdrop-blur-md transition-all duration-300 cursor-pointer active:scale-98 {{ $t['action_class'] }}"
                            >
                                <span>{{ $t['action_text'] }}</span>
                                <svg class="size-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        {{-- Callout Box: Buat Penyelenggara Turnamen with Bright Photo Background --}}
        <div class="group relative mt-16 sm:mt-20 overflow-hidden rounded-3xl sm:rounded-[2.5rem] p-8 sm:p-12 text-white shadow-2xl border border-slate-700/80 flex flex-col md:flex-row items-center justify-between gap-6">
            {{-- Background Photo with Bright, Non-Dark Treatment --}}
            <div class="absolute inset-0 z-0">
                <img
                    loading="lazy"
                    decoding="async"
                    src="{{ asset('images/lts/champion-1.webp') }}"
                    alt="Piala dan Selebrasi Juara Turnamen"
                    class="size-full object-cover object-[center_35%] transition-transform duration-700 ease-out group-hover:scale-105"
                >
                {{-- Balanced soft gradient: preserves bright photo visibility while keeping left-side text crisp --}}
                <div class="absolute inset-0 bg-gradient-to-r from-slate-950/85 via-slate-950/45 via-50% to-transparent transition-opacity duration-300"></div>
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/50 via-transparent to-black/20"></div>
            </div>

            <div class="relative z-10 max-w-xl text-center md:text-left">
                <span class="inline-block text-xs font-bold uppercase tracking-wider text-amber-400 mb-2 drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]">
                    Kemitraan Turnamen Resmi
                </span>
                <h3 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-white drop-shadow-[0_2px_8px_rgba(0,0,0,0.85)]">
                    Ingin Membuka Pendaftaran Turnamen Anda di LTS?
                </h3>
                <p class="mt-2.5 text-xs sm:text-sm text-slate-100 leading-relaxed font-medium drop-shadow-[0_1px_4px_rgba(0,0,0,0.8)]">
                    Jangkau ratusan tim SSB terverifikasi dengan sistem registrasi digital, bagan pertandingan otomatis, dan live score terintegrasi.
                </p>
            </div>

            <div class="relative z-10 shrink-0">
                <a
                    href="{{ url('/app/login') }}"
                    class="inline-flex items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-[#293B91] to-[#1E2B6B] hover:from-[#C91D2E] hover:to-[#A31624] px-8 py-3.5 text-xs sm:text-sm font-bold text-white shadow-xl shadow-blue-900/50 hover:shadow-red-900/50 hover:scale-105 active:scale-95 transition-all duration-300 cursor-pointer border border-white/25 backdrop-blur-xs"
                >
                    <span>Daftarkan Turnamen Baru</span>
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                    </svg>
                </a>
            </div>
        </div>
    </div>
</section>
