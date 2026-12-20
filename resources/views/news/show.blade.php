@extends('layouts.marketing')

@section('meta_title', $metaTitle)
@section('meta_description', $metaDescription ?? $article->excerpt ?? '')
@section('canonical_url', $canonicalUrl)
@section('og_type', 'article')
@section('page_fonts')
    <link
        href="https://fonts.googleapis.com/css2?family=Lora:wght@500;600;700&amp;display=swap"
        rel="stylesheet"
    >
@endsection
@if ($isPreview ?? false)
    @section('meta_robots', 'noindex,nofollow')
@endif
@if ($metaImage)
    @section('meta_image', $metaImage)
@endif

@section('content')
    <x-marketing.header />
    <main id="main-content" class="min-h-screen bg-[#F3F4F6] pb-16 pt-24 text-[#18202C] sm:pt-28"
        x-data="{
            copied: false,
            activeSection: @js($sections[0]['id'] ?? ''),
            readingProgress: 0,
            articleSections: [],
            scrollFrame: null,
            init() {
                this.articleSections = Array.from(this.$el.querySelectorAll('[data-article-section]'));
                this.updateActiveSection();
                this.updateProgress();
                this.scrollListener = () => {
                    this.updateProgress();

                    if (this.scrollFrame !== null) return;

                    this.scrollFrame = window.requestAnimationFrame(() => {
                        this.updateActiveSection();
                        this.scrollFrame = null;
                    });
                };
                this.resizeListener = () => this.updateActiveSection();
                window.addEventListener('scroll', this.scrollListener, { passive: true });
                window.addEventListener('resize', this.resizeListener, { passive: true });
            },
            updateActiveSection() {
                if (this.articleSections.length === 0) return;

                const marker = Math.min(window.innerHeight * 0.3, 240);
                let currentSection = this.articleSections[0];

                for (const section of this.articleSections) {
                    if (section.getBoundingClientRect().top > marker) break;
                    currentSection = section;
                }

                const reachedPageEnd = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2;
                this.activeSection = reachedPageEnd
                    ? this.articleSections[this.articleSections.length - 1].id
                    : currentSection.id;
            },
            updateProgress() {
                const available = document.documentElement.scrollHeight - window.innerHeight;
                this.readingProgress = available > 0 ? Math.min(100, Math.round((window.scrollY / available) * 100)) : 0;
            },
            async copyUrl() {
                try {
                    await navigator.clipboard.writeText(window.location.href);
                } catch {
                    const input = document.createElement('textarea');
                    input.value = window.location.href;
                    input.style.position = 'fixed';
                    input.style.opacity = '0';
                    document.body.appendChild(input);
                    input.select();
                    document.execCommand('copy');
                    input.remove();
                }
                this.copied = true;
                window.setTimeout(() => this.copied = false, 1800);
            },
            destroy() {
                window.removeEventListener('scroll', this.scrollListener);
                window.removeEventListener('resize', this.resizeListener);
                if (this.scrollFrame !== null) window.cancelAnimationFrame(this.scrollFrame);
            }
        }"
    >
        <div class="pointer-events-none fixed inset-x-0 top-0 z-[60] h-1 bg-slate-200/70" aria-hidden="true">
            <div class="h-full bg-gradient-to-r from-[#293B91] to-[#C91D2E]" :style="`width: ${readingProgress}%`"></div>
        </div>

        <div class="mx-auto max-w-[1320px] bg-white px-4 py-7 sm:px-7 sm:py-9 lg:px-12">
            @if ($isPreview ?? false)
                <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm font-semibold text-amber-950" role="status">
                    Pratinjau CMS. Halaman ini hanya dapat dibuka oleh tim LTS; draf tidak tampil untuk publik.
                </div>
            @endif
            <nav class="mb-6 flex flex-wrap items-center gap-2 text-sm font-medium text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="transition-colors hover:text-[#C91D2E]">Beranda</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('news.index') }}" class="transition-colors hover:text-[#C91D2E]">Berita</a>
                @if ($article->category)
                    <span aria-hidden="true">/</span>
                    @if ($article->category->is_active)
                        <a href="{{ route('news.category', ['slug' => $article->category->slug]) }}" class="hover:text-[#293B91]">{{ $article->category->name }}</a>
                    @else
                        <span>{{ $article->category->name }}</span>
                    @endif
                @endif
                <span aria-hidden="true">/</span>
                <span class="max-w-xs truncate text-slate-400 sm:max-w-md" aria-current="page">{{ $article->title }}</span>
            </nav>

            <div class="grid grid-cols-1 items-start gap-8 lg:grid-cols-12 lg:gap-10">
                <article class="min-w-0 space-y-8 sm:space-y-10 lg:col-span-8">
                    <header class="space-y-5">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-medium text-slate-500 sm:text-sm">
                            @if ($article->category)
                                <span class="font-bold text-[#C91D2E]">{{ $article->category->name }}</span>
                                <span class="size-1 rounded-full bg-slate-300" aria-hidden="true"></span>
                            @endif
                            <time datetime="{{ $article->published_at?->toIso8601String() }}">{{ $article->published_at?->timezone(\App\Support\TenantTimezone::DEFAULT)->locale('id')->translatedFormat('d F Y') }}</time>
                        </div>
                        <h1 class="max-w-4xl text-balance font-editorial text-[2.25rem] font-bold leading-[1.12] tracking-[-0.035em] text-[#20252D] sm:text-5xl lg:text-[3.25rem]">{{ $article->title }}</h1>
                        @if ($article->excerpt)
                            <p class="max-w-[66ch] text-pretty text-base leading-7 text-slate-600 sm:text-lg sm:leading-8">{{ $article->excerpt }}</p>
                        @endif

                        <div class="flex flex-wrap items-center justify-between gap-4 border-y border-slate-200 py-4">
                            <div class="flex items-center gap-3">
                                @php($authorAvatarUrl = $article->getFirstMediaUrl('author-avatar'))
                                @if ($authorAvatarUrl)
                                    <img src="{{ $authorAvatarUrl }}" alt="" width="44" height="44" class="size-11 shrink-0 rounded-full border-2 border-white object-cover shadow-sm">
                                @else
                                    <div class="flex size-11 shrink-0 items-center justify-center rounded-full border-2 border-white bg-[#293B91]/10 text-sm font-extrabold text-[#293B91] shadow-sm" aria-hidden="true">
                                        {{ mb_strtoupper(mb_substr($article->author_display_name ?: $article->author?->name ?: 'L', 0, 1)) }}
                                    </div>
                                @endif
                                <div>
                                    <p class="text-sm font-bold text-[#172033]">{{ $article->author_display_name ?: $article->author?->name ?: 'Redaksi Liga TopSkor' }}</p>
                                    <p class="text-xs text-slate-500">{{ $article->author_role ?: 'Redaksi Liga TopSkor' }}</p>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-3 text-xs font-medium text-slate-500 sm:gap-4 sm:text-sm">
                                <span>{{ $readingTimeMinutes }} menit baca</span>
                            </div>
                            <button type="button" @click="copyUrl()" class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-[#293B91]/40 hover:text-[#293B91] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]" aria-label="Salin URL artikel">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" /></svg>
                                <span x-text="copied ? 'Tersalin!' : 'Salin tautan'">Salin tautan</span>
                            </button>
                        </div>
                    </header>

                    @php($heroUrl = $article->getFirstMediaUrl('hero'))
                    @if ($heroUrl)
                        <figure>
                            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 shadow-lg sm:rounded-3xl">
                                <img src="{{ $heroUrl }}" alt="{{ $article->hero_alt_text ?: $article->title }}" width="1600" height="900" fetchpriority="high" class="aspect-[16/9] w-full object-cover">
                            </div>
                            @if ($article->hero_caption)
                                <figcaption class="mt-2.5 text-sm italic text-slate-500">{{ $article->hero_caption }}</figcaption>
                            @endif
                        </figure>
                    @endif

                    @if (filled($article->stats))
                        <section class="grid grid-cols-2 gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-4 sm:gap-4" aria-label="Fakta utama artikel">
                            @foreach ($article->stats as $stat)
                                @if (filled($stat['value'] ?? null) && filled($stat['label'] ?? null))
                                    <div class="rounded-xl border border-slate-100 bg-slate-50/80 p-3 text-center">
                                        <p class="text-base font-extrabold text-[#293B91] sm:text-lg">{{ $stat['value'] }}</p>
                                        <p class="mt-0.5 text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $stat['label'] }}</p>
                                    </div>
                                @endif
                            @endforeach
                        </section>
                    @endif

                    @if ($keyTakeaways !== [])
                        <section class="rounded-2xl border border-[#293B91]/20 bg-gradient-to-br from-[#293B91]/5 via-white to-[#C91D2E]/5 p-6 shadow-sm sm:p-7" aria-labelledby="article-takeaways">
                            <h2 id="article-takeaways" class="mb-4 flex items-center gap-2 text-lg font-extrabold text-[#172033]">
                                <span class="flex size-7 items-center justify-center rounded-lg bg-[#293B91] text-white" aria-hidden="true">✓</span>Poin Utama Artikel
                            </h2>
                            <ul class="space-y-3">
                                @foreach ($keyTakeaways as $point)
                                        <li class="flex items-start gap-3 text-sm leading-relaxed text-slate-700 sm:text-base"><span class="mt-0.5 font-bold text-[#293B91]" aria-hidden="true">✓</span><span>{{ $point }}</span></li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    @foreach ($sections as $section)
                        <section id="{{ $section['id'] }}" data-article-section class="scroll-mt-32">
                            <h2 class="mb-4 flex items-start gap-2 text-xl font-extrabold tracking-tight text-[#172033] sm:text-2xl md:text-3xl">
                                <span class="mt-2.5 size-2 shrink-0 rounded-full bg-[#C91D2E]" aria-hidden="true"></span><span>{{ $section['heading'] }}</span>
                            </h2>
                            <div class="cms-rich-content max-w-[72ch] break-words text-pretty text-base leading-8 text-slate-700 sm:text-lg [&_blockquote]:my-6 [&_blockquote]:border-l-4 [&_blockquote]:border-[#293B91] [&_blockquote]:pl-5 [&_h3]:mb-3 [&_h3]:mt-8 [&_h3]:text-xl [&_h3]:font-bold [&_h3]:text-[#172033] [&_li]:ml-6 [&_li]:list-disc [&_ol_li]:list-decimal [&_p]:mb-5 [&_ul]:mb-5 [&_ol]:mb-5 [&_a]:font-semibold [&_a]:text-[#293B91] [&_a]:underline [&_img]:my-6 [&_img]:h-auto [&_img]:max-w-full">{{ $section['body'] }}</div>
                            @if ($section['quote_text'])
                                <blockquote class="my-6 rounded-2xl border border-slate-200 bg-slate-50/70 p-5 shadow-sm">
                                    <p class="text-base font-semibold italic leading-snug text-[#172033] sm:text-lg">“{{ $section['quote_text'] }}”</p>
                                    @if ($section['quote_author'])<cite class="mt-3 block text-xs font-bold uppercase tracking-wider text-slate-500 not-italic">— {{ $section['quote_author'] }}</cite>@endif
                                </blockquote>
                            @endif
                        </section>
                    @endforeach

                    @if ($sections === [] && $contentHtml)
                        <div class="cms-rich-content max-w-[72ch] break-words text-pretty text-base leading-8 text-slate-700 sm:text-lg [&_h2]:mb-4 [&_h2]:mt-10 [&_h2]:text-2xl [&_h2]:font-extrabold [&_h2]:text-[#172033] [&_p]:mb-5">{{ $contentHtml }}</div>
                    @endif

                    @if (filled($article->tags))
                        <section class="border-t border-slate-200 pt-6" aria-label="Topik artikel">
                            <h2 class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-400">Topik & kata kunci</h2>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($article->tags as $tag)
                                    @if (filled($tag))<span class="inline-flex rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700">#{{ ltrim($tag, '#') }}</span>@endif
                                @endforeach
                            </div>
                        </section>
                    @endif

                    <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
                        <p class="text-sm font-bold text-[#172033]">Bagikan artikel ini ke tim dan komunitas Anda.</p>
                        <button type="button" @click="copyUrl()" class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full bg-[#293B91] px-5 text-sm font-bold text-white transition hover:bg-[#1E2A68] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                            <span x-text="copied ? 'Tautan tersalin!' : 'Salin tautan'">Salin tautan</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-4 pt-2 sm:grid-cols-2">
                        @if ($previousArticle)
                            <a href="{{ route('news.detail', ['slug' => $previousArticle->slug]) }}" class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-[#293B91] hover:shadow-md">
                                <span class="mb-1.5 text-xs font-bold uppercase tracking-wider text-[#293B91]">← Artikel sebelumnya</span>
                                <span class="line-clamp-2 text-sm font-bold text-[#172033] group-hover:text-[#293B91]">{{ $previousArticle->title }}</span>
                            </a>
                        @endif
                        @if ($nextArticle)
                            <a href="{{ route('news.detail', ['slug' => $nextArticle->slug]) }}" class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-5 text-right shadow-sm transition hover:border-[#293B91] hover:shadow-md sm:ml-auto sm:w-full">
                                <span class="mb-1.5 text-xs font-bold uppercase tracking-wider text-[#293B91]">Artikel selanjutnya →</span>
                                <span class="line-clamp-2 text-sm font-bold text-[#172033] group-hover:text-[#293B91]">{{ $nextArticle->title }}</span>
                            </a>
                        @endif
                    </div>
                </article>

                <aside class="space-y-6 lg:sticky lg:top-24 lg:col-span-4">
                    @if ($sections !== [])
                        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="article-toc-title">
                            <h2 id="article-toc-title" class="mb-4 flex items-center gap-2 border-b border-slate-100 pb-3 text-sm font-extrabold uppercase tracking-wider text-[#172033]"><span class="text-lg text-[#293B91]" aria-hidden="true">☰</span>Daftar isi artikel</h2>
                            <nav class="space-y-1.5" aria-label="Daftar isi artikel">
                                @foreach ($sections as $section)
                                    <a href="#{{ $section['id'] }}" @click="activeSection = '{{ $section['id'] }}'" :aria-current="activeSection === '{{ $section['id'] }}' ? 'location' : null" :class="activeSection === '{{ $section['id'] }}' ? 'border-l-2 border-[#293B91] bg-[#293B91]/10 pl-3 font-bold text-[#293B91]' : 'border-l-2 border-transparent pl-3 text-slate-600 hover:bg-slate-50 hover:text-[#293B91]'" class="block rounded-r-lg py-2 text-sm transition">{{ $section['heading'] }}</a>
                                @endforeach
                            </nav>
                        </section>
                    @endif

                    @if ($relatedArticles->isNotEmpty())
                        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" aria-labelledby="related-articles-title">
                            <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                                <h2 id="related-articles-title" class="text-sm font-extrabold uppercase tracking-wider text-[#172033]">Berita terkait</h2>
                                <a href="{{ route('news.index') }}" class="text-xs font-bold text-[#293B91] hover:underline">Lihat semua</a>
                            </div>
                            <div class="space-y-4">
                                @foreach ($relatedArticles as $relatedArticle)
                                    @php($relatedImage = $relatedArticle->getFirstMediaUrl('hero'))
                                    <article class="group flex items-start gap-3.5">
                                        <a href="{{ route('news.detail', ['slug' => $relatedArticle->slug]) }}" class="block size-18 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                                            @if ($relatedImage)<img src="{{ $relatedImage }}" alt="{{ $relatedArticle->hero_alt_text ?: $relatedArticle->title }}" loading="lazy" class="size-full object-cover transition-transform duration-300 group-hover:scale-105">@endif
                                        </a>
                                        <div class="min-w-0 flex-1">
                                            @if ($relatedArticle->category)<span class="mb-1 inline-block rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-[#293B91]">{{ $relatedArticle->category->name }}</span>@endif
                                            <h3 class="line-clamp-2 text-sm font-bold leading-snug text-[#172033] transition group-hover:text-[#293B91]"><a href="{{ route('news.detail', ['slug' => $relatedArticle->slug]) }}">{{ $relatedArticle->title }}</a></h3>
                                            <time datetime="{{ $relatedArticle->published_at?->toIso8601String() }}" class="mt-1 block text-xs text-slate-400">{{ $relatedArticle->published_at?->timezone(\App\Support\TenantTimezone::DEFAULT)->locale('id')->translatedFormat('d F Y') }}</time>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    <section class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#293B91] to-[#151D45] p-6 text-white shadow-lg">
                        <span class="mb-3 inline-block rounded-full bg-white/20 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-widest">Ekosistem Liga TopSkor</span>
                        <h2 class="mb-2 text-lg font-extrabold leading-snug">Daftarkan Akademi SSB Anda</h2>
                        <p class="mb-4 text-sm leading-relaxed text-white/80">Nikmati kemudahan rapor digital, manajemen siswa terpadu, dan akses resmi turnamen nasional.</p>
                        <a href="{{ url('/gabung-ssb') }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-full bg-[#C91D2E] px-4 text-sm font-bold text-white transition hover:bg-[#a81524]">Bergabung bersama LTS →</a>
                    </section>
                </aside>
            </div>
        </div>
    </main>
    <x-marketing.footer />
@endsection
