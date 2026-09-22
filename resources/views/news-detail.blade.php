@extends('layouts.marketing')

@section('content')
    <x-marketing.header />

    <main
        id="main-content"
        class="min-h-screen bg-[#F8FAFC] text-[#172033] selection:bg-[#293B91] selection:text-white pt-24 md:pt-28 pb-20"
        x-data="{
            copied: false,
            readingProgress: 0,
            activeToc: 'pembuka',
            copyUrl() {
                const url = window.location.href;
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(url).then(() => {
                        this.copied = true;
                        setTimeout(() => this.copied = false, 2500);
                    });
                } else {
                    const el = document.createElement('textarea');
                    el.value = url;
                    document.body.appendChild(el);
                    el.select();
                    document.execCommand('copy');
                    document.body.removeChild(el);
                    this.copied = true;
                    setTimeout(() => this.copied = false, 2500);
                }
            },
            initScrollProgress() {
                const update = () => {
                    const winScroll = document.documentElement.scrollTop || document.body.scrollTop;
                    const height = document.documentElement.scrollHeight - document.documentElement.clientHeight;
                    this.readingProgress = height > 0 ? Math.min(100, Math.round((winScroll / height) * 100)) : 0;
                };
                window.addEventListener('scroll', update, { passive: true });
                update();

                // Observe sections for Table of Contents
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            this.activeToc = entry.target.id;
                        }
                    });
                }, { rootMargin: '-20% 0px -65% 0px', threshold: 0 });

                document.querySelectorAll('[data-article-section]').forEach(sec => observer.observe(sec));
            }
        }"
        x-init="initScrollProgress()"
    >
        {{-- Reading Progress Bar (Top of Screen) --}}
        <div class="fixed top-0 inset-x-0 z-[60] h-1 bg-slate-200/50 pointer-events-none">
            <div
                class="h-full bg-gradient-to-r from-[#293B91] via-[#C91D2E] to-amber-400 transition-all duration-150 ease-out"
                :style="'width: ' + readingProgress + '%'"
            ></div>
        </div>

        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            {{-- Breadcrumb Navigation --}}
            <nav class="flex items-center flex-wrap gap-2 text-xs sm:text-sm font-medium text-slate-500 mb-6" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="hover:text-[#293B91] transition-colors flex items-center gap-1">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                    </svg>
                    <span>Beranda</span>
                </a>
                <span>/</span>
                <a href="{{ route('home') }}#news" class="hover:text-[#293B91] transition-colors">
                    Berita & Artikel
                </a>
                <span>/</span>
                <span class="text-slate-700 font-semibold">{{ $article['category'] }}</span>
                <span>/</span>
                <span class="text-slate-400 truncate max-w-xs sm:max-w-md">{{ $article['title'] }}</span>
            </nav>

            {{-- 2-COLUMN EDITORIAL CONTENT GRID --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 lg:gap-12 items-start">
                {{-- MAIN COLUMN: HEADER, MEDIA, KEY TAKEAWAYS & FULL ARTICLE BODY --}}
                <div class="lg:col-span-8 space-y-8 sm:space-y-10">
                    {{-- Article Header / Hero --}}
                    <header class="space-y-4 sm:space-y-5">
                        {{-- Category Badge --}}
                        <div>
                            <span class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-xs font-bold shadow-xs border {{ $article['category_badge'] }}">
                                <span class="size-1.5 rounded-full {{ $article['category_theme'] === 'red' ? 'bg-[#C91D2E]' : ($article['category_theme'] === 'blue' ? 'bg-[#293B91]' : 'bg-emerald-600') }}"></span>
                                <span>{{ $article['category'] }}</span>
                            </span>
                        </div>

                        {{-- Main Title --}}
                        <h1 class="text-2xl sm:text-3xl md:text-4xl lg:text-4xl font-extrabold text-[#172033] tracking-tight leading-[1.2]">
                            {{ $article['title'] }}
                        </h1>

                        {{-- Subtitle / Summary --}}
                        <p class="text-base sm:text-lg text-slate-600 leading-relaxed font-normal">
                            {{ $article['summary'] }}
                        </p>

                        {{-- Author & Meta Info Bar --}}
                        <div class="flex flex-wrap items-center justify-between gap-4 py-4 border-y border-slate-200/80">
                            <div class="flex items-center gap-3">
                                <img
                                    src="{{ $article['author']['avatar'] }}"
                                    alt="{{ $article['author']['name'] }}"
                                    class="size-11 rounded-full object-cover border-2 border-white shadow-xs bg-white"
                                >
                                <div>
                                    <div class="text-sm font-bold text-[#172033]">
                                        {{ $article['author']['name'] }}
                                    </div>
                                    <div class="text-xs text-slate-500">
                                        {{ $article['author']['role'] }}
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center gap-4 text-xs font-medium text-slate-500">
                                <div class="flex items-center gap-1.5">
                                    <svg class="size-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                                    </svg>
                                    <time datetime="{{ $article['date_iso'] }}">{{ $article['date'] }}</time>
                                </div>
                                <span>•</span>
                                <div class="flex items-center gap-1.5">
                                    <svg class="size-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                    </svg>
                                    <span>{{ $article['read_time'] }}</span>
                                </div>
                            </div>

                            {{-- Share Buttons --}}
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-semibold text-slate-400 mr-1 hidden sm:inline">Bagikan:</span>
                                
                                {{-- WhatsApp --}}
                                <a
                                    href="https://api.whatsapp.com/send?text={{ rawurlencode($article['title'] . ' ' . url()->current()) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="size-8 rounded-full bg-emerald-50 text-emerald-600 hover:bg-emerald-600 hover:text-white flex items-center justify-center transition-all duration-200 shadow-2xs"
                                    title="Bagikan ke WhatsApp"
                                    aria-label="Bagikan ke WhatsApp"
                                >
                                    <svg class="size-4 fill-current" viewBox="0 0 24 24">
                                        <path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.82 9.82 0 0 0 12.04 2m.01 1.67c4.54 0 8.24 3.7 8.24 8.24 0 2.2-.86 4.27-2.42 5.82a8.19 8.19 0 0 1-5.82 2.42c-1.5 0-2.97-.4-4.26-1.16l-.3-.18-3.16.83.84-3.08-.2-.32a8.17 8.17 0 0 1-1.26-4.33c0-4.54 3.7-8.24 8.24-8.24m4.52 11.64c-.25-.13-1.47-.72-1.7-.81-.23-.08-.39-.13-.56.13-.17.25-.64.81-.79.97-.14.17-.29.19-.54.06-.25-.13-1.06-.39-2.02-1.25-.75-.67-1.26-1.5-1.4-1.75-.15-.25-.02-.39.11-.51.11-.11.25-.29.37-.44.13-.14.17-.25.25-.42.08-.17.04-.31-.02-.44-.06-.13-.56-1.34-.76-1.84-.2-.48-.41-.42-.56-.43h-.48c-.17 0-.44.06-.67.31-.23.25-.88.86-.88 2.1 0 1.24.9 2.44 1.03 2.61.13.17 1.77 2.7 4.29 3.79.6.26 1.07.41 1.44.53.6.19 1.15.16 1.58.1.48-.07 1.47-.6 1.68-1.18.21-.58.21-1.07.15-1.18-.06-.11-.23-.17-.48-.3"/>
                                    </svg>
                                </a>

                                {{-- X / Twitter --}}
                                <a
                                    href="https://twitter.com/intent/tweet?text={{ rawurlencode($article['title']) }}&url={{ rawurlencode(url()->current()) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="size-8 rounded-full bg-slate-100 text-slate-700 hover:bg-slate-900 hover:text-white flex items-center justify-center transition-all duration-200 shadow-2xs"
                                    title="Bagikan ke X"
                                    aria-label="Bagikan ke X"
                                >
                                    <svg class="size-3.5 fill-current" viewBox="0 0 24 24">
                                        <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/>
                                    </svg>
                                </a>

                                {{-- Copy Link Button --}}
                                <button
                                    type="button"
                                    @click="copyUrl()"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 transition-all shadow-2xs cursor-pointer"
                                    title="Salin Tautan"
                                    aria-label="Salin tautan artikel"
                                >
                                    <svg class="size-3.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.19 8.688a4.5 4.5 0 0 1 1.242 7.244l-4.5 4.5a4.5 4.5 0 0 1-6.364-6.364l1.757-1.757m13.35-.622 1.757-1.757a4.5 4.5 0 0 0-6.364-6.364l-4.5 4.5a4.5 4.5 0 0 0 1.242 7.244" />
                                    </svg>
                                    <span x-text="copied ? 'Tersalin!' : 'Salin'">Salin</span>
                                </button>
                            </div>
                        </div>
                    </header>

                    {{-- Featured Hero Image --}}
                    <div>
                        <div class="relative overflow-hidden rounded-2xl sm:rounded-3xl shadow-xl shadow-slate-200 border border-slate-200/80 bg-slate-900 aspect-[16/9] sm:aspect-[21/10]">
                            <img
                                src="{{ $article['image'] }}"
                                alt="{{ $article['title'] }}"
                                class="size-full object-cover object-center"
                                loading="eager"
                                fetchpriority="high"
                            >
                            <div class="absolute inset-0 bg-gradient-to-t from-black/50 via-transparent to-transparent pointer-events-none"></div>
                        </div>
                        @if (!empty($article['image_caption']))
                            <p class="mt-2.5 text-center sm:text-left text-xs text-slate-500 italic">
                                {{ $article['image_caption'] }}
                            </p>
                        @endif
                    </div>

                    {{-- Stat Highlights Strip --}}
                    @if (!empty($article['stats']))
                        <div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4 p-4 rounded-2xl bg-white border border-slate-200/90 shadow-sm">
                                @foreach ($article['stats'] as $stat)
                                    <div class="text-center p-3 rounded-xl bg-slate-50/80 border border-slate-100">
                                        <div class="text-base sm:text-lg font-extrabold text-[#293B91]">
                                            {{ $stat['value'] }}
                                        </div>
                                        <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider mt-0.5">
                                            {{ $stat['label'] }}
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Key Takeaways Callout Card --}}
                    @if (!empty($article['key_takeaways']))
                        <div>
                            <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#293B91]/5 via-white to-[#C91D2E]/5 border border-[#293B91]/20 p-6 sm:p-7 shadow-sm">
                                <div class="flex items-center gap-2 mb-4">
                                    <div class="size-7 rounded-lg bg-[#293B91] text-white flex items-center justify-center shadow-xs">
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m3.75 13.5 10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75Z" />
                                        </svg>
                                    </div>
                                    <h3 class="text-base sm:text-lg font-extrabold text-[#172033]">
                                        Poin Utama Artikel (Key Takeaways)
                                    </h3>
                                </div>
                                <ul class="space-y-2.5">
                                    @foreach ($article['key_takeaways'] as $point)
                                        <li class="flex items-start gap-3 text-sm text-slate-700 leading-relaxed">
                                            <svg class="size-5 text-[#293B91] shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                            </svg>
                                            <span>{{ $point }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif
                    @foreach ($article['content_sections'] as $section)
                        <section id="{{ $section['id'] }}" data-article-section class="scroll-mt-32">
                            <h2 class="text-xl sm:text-2xl md:text-3xl font-extrabold text-[#172033] tracking-tight mb-4 flex items-center gap-2">
                                <span class="size-2 rounded-full bg-[#C91D2E]"></span>
                                <span>{{ $section['heading'] }}</span>
                            </h2>

                            <div class="space-y-4 text-slate-700 leading-relaxed text-base sm:text-lg font-normal">
                                @foreach ($section['paragraphs'] as $para)
                                    <p>{{ $para }}</p>
                                @endforeach
                            </div>

                            {{-- Editorial Quote Callout if present in section --}}
                            @if (!empty($section['quote']))
                                <div class="my-6 relative pl-6 border-l-4 border-[#293B91] bg-white p-5 rounded-r-2xl shadow-xs border-y border-r border-slate-200/70">
                                    <svg class="size-7 text-[#293B91]/30 mb-2" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M14.017 21v-7.391c0-5.704 3.731-9.57 8.983-10.609l.995 2.151c-2.432.917-3.995 3.638-3.995 5.849h4v10h-9.983zm-14.017 0v-7.391c0-5.704 3.748-9.57 9-10.609l.996 2.151c-2.433.917-3.996 3.638-3.996 5.849h3.983v10h-9.983z"/>
                                    </svg>
                                    <p class="text-base sm:text-lg font-semibold text-[#172033] italic leading-snug">
                                        "{{ $section['quote']['text'] }}"
                                    </p>
                                    <div class="mt-2 text-xs font-bold text-slate-500 uppercase tracking-wider">
                                        — {{ $section['quote']['author'] }}
                                    </div>
                                </div>
                            @endif
                        </section>
                    @endforeach

                    {{-- Tags Strip --}}
                    @if (!empty($article['tags']))
                        <div class="pt-6 border-t border-slate-200">
                            <div class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">
                                Topik & Kata Kunci:
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($article['tags'] as $tag)
                                    <span class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 border border-slate-200 shadow-2xs hover:border-[#293B91] hover:text-[#293B91] transition-colors">
                                        #{{ $tag }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Bottom Share Bar --}}
                    <div class="p-6 rounded-2xl bg-white border border-slate-200/80 shadow-xs flex flex-wrap items-center justify-between gap-4">
                        <div class="font-bold text-sm text-[#172033]">
                            Suka dengan artikel ini? Bagikan ke tim dan komunitas Anda!
                        </div>
                        <div class="flex items-center gap-2">
                            <a
                                href="https://api.whatsapp.com/send?text={{ rawurlencode($article['title'] . ' ' . url()->current()) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 transition-colors shadow-xs"
                            >
                                <span>WhatsApp</span>
                            </a>
                            <a
                                href="https://twitter.com/intent/tweet?text={{ rawurlencode($article['title']) }}&url={{ rawurlencode(url()->current()) }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-bold bg-[#172033] text-white hover:bg-black transition-colors shadow-xs"
                            >
                                <span>X (Twitter)</span>
                            </a>
                            <button
                                type="button"
                                @click="copyUrl()"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-full text-xs font-bold bg-slate-100 text-slate-800 hover:bg-slate-200 transition-colors cursor-pointer"
                            >
                                <span x-text="copied ? 'Tautan Tersalin!' : 'Salin Tautan'">Salin Tautan</span>
                            </button>
                        </div>
                    </div>

                    {{-- Sequential Article Navigation (Prev & Next) --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-4">
                        @if (!empty($prevArticle))
                            <a
                                href="{{ route('news.detail', $prevArticle['slug']) }}"
                                class="group flex flex-col p-5 rounded-2xl bg-white border border-slate-200/80 shadow-xs hover:border-[#293B91] hover:shadow-md transition-all duration-200"
                            >
                                <span class="flex items-center gap-1 text-xs font-bold uppercase tracking-wider text-[#293B91] mb-1.5">
                                    <svg class="size-3.5 transition-transform duration-200 group-hover:-translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                                    </svg>
                                    <span>Artikel Sebelumnya</span>
                                </span>
                                <span class="text-sm font-bold text-[#172033] line-clamp-2 group-hover:text-[#293B91] transition-colors">
                                    {{ $prevArticle['title'] }}
                                </span>
                            </a>
                        @endif

                        @if (!empty($nextArticle))
                            <a
                                href="{{ route('news.detail', $nextArticle['slug']) }}"
                                class="group flex flex-col p-5 rounded-2xl bg-white border border-slate-200/80 shadow-xs hover:border-[#293B91] hover:shadow-md transition-all duration-200 text-right sm:ml-auto w-full"
                            >
                                <span class="flex items-center justify-end gap-1 text-xs font-bold uppercase tracking-wider text-[#293B91] mb-1.5">
                                    <span>Artikel Selanjutnya</span>
                                    <svg class="size-3.5 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                    </svg>
                                </span>
                                <span class="text-sm font-bold text-[#172033] line-clamp-2 group-hover:text-[#293B91] transition-colors">
                                    {{ $nextArticle['title'] }}
                                </span>
                            </a>
                        @endif
                    </div>
                </div>

                {{-- SIDEBAR COLUMN (STICKY) --}}
                <aside class="lg:col-span-4 space-y-8 sticky top-24">
                    {{-- Table of Contents Card --}}
                    <div class="p-6 rounded-2xl bg-white border border-slate-200/80 shadow-xs">
                        <div class="flex items-center gap-2 mb-4 pb-3 border-b border-slate-100">
                            <svg class="size-5 text-[#293B91]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                            </svg>
                            <h3 class="text-sm font-extrabold uppercase tracking-wider text-[#172033]">
                                Daftar Isi Artikel
                            </h3>
                        </div>

                        <nav class="space-y-1.5" aria-label="Daftar isi artikel">
                            @foreach ($article['content_sections'] as $sec)
                                <a
                                    href="#{{ $sec['id'] }}"
                                    :class="activeToc === '{{ $sec['id'] }}' ? 'bg-[#293B91]/10 text-[#293B91] font-bold border-l-2 border-[#293B91] pl-3' : 'text-slate-600 hover:text-[#293B91] hover:bg-slate-50 pl-3 border-l-2 border-transparent'"
                                    class="block py-1.5 text-xs transition-all duration-150 rounded-r-lg"
                                >
                                    {{ $sec['heading'] }}
                                </a>
                            @endforeach
                        </nav>
                    </div>

                    {{-- Related Articles Card --}}
                    @if (!empty($relatedArticles))
                        <div class="p-6 rounded-2xl bg-white border border-slate-200/80 shadow-xs">
                            <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100">
                                <h3 class="text-sm font-extrabold uppercase tracking-wider text-[#172033]">
                                    Berita Terkait
                                </h3>
                                <a href="{{ route('home') }}#news" class="text-xs font-bold text-[#293B91] hover:underline">
                                    Lihat Semua
                                </a>
                            </div>

                            <div class="space-y-4">
                                @foreach ($relatedArticles as $rel)
                                    <article class="group flex gap-3.5 items-start">
                                        <a href="{{ route('news.detail', $rel['slug']) }}" class="shrink-0 overflow-hidden rounded-xl size-18 bg-slate-100">
                                            <img
                                                src="{{ $rel['image'] }}"
                                                alt="{{ $rel['title'] }}"
                                                class="size-full object-cover transition-transform duration-300 group-hover:scale-110"
                                            >
                                        </a>
                                        <div class="flex-1 min-w-0">
                                            <span class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $rel['category_badge'] }} mb-1">
                                                {{ $rel['category'] }}
                                            </span>
                                            <h4 class="text-xs font-bold text-[#172033] line-clamp-2 group-hover:text-[#293B91] transition-colors leading-snug">
                                                <a href="{{ route('news.detail', $rel['slug']) }}">
                                                    {{ $rel['title'] }}
                                                </a>
                                            </h4>
                                            <div class="mt-1 text-[11px] text-slate-400">
                                                {{ $rel['date'] }}
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Promotion CTA Widget Card --}}
                    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#293B91] to-[#151D45] text-white p-6 shadow-lg shadow-blue-900/10">
                        <div class="relative z-10">
                            <span class="inline-block text-[10px] font-extrabold uppercase tracking-widest bg-white/20 px-2.5 py-1 rounded-full mb-3 backdrop-blur-xs">
                                Ekosistem Liga TopSkor
                            </span>
                            <h4 class="text-lg font-extrabold leading-snug mb-2">
                                Daftarkan Akademi SSB Anda Sekarang
                            </h4>
                            <p class="text-xs text-white/80 leading-relaxed mb-4">
                                Nikmati kemudahan rapor digital, manajemen siswa terpadu, dan akses resmi turnamen bergengsi tingkat nasional.
                            </p>
                            <a
                                href="{{ url('/app/login') }}"
                                class="inline-flex items-center justify-center w-full rounded-full bg-[#C91D2E] hover:bg-[#a81524] text-white font-bold text-xs py-2.5 px-4 transition-all shadow-md active:scale-95"
                            >
                                <span>Bergabung Bersama LTS</span>
                                <svg class="size-3.5 ml-1.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </a>
                        </div>
                    </div>
                </aside>
            </div>
        </div>
    </main>

    <x-marketing.footer />
@endsection
