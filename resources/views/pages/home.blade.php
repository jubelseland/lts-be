@extends('layouts.marketing')

@section('content')
    <x-marketing.header />

    <main id="main-content">
        <section class="landing-reveal is-visible relative overflow-hidden bg-white" data-landing-reveal>
            <x-marketing.hero-sky />
            <x-marketing.splash-cursor />

            <div class="relative z-10 mx-auto w-full max-w-7xl px-4 sm:px-6 md:px-8 pt-32 pb-24 md:pt-44 md:pb-40">
                <div class="flex max-w-3xl flex-col items-start text-left">
                    <h1 class="text-4xl leading-[1.1] font-extrabold tracking-tight text-[#172033] md:text-6xl lg:text-7xl">
                        Platform Digital
                        <span class="block whitespace-nowrap bg-gradient-to-r from-[#293B91] via-[#6B2C5C] to-[#C91D2E] bg-clip-text text-transparent">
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
                            rel="prefetch"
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
        </section>
    </main>

    <x-marketing.footer />
@endsection
