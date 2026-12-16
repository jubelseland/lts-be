@extends('layouts.marketing')

@section('meta_title', $metaTitle)
@section('meta_description', $metaDescription)
@section('canonical_url', $canonicalUrl)

@section('content')
    <x-marketing.header />
    <main id="main-content" class="min-h-screen bg-[#F3F4F6] pb-16 pt-24 text-[#18202C] sm:pt-28">
        <div class="mx-auto max-w-[1320px] bg-white px-4 py-8 sm:px-7 sm:py-10 lg:px-12">
            <nav class="mb-5 text-sm font-medium text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="transition-colors hover:text-[#C91D2E]">Beranda</a>
                <span aria-hidden="true" class="mx-2 text-slate-300">/</span>
                @if ($category)
                    <a href="{{ route('news.index') }}" class="transition-colors hover:text-[#C91D2E]">Berita</a>
                    <span aria-hidden="true" class="mx-2 text-slate-300">/</span>
                    <span aria-current="page" class="text-slate-800">{{ $category->name }}</span>
                @else
                    <span aria-current="page" class="text-slate-800">Berita</span>
                @endif
            </nav>

            <header class="flex flex-col gap-5 border-b border-slate-200 pb-5 md:flex-row md:items-end md:justify-between">
                <div>
                    <h1 class="font-serif text-4xl font-bold tracking-tight text-[#C91D2E] sm:text-5xl">{{ $category?->name ?? 'Berita Liga TopSkor' }}</h1>
                    <p class="mt-2 max-w-2xl text-sm leading-relaxed text-slate-600 sm:text-base">{{ $category?->description ?: 'Cerita, kabar, dan perkembangan terbaru dari sepak bola usia muda Indonesia.' }}</p>
                </div>
                <nav class="flex max-w-full flex-wrap gap-2 pb-1 text-sm" aria-label="Kategori berita">
                    <a href="{{ route('news.index') }}" @class(['shrink-0 rounded-full px-3 py-2 font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]', 'bg-[#C91D2E] text-white' => ! $category, 'bg-slate-100 text-slate-700 hover:bg-slate-200' => $category]) @if (! $category) aria-current="page" @endif>Semua</a>
                    @foreach ($categories as $newsCategory)
                        <a href="{{ route('news.category', ['slug' => $newsCategory->slug]) }}" @class(['shrink-0 rounded-full px-3 py-2 font-semibold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]', 'bg-[#C91D2E] text-white' => $category?->is($newsCategory), 'bg-slate-100 text-slate-700 hover:bg-slate-200' => ! $category?->is($newsCategory)]) @if ($category?->is($newsCategory)) aria-current="page" @endif>{{ $newsCategory->name }}</a>
                    @endforeach
                </nav>
            </header>

            @if (! $category && $topStories->isNotEmpty())
                @php($leadStory = $topStories->first())
                @php($leadImageUrl = $leadStory->getFirstMediaUrl('hero'))
                <section class="mt-7 grid gap-6 md:grid-cols-2 md:items-center md:gap-9" aria-labelledby="lead-story-heading">
                    <a href="{{ route('news.detail', ['slug' => $leadStory->slug]) }}" class="group relative block aspect-[16/10] overflow-hidden rounded-lg bg-slate-100" aria-label="Baca {{ $leadStory->title }}">
                        @if ($leadImageUrl)
                            <img src="{{ $leadImageUrl }}" alt="{{ $leadStory->hero_alt_text ?: $leadStory->title }}" width="1200" height="750" class="size-full object-cover transition-transform duration-500 group-hover:scale-[1.025] motion-reduce:transition-none" fetchpriority="high">
                        @else
                            <span class="flex size-full items-center justify-center bg-[#E8EEFF] text-lg font-bold text-[#293B91]">Liga TopSkor</span>
                        @endif
                        @if ($leadStory->category)
                            <span class="absolute bottom-3 left-3 rounded bg-[#C91D2E] px-3 py-1.5 text-xs font-bold text-white">{{ $leadStory->category->name }}</span>
                        @endif
                    </a>
                    <div class="py-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500">
                            @if ($leadStory->category)
                                <span class="font-bold text-[#C91D2E]">{{ $leadStory->category->name }}</span>
                                <span aria-hidden="true">•</span>
                            @endif
                            <time datetime="{{ $leadStory->published_at?->toIso8601String() }}">{{ $leadStory->published_at?->timezone(\App\Support\TenantTimezone::DEFAULT)->locale('id')->translatedFormat('d F Y') }}</time>
                        </div>
                        <h2 id="lead-story-heading" class="mt-2 font-serif text-3xl font-bold leading-tight tracking-tight text-[#20252D] sm:text-4xl lg:text-[2.7rem]">
                            <a href="{{ route('news.detail', ['slug' => $leadStory->slug]) }}" class="transition-colors hover:text-[#C91D2E]">{{ $leadStory->title }}</a>
                        </h2>
                        @if ($leadStory->excerpt)
                            <p class="mt-3 line-clamp-3 text-sm leading-relaxed text-slate-600 sm:text-base">{{ $leadStory->excerpt }}</p>
                        @endif
                        @if ($leadStory->author_display_name || $leadStory->author)
                            <p class="mt-4 text-xs text-slate-500">Oleh <span class="font-semibold text-slate-700">{{ $leadStory->author_display_name ?: $leadStory->author?->name }}</span></p>
                        @endif
                    </div>
                </section>
            @endif

            @if (! $category && $articles->isNotEmpty())
                <section class="mt-10" aria-labelledby="latest-news-heading">
                    <div class="mb-4 flex items-end justify-between gap-4">
                        <h2 id="latest-news-heading" class="text-2xl font-extrabold tracking-tight sm:text-3xl">Berita Terkini</h2>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($articles->take(4) as $article)
                            @php($imageUrl = $article->getFirstMediaUrl('hero'))
                            <article class="group min-w-0">
                                <a href="{{ route('news.detail', ['slug' => $article->slug]) }}" class="block aspect-[4/3] overflow-hidden rounded-lg bg-slate-100" aria-label="Baca {{ $article->title }}">
                                    @if ($imageUrl)
                                        <img src="{{ $imageUrl }}" alt="{{ $article->hero_alt_text ?: $article->title }}" width="640" height="480" class="size-full object-cover transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none" loading="lazy">
                                    @else
                                        <span class="flex size-full items-center justify-center bg-[#E8EEFF] text-xs font-bold text-[#293B91]">Liga TopSkor</span>
                                    @endif
                                </a>
                                <div class="mt-3 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] text-slate-500">
                                    @if ($article->category)<span class="font-bold text-[#C91D2E]">{{ $article->category->name }}</span><span aria-hidden="true">•</span>@endif
                                    <time datetime="{{ $article->published_at?->toIso8601String() }}">{{ $article->published_at?->timezone(\App\Support\TenantTimezone::DEFAULT)->locale('id')->translatedFormat('d M Y') }}</time>
                                </div>
                                <h3 class="mt-1.5 line-clamp-3 font-serif text-lg font-bold leading-snug text-[#20252D] transition-colors group-hover:text-[#C91D2E]">
                                    <a href="{{ route('news.detail', ['slug' => $article->slug]) }}">{{ $article->title }}</a>
                                </h3>
                                @if ($article->excerpt)<p class="mt-1.5 line-clamp-2 text-xs leading-relaxed text-slate-600">{{ $article->excerpt }}</p>@endif
                            </article>
                        @endforeach
                    </div>
                    @if ($articles->hasPages())
                        <nav id="berita-terkini-pagination" class="mt-7" aria-label="Navigasi berita terkini">{{ $articles->links() }}</nav>
                    @endif
                </section>
            @endif

            @if (! $category && $categories->isNotEmpty())
                <section class="mt-11 border-y border-slate-200 py-6 sm:py-7" aria-labelledby="category-stories-heading">
                    <div class="mb-5">
                        <h2 id="category-stories-heading" class="text-2xl font-extrabold tracking-tight sm:text-3xl">Jelajahi berdasarkan topik</h2>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-500">Pilih kategori untuk menemukan berita yang Anda cari.</p>
                    </div>
                    <nav class="flex flex-wrap gap-2.5" aria-label="Jelajahi berita berdasarkan kategori">
                        @foreach ($categories as $newsCategory)
                            <a href="{{ route('news.category', ['slug' => $newsCategory->slug]) }}" class="group inline-flex min-h-11 items-center gap-2.5 rounded-full border border-slate-200 bg-slate-50 px-4 py-2 text-sm font-semibold text-slate-700 transition-colors hover:border-[#C91D2E]/40 hover:bg-[#FCE8EA] hover:text-[#A81625] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                                <span aria-hidden="true" class="size-2 rounded-full bg-[#C91D2E] transition-transform group-hover:scale-125"></span>
                                <span>{{ $newsCategory->name }}</span>
                                <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" class="size-4 text-slate-400 transition-transform group-hover:translate-x-0.5 group-hover:text-[#C91D2E]">
                                    <path d="M4.5 10h11m-4.5-4.5L15.5 10 11 14.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"></path>
                                </svg>
                            </a>
                        @endforeach
                    </nav>
                </section>
            @endif

            @if (! $category && $popularArticles->isNotEmpty())
                @php($mustRead = $popularArticles->take(3)->values())
                <section class="mt-10" aria-labelledby="must-read-heading">
                    <div class="mb-4 flex items-end justify-between gap-4">
                        <div>
                            <h2 id="must-read-heading" class="text-2xl font-extrabold tracking-tight sm:text-3xl">Paling banyak dibaca</h2>
                            <p class="mt-1.5 text-sm text-slate-500">Berita yang paling banyak dibaca oleh pengunjung.</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-x-5 gap-y-7 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($mustRead as $article)
                            @php($imageUrl = $article->getFirstMediaUrl('hero'))
                            <article class="group min-w-0">
                                <a href="{{ route('news.detail', ['slug' => $article->slug]) }}" class="block aspect-[16/10] overflow-hidden rounded-lg bg-slate-100" aria-label="Baca {{ $article->title }}">
                                    @if ($imageUrl)
                                        <img src="{{ $imageUrl }}" alt="{{ $article->hero_alt_text ?: $article->title }}" width="900" height="620" class="size-full object-cover transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none" loading="lazy">
                                    @else
                                        <span class="flex size-full items-center justify-center bg-[#E8EEFF] text-xs font-bold text-[#293B91]">Liga TopSkor</span>
                                    @endif
                                </a>
                                <div class="mt-2 flex items-center gap-2 text-[11px] text-slate-500">
                                    @if ($article->category)<span class="font-bold text-[#C91D2E]">{{ $article->category->name }}</span><span aria-hidden="true">•</span>@endif
                                    <time datetime="{{ $article->published_at?->toIso8601String() }}">{{ $article->published_at?->timezone(\App\Support\TenantTimezone::DEFAULT)->locale('id')->translatedFormat('d M Y') }}</time>
                                </div>
                                <h3 class="mt-1 line-clamp-3 font-serif text-base font-bold leading-snug text-[#20252D] transition-colors group-hover:text-[#C91D2E] sm:text-lg">
                                    <a href="{{ route('news.detail', ['slug' => $article->slug]) }}">{{ $article->title }}</a>
                                </h3>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            @if (! $category)
                @php($featuredCategories = $categories->filter(fn ($newsCategory) => $categoryStories->has($newsCategory->getKey()))->take(2)->values())
                @if ($featuredCategories->isNotEmpty())
                    <div @class(['mt-12 grid gap-8 lg:gap-10', 'lg:grid-cols-2' => $featuredCategories->count() > 1])>
                    @foreach ($featuredCategories as $newsCategory)
                        @php($categoryArticles = $categoryStories->get($newsCategory->getKey(), collect()))
                        @if ($categoryArticles->isNotEmpty())
                            <section class="min-w-0" aria-labelledby="category-{{ $newsCategory->slug }}-heading">
                                <div class="mb-3 flex items-center justify-between border-b border-slate-200 pb-2">
                                    <h2 id="category-{{ $newsCategory->slug }}-heading" class="text-xl font-extrabold tracking-tight sm:text-2xl">{{ $newsCategory->name }}</h2>
                                    <a href="{{ route('news.category', ['slug' => $newsCategory->slug]) }}" class="text-xs font-bold text-[#C91D2E] hover:underline">Lihat semua <span aria-hidden="true">→</span></a>
                                </div>
                                <div @class(['grid gap-4', 'grid-cols-1' => $categoryArticles->count() === 1, 'grid-cols-2' => $categoryArticles->count() > 1])>
                                    @foreach ($categoryArticles as $article)
                                        @php($imageUrl = $article->getFirstMediaUrl('hero'))
                                        <article @class(['group min-w-0', 'grid grid-cols-[minmax(120px,0.72fr)_minmax(0,1fr)] items-center gap-4' => $categoryArticles->count() === 1])>
                                            <a href="{{ route('news.detail', ['slug' => $article->slug]) }}" class="block aspect-[4/3] overflow-hidden rounded-lg bg-slate-100" aria-label="Baca {{ $article->title }}">
                                                @if ($imageUrl)
                                                    <img src="{{ $imageUrl }}" alt="{{ $article->hero_alt_text ?: $article->title }}" width="540" height="405" class="size-full object-cover transition-transform duration-500 group-hover:scale-[1.03] motion-reduce:transition-none" loading="lazy">
                                                @else
                                                    <span class="flex size-full items-center justify-center bg-[#E8EEFF] text-xs font-bold text-[#293B91]">Liga TopSkor</span>
                                                @endif
                                            </a>
                                            <div @class(['min-w-0', 'py-1' => $categoryArticles->count() === 1])>
                                                <h3 class="line-clamp-3 font-serif text-base font-bold leading-snug text-[#20252D] transition-colors group-hover:text-[#C91D2E] sm:text-lg">
                                                    <a href="{{ route('news.detail', ['slug' => $article->slug]) }}">{{ $article->title }}</a>
                                                </h3>
                                                <time class="mt-1.5 block text-xs text-slate-500" datetime="{{ $article->published_at?->toIso8601String() }}">{{ $article->published_at?->timezone(\App\Support\TenantTimezone::DEFAULT)->locale('id')->translatedFormat('d M Y') }}</time>
                                                @if ($categoryArticles->count() === 1 && $article->excerpt)
                                                    <p class="mt-2 line-clamp-2 max-w-2xl text-sm leading-relaxed text-slate-600">{{ $article->excerpt }}</p>
                                                @endif
                                            </div>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    @endforeach
                </div>
                @endif
            @endif

            @if ($category)
            <section id="semua-berita" class="mt-10 border-t border-slate-200 pt-6" aria-labelledby="all-news-heading">
                @php($archiveArticles = $category ? $articles : $articles->skip(4))
                <div class="mb-5 flex items-end justify-between gap-4">
                    <div>
                        <h2 id="all-news-heading" class="text-2xl font-extrabold tracking-tight sm:text-3xl">{{ $category ? 'Berita ' . $category->name : 'Arsip Berita' }}</h2>
                        <p class="mt-1 text-sm text-slate-500">{{ $category?->description ?: 'Jelajahi berita terbaru dari Liga TopSkor.' }}</p>
                    </div>
                </div>

                @if ($archiveArticles->isNotEmpty())
                    <div class="grid grid-cols-1 gap-x-5 gap-y-7 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($archiveArticles as $article)
                            <x-marketing.news-card :article="$article" />
                        @endforeach
                    </div>
                    <nav class="mt-9" aria-label="Navigasi halaman berita">{{ $articles->links() }}</nav>
                @else
                    <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center">
                        <h3 class="text-lg font-bold text-[#20252D]">Belum ada berita di sini.</h3>
                        <p class="mt-2 text-sm text-slate-600">Berita baru dari Liga TopSkor akan tampil di halaman ini.</p>
                        @if ($category)
                            <a href="{{ route('news.index') }}" class="mt-5 inline-flex min-h-11 items-center justify-center rounded-full bg-[#C91D2E] px-5 py-2 text-sm font-bold text-white transition-colors hover:bg-[#A81625]">Lihat semua berita</a>
                        @endif
                    </div>
                @endif
            </section>
            @endif
        </div>
    </main>
    <x-marketing.footer />
@endsection
