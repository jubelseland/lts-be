@php
    $articles = [
        [
            'id' => 1,
            'title' => 'Liga TopSkor National Championship 2026: Pendaftaran Resmi Dibuka',
            'category' => 'Turnamen & Liga',
            'category_badge' => 'bg-red-50 text-[#C91D2E] border-red-200/80',
            'date' => '18 September 2026',
            'read_time' => '4 menit baca',
            'image' => asset('images/landing/sec1.jpeg'),
            'summary' => 'Sebanyak 32 tim akademi sepak bola terbaik bersiap memperebutkan gelar bergengsi putaran nasional di Jakarta dengan sistem pemantauan talent scouting resmi.',
        ],
        [
            'id' => 2,
            'title' => 'Pola Latihan & Nutrisi Optimal bagi Pemain Grassroots di Masa Pertumbuhan',
            'category' => 'Tips & Pelatihan',
            'category_badge' => 'bg-blue-50 text-[#293B91] border-blue-200/80',
            'date' => '16 September 2026',
            'read_time' => '5 menit baca',
            'image' => asset('images/landing/sec2.jpeg'),
            'summary' => 'Panduan komprehensif bagi pelatih dan orang tua dalam menjaga daya tahan fisik, fleksibilitas otot, serta pola makan seimbang atlet muda.',
        ],
        [
            'id' => 3,
            'title' => 'Modernisasi Akademi: Mengapa Rapor Digital Menjadi Standar Baru Pembinaan',
            'category' => 'Inovasi Digital',
            'category_badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
            'date' => '14 September 2026',
            'read_time' => '3 menit baca',
            'image' => asset('images/landing/sec4.jpeg'),
            'summary' => 'Evaluasi berkala berbasis data statistik mempermudah pelatih mendiagnosis kelebihan dan area perkembangan teknik setiap pemain sejak usia dini.',
        ],
    ];
@endphp

<section
    id="news"
    class="landing-reveal scroll-mt-28 relative bg-[#F8FAFC]/80 py-20 sm:py-28 overflow-hidden border-t border-slate-100"
    data-landing-reveal
>
    {{-- FULL-WIDTH Sky and Clouds Animation Banner across Section Header --}}
    <x-marketing.headline-clouds variant="light" class="pointer-events-none absolute top-0 inset-x-0 h-[480px] sm:h-[540px] md:h-[580px] z-0" />

    <div class="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        {{-- Section Header --}}
        <div class="relative text-center max-w-3xl mx-auto py-2" data-headline-reveal>
            <div class="relative z-10">
                {{-- Eyebrow Badge --}}
                <div class="reveal-badge inline-flex items-center gap-2 rounded-full bg-gradient-to-r from-[#293B91]/10 via-[#293B91]/5 to-[#C91D2E]/10 px-4 py-1.5 border border-[#293B91]/15 mb-4 shadow-2xs">
                    <svg class="size-4 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 0 1-2.25 2.25M16.5 7.5V18a2.25 2.25 0 0 0 2.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 0 0 2.25 2.25h13.5M6 7.5h3v3H6v-3Z" />
                    </svg>
                    <span class="text-xs font-extrabold uppercase tracking-widest bg-gradient-to-r from-[#293B91] to-[#C91D2E] bg-clip-text text-transparent">
                        Kabar & Berita Terkini
                    </span>
                </div>

                {{-- Headline 1 --}}
                <h2 class="reveal-title text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-[#172033] leading-[1.15] uppercase">
                    <span class="headline-line block overflow-hidden">
                        <span class="headline-line-inner block">BERITA & ARTIKEL</span>
                    </span>
                    <span class="headline-line block overflow-hidden mt-1">
                        <span class="headline-line-inner block bg-gradient-to-r from-[#293B91] via-[#6B2C5C] to-[#C91D2E] bg-clip-text text-transparent normal-case font-extrabold headline-gradient-shimmer">
                            SEPAK BOLA TERBARU
                        </span>
                    </span>
                </h2>

                {{-- Headline 2 --}}
                <p class="reveal-subtitle mt-5 text-base sm:text-lg text-slate-600 leading-relaxed font-medium">
                    Ikuti informasi perkembangan pembinaan usia dini, jadwal agenda turnamen bergengsi, dan wawasan taktik dari pakar sepak bola.
                </p>
            </div>
        </div>

        {{-- 3 News Cards Grid --}}
        <div class="reveal-content mt-12 sm:mt-16 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
            @foreach ($articles as $article)
                <article class="group relative flex flex-col overflow-hidden rounded-3xl bg-white border border-slate-200/80 shadow-md shadow-slate-200/50 transition-all duration-300 hover:-translate-y-2 hover:shadow-xl hover:border-[#293B91]/30">
                    {{-- Article Image Thumbnail --}}
                    <div class="relative h-52 sm:h-56 w-full overflow-hidden bg-slate-100">
                        <img
                            src="{{ $article['image'] }}"
                            alt="{{ $article['title'] }}"
                            class="size-full object-cover object-center transition-transform duration-500 group-hover:scale-105"
                        >
                        {{-- Category Badge --}}
                        <div class="absolute top-4 left-4 z-10">
                            <span class="inline-flex items-center rounded-full bg-white/95 backdrop-blur-md px-3 py-1 text-xs font-bold shadow-sm border {{ $article['category_badge'] }}">
                                {{ $article['category'] }}
                            </span>
                        </div>
                    </div>

                    {{-- Card Body --}}
                    <div class="flex-1 flex flex-col p-6 sm:p-7">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-400 mb-3">
                            <span>{{ $article['date'] }}</span>
                            <span>•</span>
                            <span>{{ $article['read_time'] }}</span>
                        </div>

                        <h3 class="text-lg sm:text-xl font-bold text-[#172033] leading-snug group-hover:text-[#293B91] transition-colors line-clamp-2">
                            {{ $article['title'] }}
                        </h3>

                        <p class="mt-3 text-sm text-slate-600 leading-relaxed line-clamp-3">
                            {{ $article['summary'] }}
                        </p>

                        {{-- Card Action Footer --}}
                        <div class="mt-auto pt-6 border-t border-slate-100 flex items-center justify-between">
                            <a
                                href="{{ url('/app/login') }}"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-[#293B91] group-hover:text-[#C91D2E] transition-colors"
                            >
                                <span>Baca Selengkapnya</span>
                                <svg class="size-3.5 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</section>
