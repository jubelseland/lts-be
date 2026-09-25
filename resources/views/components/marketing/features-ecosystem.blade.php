@php
    $features = [
        [
            'num' => '01',
            'prefix_title' => 'Sistem',
            'highlight_title' => 'RAPOR DIGITAL',
            'category_label' => 'Pembinaan',
            'icon' => 'target',
            'desc' => 'Pantau perkembangan skill, fisik, dan statistik anak secara real-time dan transparan dengan evaluasi berkala.',
        ],
        [
            'num' => '02',
            'prefix_title' => 'Manajemen',
            'highlight_title' => 'AKADEMI SSB',
            'category_label' => 'Administrasi',
            'icon' => 'building',
            'desc' => 'Sistem administrasi terpadu untuk SSB: absensi, penjadwalan, hingga data pelatih dan profil siswa.',
        ],
        [
            'num' => '03',
            'prefix_title' => 'Info & Liga',
            'highlight_title' => 'TURNAMEN RESMI',
            'category_label' => 'Kompetisi',
            'icon' => 'trophy',
            'desc' => 'Akses jadwal turnamen bergengsi, pendaftaran online, dan pantau klasemen kompetisi resmi terpusat.',
        ],
        [
            'num' => '04',
            'prefix_title' => 'Pembayaran',
            'highlight_title' => 'SPP & KASIR',
            'category_label' => 'Operasional',
            'icon' => 'credit-card',
            'desc' => 'Bayar biaya pendaftaran atau SPP bulanan dengan berbagai metode instan (QRIS, VA Bank, & E-Wallet).',
        ],
        [
            'num' => '05',
            'prefix_title' => 'Sparing Match',
            'highlight_title' => 'ANTAR SSB',
            'category_label' => 'Uji Coba',
            'icon' => 'swords',
            'desc' => 'Temukan SSB lain untuk jadwal laga persahabatan dan latih tanding demi mengasah mental tanding anak.',
        ],
        [
            'num' => '06',
            'prefix_title' => 'Kabar & Berita',
            'highlight_title' => 'SEPAK BOLA',
            'category_label' => 'Edukasi',
            'icon' => 'newspaper',
            'desc' => 'Informasi terbaru seputar pembinaan sepak bola usia dini, tips nutrisi latihan, dan wawasan taktik.',
        ],
        [
            'num' => '07',
            'prefix_title' => 'Presensi &',
            'highlight_title' => 'ABSENSI DIGITAL',
            'category_label' => 'Presensi',
            'icon' => 'check-circle',
            'desc' => 'Catat kehadiran pemain di setiap sesi latihan secara digital, akurat, dan langsung terpantau wali murid.',
        ],
        [
            'num' => '08',
            'prefix_title' => 'Catatan Disiplin &',
            'highlight_title' => 'FAIR PLAY',
            'category_label' => 'Karakter',
            'icon' => 'shield-exclamation',
            'desc' => 'Dokumentasikan riwayat kartu dan indisipliner sebagai bahan evaluasi kedisiplinan dan karakter atlet.',
        ],
        [
            'num' => '09',
            'prefix_title' => 'Prestasi &',
            'highlight_title' => 'AWARDS SSB',
            'category_label' => 'Prestasi',
            'icon' => 'sparkles',
            'desc' => 'Showcase trofi, piagam, dan rekam jejak gelar juara SSB untuk menginspirasi semangat juang talenta muda.',
        ],
        [
            'num' => '10',
            'prefix_title' => 'Official Store',
            'highlight_title' => 'MERCHANDISE',
            'category_label' => 'Store',
            'icon' => 'shopping-bag',
            'desc' => 'Beli jersey resmi, sepatu bola, perlengkapan tanding, dan merchandise akademi favorit langsung dari platform.',
        ],
    ];
@endphp

<section
    id="fitur"
    class="landing-reveal scroll-mt-28 relative z-20 bg-gradient-to-b from-white via-[#F4F8FC] to-white pt-16 pb-20 sm:pt-20 sm:pb-28 md:pt-24 overflow-hidden"
    data-landing-reveal
>
    {{-- Ambient Decorative Lighting Background --}}
    <div class="pointer-events-none absolute inset-0 -z-10 overflow-hidden opacity-50">
        <div class="absolute -top-40 left-1/4 size-96 rounded-full bg-blue-100/50 blur-3xl"></div>
        <div class="absolute top-1/2 -right-20 size-96 rounded-full bg-rose-100/40 blur-3xl"></div>
        <div class="absolute -bottom-20 left-1/3 size-80 rounded-full bg-indigo-100/30 blur-3xl"></div>
    </div>

    {{-- SECTION 3: SKY + CLOUD CANOPY (Feathered Top & Bottom) --}}
    <x-marketing.headline-clouds variant="light" class="pointer-events-none absolute top-0 inset-x-0 h-[520px] sm:h-[580px] md:h-[640px] z-0" />

    <div class="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        {{-- Section Header --}}
        <div class="relative text-center max-w-3xl mx-auto py-2" data-headline-reveal>
            <div class="relative z-10">
                {{-- Eyebrow Badge --}}
                <x-marketing.brush-badge text="Fitur Ekosistem Unggulan" class="mb-4" />

                {{-- Headline 1 --}}
                <h2 class="reveal-title text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-[#172033] leading-[1.15]">
                    <span class="headline-line block overflow-hidden">
                        <span class="headline-line-inner block">Ekosistem Digital</span>
                    </span>
                    <span class="headline-line block overflow-hidden mt-1">
                        <span class="headline-line-inner block bg-gradient-to-r from-[#293B91] via-[#6B2C5C] to-[#C91D2E] bg-clip-text text-transparent headline-gradient-shimmer">
                            Sepak Bola Terlengkap
                        </span>
                    </span>
                </h2>

                {{-- Headline 2 --}}
                <p class="reveal-subtitle mt-5 text-base sm:text-lg text-slate-600 leading-relaxed font-medium">
                    Nikmati kemudahan layanan manajemen sepak bola terpadu—dari konsultasi kurikulum SSB, pemantauan rapor pemain, hingga pendaftaran turnamen bergengsi dalam satu platform.
                </p>
            </div>
        </div>

        {{-- 10 Features Cards Grid: Exactly 5 per row on desktop (2 Rows x 5 Columns) --}}
        <div class="reveal-content mt-12 sm:mt-16 grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4 sm:gap-5 pt-4">
            @foreach ($features as $f)
                <div class="group relative flex flex-col justify-between">
                    {{-- Floating Red Hexagon Badge overlapping top-left --}}
                    <div class="absolute -top-3.5 left-5 z-20 flex size-11 items-center justify-center drop-shadow-[0_4px_8px_rgba(201,29,46,0.35)] transition-transform duration-300 group-hover:scale-110 group-hover:-rotate-3">
                        {{-- 6-Sided Hexagon SVG --}}
                        <svg class="absolute inset-0 size-full" viewBox="0 0 48 54" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M24 2 L45 14 L45 40 L24 52 L3 40 L3 14 Z" fill="#C91D2E" stroke="#E13547" stroke-width="1.5" stroke-linejoin="round"/>
                        </svg>

                        {{-- White Line Icon inside Hexagon matching feature --}}
                        <div class="relative z-10 text-white flex items-center justify-center">
                            @if ($f['icon'] === 'target')
                                {{-- Target / Bullseye with Arrow --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <circle cx="12" cy="12" r="8" stroke="currentColor" stroke-width="2" />
                                    <circle cx="12" cy="12" r="4.5" stroke="currentColor" stroke-width="1.8" />
                                    <circle cx="12" cy="12" r="1.5" fill="currentColor" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m15.5 8.5 4-4m0 0h-3.5m3.5 0v3.5" />
                                </svg>
                            @elseif ($f['icon'] === 'building')
                                {{-- Building / Academy --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.333M4.5 21V10.333M4.5 21h15" />
                                </svg>
                            @elseif ($f['icon'] === 'trophy')
                                {{-- Trophy Championship Cup --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 18.75h-9m9 0a3 3 0 0 1 3 3h-15a3 3 0 0 1 3-3m9 0v-3.375c0-.621-.504-1.125-1.125-1.125h-.871M7.5 18.75v-3.375c0-.621.504-1.125 1.125-1.125h.872m5.003 0H9.497m5.003 0A6.75 6.75 0 0 0 18 8.625V5.25H6v3.375a6.75 6.75 0 0 0 3.497 5.625M18 5.25V3.75a1.5 1.5 0 0 0-1.5-1.5h-9a1.5 1.5 0 0 0-1.5 1.5v1.5m12 0h2.25a2.25 2.25 0 0 1 2.25 2.25v.75a4.5 4.5 0 0 1-4.5 4.5H18m-12-7.5H3.75A2.25 2.25 0 0 0 1.5 7.5v.75a4.5 4.5 0 0 0 4.5 4.5H6" />
                                </svg>
                            @elseif ($f['icon'] === 'credit-card')
                                {{-- Payment Card --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-6 4.5h16.5a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5H4.5A2.25 2.25 0 0 0 2.25 6.75v10.5A2.25 2.25 0 0 0 4.5 21Z" />
                                </svg>
                            @elseif ($f['icon'] === 'swords')
                                {{-- Sparing / Match VS --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.362 5.214A8.252 8.252 0 0 1 12 21 8.25 8.25 0 0 1 6.038 7.047 8.287 8.287 0 0 0 9 9.601a8.983 8.983 0 0 1 3.361-6.867 8.21 8.21 0 0 0 3 2.48Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 18a3.75 3.75 0 0 0 .495-7.468 5.99 5.99 0 0 0-1.925 3.547 5.975 5.975 0 0 1-2.133-1.001A3.75 3.75 0 0 0 12 18Z" />
                                </svg>
                            @elseif ($f['icon'] === 'newspaper')
                                {{-- News / Article --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 0 1-2.25 2.25M16.5 7.5V18a2.25 2.25 0 0 0 2.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 0 0 2.25 2.25h13.5M6 7.5h3v3H6v-3Z" />
                                </svg>
                            @elseif ($f['icon'] === 'check-circle')
                                {{-- Attendance Check --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            @elseif ($f['icon'] === 'shield-exclamation')
                                {{-- Fair Play / Discipline Shield --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0-10.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.75c0 5.592 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.57-.598-3.75h-.152c-3.196 0-6.1-1.25-8.25-3.286Zm0 13.036h.008v.008H12v-.008Z" />
                                </svg>
                            @elseif ($f['icon'] === 'sparkles')
                                {{-- Awards & Medals --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456ZM16.894 20.567 16.5 21.75l-.394-1.183a2.25 2.25 0 0 0-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 0 0 1.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 0 0 1.423 1.423l1.183.394-1.183.394a2.25 2.25 0 0 0-1.423 1.423Z" />
                                </svg>
                            @elseif ($f['icon'] === 'shopping-bag')
                                {{-- Official Store --}}
                                <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                                </svg>
                            @endif
                        </div>
                    </div>

                    {{-- Clean White Card Container with Royal Blue Interactive Hover/Touch Transition --}}
                    <div class="relative rounded-2xl bg-white border border-slate-200/90 pt-8 pb-5 px-4.5 sm:px-5 shadow-md shadow-slate-200/50 transition-all duration-300 hover:-translate-y-1.5 group-hover:bg-gradient-to-br group-hover:from-[#293B91] group-hover:to-[#17235C] group-hover:border-blue-400/40 group-hover:shadow-[0_16px_36px_rgba(41,59,145,0.28)] flex flex-col justify-between h-full overflow-hidden cursor-pointer active:scale-[0.98]">
                        {{-- Subtle Watermark Number at Top-Right --}}
                        <div class="absolute top-3.5 right-4 font-mono text-lg font-black text-slate-100 group-hover:text-white/15 transition-colors select-none">
                            {{ $f['num'] }}
                        </div>

                        <div>
                            {{-- Two-Tone Headline: Prefix (Dark -> White) + Highlight (Red -> Amber) --}}
                            <h3 class="text-sm sm:text-base font-bold text-[#172033] tracking-tight leading-snug">
                                <span class="transition-colors duration-200 group-hover:text-white">{{ $f['prefix_title'] }}</span>
                                <span class="font-athletic font-extrabold text-[#C91D2E] group-hover:text-amber-300 uppercase tracking-wide block mt-0.5 transition-colors duration-200">{{ $f['highlight_title'] }}</span>
                            </h3>

                            {{-- Description Paragraph --}}
                            <p class="mt-2.5 text-xs text-slate-600 group-hover:text-blue-100 leading-relaxed font-normal transition-colors duration-200">
                                {{ $f['desc'] }}
                            </p>
                        </div>

                        {{-- Card Footer Category Pill --}}
                        <div class="mt-4 pt-2.5 border-t border-slate-100 group-hover:border-white/15 flex items-center justify-between text-[10px] text-slate-400 group-hover:text-blue-200 transition-colors duration-200">
                            <span class="font-semibold text-slate-400 group-hover:text-blue-200 transition-colors duration-200">{{ $f['category_label'] }}</span>
                            <span class="font-bold text-[#293B91] group-hover:text-white opacity-0 -translate-x-1 group-hover:opacity-100 group-hover:translate-x-0 transition-all duration-200 inline-flex items-center gap-1">
                                Pelajari <span aria-hidden="true">&rarr;</span>
                            </span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Interactive CTA Bottom Banner with Bright Photo Background --}}
        <div class="group relative mt-16 sm:mt-20 overflow-hidden rounded-3xl sm:rounded-[2.5rem] p-8 sm:p-12 text-white shadow-2xl border border-slate-700/60 flex flex-col md:flex-row items-center justify-between gap-6">
            {{-- Background Photo with Bright, Non-Dark Treatment --}}
            <div class="absolute inset-0 z-0">
                <img
                    src="{{ asset('images/champion.png') }}"
                    alt="Juara Garuda International Cup"
                    class="size-full object-cover transition-transform duration-700 ease-out group-hover:scale-105"
                    style="object-position: center 52%;"
                >
                {{-- Balanced soft gradient: preserves bright photo visibility while keeping left-side text crisp --}}
                <div class="absolute inset-0 bg-gradient-to-r from-slate-950/80 via-slate-950/40 via-50% to-transparent transition-opacity duration-300"></div>
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950/50 via-transparent to-black/20"></div>
            </div>

            <div class="relative z-10 text-center md:text-left max-w-xl">
                <span class="inline-block text-xs font-bold uppercase tracking-wider text-amber-300 mb-2 drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]">
                    Siap Mengembangkan Akademi Sepak Bola Anda?
                </span>
                <h3 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold tracking-tight text-white drop-shadow-[0_2px_8px_rgba(0,0,0,0.85)]">
                    Gabung dengan Ratusan SSB & Ribuan Siswa di LTS
                </h3>
                <p class="mt-2.5 text-xs sm:text-sm text-slate-100 leading-relaxed font-medium drop-shadow-[0_1px_4px_rgba(0,0,0,0.8)]">
                    Nikmati kemudahan seluruh 10 fitur di atas hanya dalam satu ekosistem terpadu.
                </p>
            </div>

            <div class="relative z-10 shrink-0">
                <a
                    href="{{ url('/app/login') }}"
                    class="inline-flex items-center justify-center gap-2 rounded-2xl bg-gradient-to-r from-[#293B91] to-[#1E2B6B] hover:from-[#C91D2E] hover:to-[#A31624] px-8 py-3.5 text-xs sm:text-sm font-bold text-white shadow-xl shadow-blue-900/50 hover:shadow-red-900/50 hover:scale-105 active:scale-95 transition-all duration-300 cursor-pointer border border-white/25 backdrop-blur-xs"
                >
                    <span>Daftarkan Akademi Sekarang</span>
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                    </svg>
                </a>
            </div>
        </div>
    </div>
</section>
