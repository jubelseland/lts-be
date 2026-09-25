@php
    $articles = \App\Support\NewsArticles::all();
@endphp

{{-- SECTION 5: BERITA & ARTIKEL (SEAMLESS GRADIENT BLEND) --}}
<section
    id="news"
    class="landing-reveal scroll-mt-28 relative z-40 bg-gradient-to-b from-white via-[#F4F8FC] to-white py-20 sm:py-28 overflow-hidden"
    data-landing-reveal
>
    {{-- SECTION 5: SKY + CLOUD CANOPY (Feathered Top & Bottom) --}}
    <x-marketing.headline-clouds variant="light" class="pointer-events-none absolute top-0 inset-x-0 h-[520px] sm:h-[580px] md:h-[640px] z-0" />

    <div class="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        {{-- Section Header --}}
        <div class="relative text-center max-w-3xl mx-auto py-2" data-headline-reveal>
            <div class="relative z-10">
                {{-- Eyebrow Badge --}}
                <x-marketing.brush-badge text="Kabar & Berita Terkini" class="mb-4" />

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
                    <a
                        href="{{ route('news.detail', $article['slug']) }}"
                        class="block relative h-52 sm:h-56 w-full overflow-hidden bg-slate-100"
                        aria-label="{{ $article['title'] }}"
                    >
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
                    </a>

                    {{-- Card Body --}}
                    <div class="flex-1 flex flex-col p-6 sm:p-7">
                        <div class="flex items-center gap-2 text-xs font-semibold text-slate-400 mb-3">
                            <span>{{ $article['date'] }}</span>
                            <span>•</span>
                            <span>{{ $article['read_time'] }}</span>
                        </div>

                        <h3 class="text-lg sm:text-xl font-bold text-[#172033] leading-snug group-hover:text-[#293B91] transition-colors line-clamp-2">
                            <a href="{{ route('news.detail', $article['slug']) }}">
                                {{ $article['title'] }}
                            </a>
                        </h3>

                        <p class="mt-3 text-sm text-slate-600 leading-relaxed line-clamp-3">
                            {{ $article['summary'] }}
                        </p>

                        {{-- Card Action Footer --}}
                        <div class="mt-auto pt-6 border-t border-slate-100 flex items-center justify-between">
                            <a
                                href="{{ route('news.detail', $article['slug']) }}"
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
