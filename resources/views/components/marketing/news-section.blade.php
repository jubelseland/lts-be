@props(['articles'])

<section id="news" class="landing-reveal relative overflow-hidden bg-[#F8FAFC]/80 py-20 sm:py-28" data-landing-reveal>
    <x-marketing.headline-clouds variant="light" class="pointer-events-none absolute inset-x-0 top-0 z-0 h-[480px] sm:h-[540px] md:h-[580px]" />
    <div class="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-3xl py-2 text-center" data-headline-reveal>
            <div class="mb-4 inline-flex items-center gap-2 rounded-full border border-[#293B91]/15 bg-gradient-to-r from-[#293B91]/10 via-[#293B91]/5 to-[#C91D2E]/10 px-4 py-1.5 shadow-2xs">
                <svg class="size-4 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 7.5h1.5m-1.5 3h1.5m-7.5 3h7.5m-7.5 3h7.5m3-9h3.375c.621 0 1.125.504 1.125 1.125V18a2.25 2.25 0 0 1-2.25 2.25M16.5 7.5V18a2.25 2.25 0 0 0 2.25 2.25M16.5 7.5V4.875c0-.621-.504-1.125-1.125-1.125H4.125C3.504 3.75 3 4.254 3 4.875V18a2.25 2.25 0 0 0 2.25 2.25h13.5M6 7.5h3v3H6v-3Z" /></svg>
                <span class="bg-gradient-to-r from-[#293B91] to-[#C91D2E] bg-clip-text text-xs font-extrabold uppercase tracking-widest text-transparent">Kabar & Berita Terkini</span>
            </div>
            <h2 class="text-balance text-3xl font-extrabold leading-[1.15] tracking-tight text-[#172033] sm:text-4xl md:text-5xl">BERITA & ARTIKEL <span class="bg-gradient-to-r from-[#293B91] via-[#6B2C5C] to-[#C91D2E] bg-clip-text text-transparent">SEPAK BOLA</span></h2>
            <p class="mt-5 text-base font-medium leading-relaxed text-slate-600 sm:text-lg">Informasi dan cerita terbaru dari Liga TopSkor.</p>
        </div>

        @if ($articles->isNotEmpty())
            <div class="mt-12 grid grid-cols-1 gap-6 sm:mt-16 md:grid-cols-2 lg:grid-cols-3 lg:gap-8">
                @foreach ($articles as $article)
                    <x-marketing.news-card :article="$article" />
                @endforeach
            </div>
        @else
            <div class="mt-12 rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center shadow-xs sm:mt-16">
                <h3 class="text-lg font-bold text-[#172033]">Belum ada berita yang diterbitkan.</h3>
                <p class="mt-2 text-sm text-slate-600">Berita baru dari Liga TopSkor akan tampil di halaman ini.</p>
            </div>
        @endif

        <div class="mt-9 text-center">
            <a href="{{ route('news.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-[#293B91]/20 bg-white px-6 py-2.5 text-sm font-bold text-[#293B91] transition-colors hover:bg-[#E8EEFF] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Semua berita</a>
        </div>
    </div>
</section>
