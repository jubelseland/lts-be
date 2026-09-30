@php
    $slides = [
        [
            'id' => 'pwa',
            'type' => 'pwa',
            'eyebrow' => 'PWA PELATIH & ORANG TUA',
            'title_lines' => [
                'Pantau',
                'perkembangan anak',
                'dari HP.',
            ],
            'subtitle' => 'Jadwal, absensi, rapor skill, tagihan, dan hasil turnamen ada di genggaman — sesuai peran masing-masing.',
            'points' => [
                'Jadwal latihan yang selalu sama dengan panel admin.',
                'Absensi dan penilaian skill dari lapangan, bukan dari ingatan.',
                'Tagihan SPP dan notifikasi penting sampai ke orang tua.',
            ],
            'cta_text' => 'Unduh aplikasi',
            'cta_link' => '#unduh-aplikasi',
            'cta_icon' => 'download',
            'image' => asset('images/lts/pwa.png'),
            'image_alt' => 'PWA Pelatih dan Orang Tua Liga TopSkor di HP',
        ],
        [
            'id' => 'dashboard',
            'type' => 'dashboard',
            'eyebrow' => 'PANEL WEB ADMIN & PENGELOLA SSB',
            'title_lines' => [
                'Kendali penuh',
                'manajemen SSB',
                'dalam satu layar.',
            ],
            'subtitle' => 'Data siswa, jadwal latihan, absensi, keuangan, hingga rapor perkembangan akademi terpantau real-time dalam satu dasbor eksekutif.',
            'points' => [
                'Ringkasan data siswa, tim, dan jadwal sesi latihan secara real-time.',
                'Otomasi penagihan SPP, pencatatan kas, dan status pembayaran transparan.',
                'Evaluasi kurikulum, rekap kehadiran, dan rapor digital terintegrasi.',
            ],
            'cta_text' => 'Akses Panel Admin',
            'cta_link' => url('/app/login'),
            'cta_icon' => 'external',
            'image' => asset('images/lts/dashboard.png'),
            'image_alt' => 'Dashboard Web Admin Liga TopSkor di Laptop',
        ],
    ];
@endphp

<div
    x-data="{
        current: 0,
        total: {{ count($slides) }},
        duration: 4500,
        timer: null,
        touchStartX: 0,
        touchEndX: 0,

        init() {
            this.startAutoplay();
        },

        startAutoplay() {
            this.stopAutoplay();
            this.timer = setInterval(() => {
                this.next();
            }, this.duration);
        },

        stopAutoplay() {
            if (this.timer) {
                clearInterval(this.timer);
                this.timer = null;
            }
        },

        next() {
            this.current = (this.current + 1) % this.total;
            this.startAutoplay();
        },

        prev() {
            this.current = (this.current - 1 + this.total) % this.total;
            this.startAutoplay();
        },

        goTo(index) {
            this.current = index;
            this.startAutoplay();
        },

        handleTouchStart(e) {
            this.touchStartX = e.changedTouches[0].screenX;
        },

        handleTouchEnd(e) {
            this.touchEndX = e.changedTouches[0].screenX;
            const diff = this.touchStartX - this.touchEndX;
            if (Math.abs(diff) > 40) {
                if (diff > 0) {
                    this.next();
                } else {
                    this.prev();
                }
            }
        }
    }"
    @touchstart.passive="handleTouchStart($event)"
    @touchend.passive="handleTouchEnd($event)"
    class="reveal-content relative w-screen left-1/2 right-1/2 -ml-[50vw] -mr-[50vw] overflow-hidden mt-8 sm:mt-12 mb-0 select-none"
    role="region"
    aria-label="Showcase Ekosistem PWA dan Dashboard"
>
    {{-- FULL-WIDTH REALISTIC SKY-HERO.JPG BACKGROUND WITH THICK SMOOTH CLOUDS & SEAMLESS TRANSPARENT GRADIENT MASK --}}
    <div
        class="pointer-events-none absolute inset-0 z-0 overflow-hidden select-none"
        style="-webkit-mask-image: linear-gradient(to bottom, transparent 0%, rgba(0,0,0,0.04) 3%, rgba(0,0,0,0.35) 10%, rgba(0,0,0,0.85) 20%, #000 30%, #000 65%, rgba(0,0,0,0.85) 76%, rgba(0,0,0,0.35) 88%, rgba(0,0,0,0.05) 96%, transparent 100%); mask-image: linear-gradient(to bottom, transparent 0%, rgba(0,0,0,0.04) 3%, rgba(0,0,0,0.35) 10%, rgba(0,0,0,0.85) 20%, #000 30%, #000 65%, rgba(0,0,0,0.85) 76%, rgba(0,0,0,0.35) 88%, rgba(0,0,0,0.05) 96%, transparent 100%);"
    >
        {{-- 1. Rich Sky Blue Gradient Base --}}
        <div class="absolute inset-0 bg-gradient-to-b from-[#218de0] via-[#3fa1eb] via-35% to-[#70bdf6]"></div>

        {{-- 2. Real Daytime Sky Photo (sky-hero.jpg) as Primary Canvas --}}
        <img
            src="{{ asset('images/landing/sky-hero.jpg') }}"
            alt=""
            class="absolute inset-0 size-full object-cover object-[center_top] opacity-80 mix-blend-overlay"
        >

        {{-- 3. Thick, Dense, Volumetric Screen-Blended Clouds (Lebih Tebal & Smooth) --}}
        <div class="absolute inset-0 mix-blend-screen opacity-95">
            {{-- Layer 1: Crisp primary cumulus clouds --}}
            <div
                class="landing-cloud-strip landing-cloud-strip-header"
                style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}'); transform: scale(1.18); opacity: 0.95;"
            ></div>
            {{-- Layer 2: Smooth volumetric fluffy cloud body --}}
            <div
                class="landing-cloud-strip landing-cloud-strip-slow"
                style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}'); transform: scale(1.08) translate3d(-10%, 4%, 0); opacity: 0.85; filter: blur(1.5px);"
            ></div>
            {{-- Layer 3: Ultra-smooth soft atmospheric cloud fill --}}
            <div
                class="landing-cloud-strip"
                style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}'); transform: scale(1.25) translate3d(8%, -6%, 0); opacity: 0.7; filter: blur(3px);"
            ></div>
        </div>

        {{-- 4. Soft Sunlight Diffusion under text for crisp readability --}}
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_65%_60%_at_70%_50%,rgba(255,255,255,0.85)_0%,rgba(255,255,255,0.40)_45%,transparent_75%)]"></div>

        {{-- 5. Seamless Feathered Bottom Mist Gradient (Transitions smoothly into next white section) --}}
        <div class="absolute inset-x-0 bottom-0 h-40 sm:h-52 md:h-64 bg-gradient-to-b from-transparent via-white/50 via-[42%] to-white"></div>
    </div>

    {{-- CONTENT WRAPPER: Constrained to max-w-7xl matching the page layout --}}
    <div class="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 pt-8 sm:pt-12 md:pt-14 pb-12 sm:pb-16 md:pb-20">
        {{-- Slide Frame Track: CSS Grid Stacking for rock-solid stability and zero layout jump --}}
        <div class="relative w-full grid grid-cols-1 grid-rows-1 items-center">
            @foreach ($slides as $index => $slide)
                <div
                    x-show="current === {{ $index }}"
                    x-transition:enter="transition ease-out duration-600 transform-gpu"
                    x-transition:enter-start="opacity-0 translate-x-10 scale-99"
                    x-transition:enter-end="opacity-100 translate-x-0 scale-100"
                    x-transition:leave="transition ease-in duration-300 transform-gpu pointer-events-none"
                    x-transition:leave-start="opacity-100 translate-x-0 scale-100"
                    x-transition:leave-end="opacity-0 -translate-x-10 scale-99"
                    class="col-start-1 row-start-1 w-full grid grid-cols-1 lg:grid-cols-12 items-center gap-8 lg:gap-12"
                    role="group"
                    aria-roledescription="slide"
                    aria-label="{{ implode(' ', $slide['title_lines']) }}"
                >
                    {{-- DEVICE MOCKUP COLUMN: order-2 on mobile (bottom), order-1 on lg desktop (left) --}}
                    <div class="order-2 lg:order-1 lg:col-span-6 relative flex items-center justify-center w-full">
                        {{-- Fixed Height Device Stage for Zero-Glitch Transition between Phone & Laptop --}}
                        <div class="relative z-10 flex items-center justify-center w-full h-[360px] sm:h-[440px] md:h-[480px] lg:h-[520px]">
                            @if ($slide['type'] === 'pwa')
                                <img
                                    src="{{ $slide['image'] }}"
                                    alt="{{ $slide['image_alt'] }}"
                                    class="h-full max-h-[360px] sm:max-h-[440px] md:max-h-[480px] lg:max-h-[520px] w-auto object-contain drop-shadow-[0_25px_40px_rgba(23,32,51,0.28)]"
                                    loading="eager"
                                >
                            @else
                                <img
                                    src="{{ $slide['image'] }}"
                                    alt="{{ $slide['image_alt'] }}"
                                    class="max-h-[250px] sm:max-h-[320px] md:max-h-[360px] lg:max-h-[400px] w-auto max-w-full object-contain drop-shadow-[0_25px_45px_rgba(23,32,51,0.30)]"
                                    loading="lazy"
                                >
                            @endif
                        </div>
                    </div>

                    {{-- TEXT COLUMN: order-1 on mobile (top), order-2 on lg desktop (right) --}}
                    <div class="order-1 lg:order-2 lg:col-span-6 relative text-left pl-0 lg:pl-4">
                        {{-- Soft luminous cloud aura behind text for crisp contrast on blue sky --}}
                        <div class="pointer-events-none absolute -inset-6 sm:-inset-10 -z-10 rounded-3xl bg-[radial-gradient(ellipse_at_center,rgba(255,255,255,0.92)_0%,rgba(255,255,255,0.50)_50%,transparent_75%)] blur-2xl" aria-hidden="true"></div>

                        {{-- Small Uppercase Subtitle / Eyebrow --}}
                        <div class="mb-3 sm:mb-4">
                            <span class="text-xs sm:text-[13px] font-black uppercase tracking-[0.2em] text-[#0f172a] drop-shadow-[0_1px_2px_rgba(255,255,255,0.9)]">
                                {{ $slide['eyebrow'] }}
                            </span>
                        </div>

                        {{-- Big Bold Dark Headline --}}
                        <h3 class="text-3xl sm:text-4xl md:text-5xl lg:text-[3.25rem] font-black text-[#0a0f1d] tracking-tight leading-[1.08] drop-shadow-[0_1px_2px_rgba(255,255,255,0.6)]">
                            @foreach ($slide['title_lines'] as $line)
                                <span class="block">{{ $line }}</span>
                            @endforeach
                        </h3>

                        {{-- Subdescription --}}
                        <p class="mt-4 sm:mt-5 text-sm sm:text-base md:text-[1.05rem] text-[#1e293b] font-medium leading-relaxed max-w-xl drop-shadow-[0_1px_1px_rgba(255,255,255,0.8)]">
                            {{ $slide['subtitle'] }}
                        </p>

                        {{-- Feature Checklist (Round Badge Checkmarks) --}}
                        <ul class="mt-6 sm:mt-8 space-y-3 sm:space-y-3.5">
                            @foreach ($slide['points'] as $point)
                                <li class="flex items-center gap-3">
                                    {{-- Crisp High-Contrast Rounded Badge with Dark Checkmark --}}
                                    <div class="flex size-5 shrink-0 items-center justify-center rounded-full bg-white text-[#0f172a] shadow-xs border border-slate-300">
                                        <svg class="size-3" viewBox="0 0 20 20" fill="currentColor">
                                            <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                        </svg>
                                    </div>
                                    <span class="text-xs sm:text-sm md:text-[15px] text-[#0f172a] font-semibold leading-snug drop-shadow-[0_1px_1px_rgba(255,255,255,0.8)]">
                                        {{ $point }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Discrete Subtle Slide Switcher Controls (Dots only) --}}
        <div class="mt-6 sm:mt-8 flex items-center justify-center gap-2">
            @foreach ($slides as $index => $slide)
                <button
                    type="button"
                    @click="goTo({{ $index }})"
                    class="h-2 rounded-full transition-all duration-300 cursor-pointer outline-none focus:outline-none"
                    :class="current === {{ $index }} ? 'w-7 bg-[#1e2538]' : 'w-2 bg-slate-400/50 hover:bg-slate-500'"
                    aria-label="Slide {{ $index + 1 }}"
                ></button>
            @endforeach
        </div>
    </div>
</div>
