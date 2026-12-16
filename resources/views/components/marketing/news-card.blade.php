@props(['article'])

@php($imageUrl = $article->getFirstMediaUrl('hero'))

<article class="group relative flex flex-col overflow-hidden rounded-3xl border border-slate-200/80 bg-white shadow-md shadow-slate-200/50 transition-shadow duration-300 hover:border-[#293B91]/30 hover:shadow-xl">
    <a href="{{ route('news.detail', ['slug' => $article->slug]) }}" class="block overflow-hidden bg-slate-100" aria-label="Baca {{ $article->title }}">
        @if ($imageUrl)
            <img src="{{ $imageUrl }}" alt="{{ $article->hero_alt_text ?: $article->title }}" width="960" height="540" class="aspect-[16/9] w-full object-cover object-center transition-transform duration-500 group-hover:scale-105 motion-reduce:transition-none" loading="lazy">
        @else
            <div class="flex h-52 items-center justify-center bg-[#E8EEFF] px-6 text-center text-sm font-semibold text-[#293B91] sm:h-56">Liga TopSkor</div>
        @endif
        @if ($article->category)
            <span class="absolute left-4 top-4 z-10 inline-flex max-w-[calc(100%-2rem)] rounded-full border border-slate-200/80 bg-white/95 px-3 py-1 text-xs font-bold text-[#293B91] shadow-sm backdrop-blur-md">{{ $article->category->name }}</span>
        @endif
    </a>
    <div class="flex flex-1 flex-col p-6 sm:p-7">
        <time class="mb-3 text-xs font-semibold text-slate-500" datetime="{{ $article->published_at?->toIso8601String() }}">{{ $article->published_at?->timezone(\App\Support\TenantTimezone::DEFAULT)->locale('id')->translatedFormat('d F Y') }}</time>
        <h3 class="line-clamp-2 text-lg font-bold leading-snug text-[#172033] transition-colors group-hover:text-[#293B91] sm:text-xl">
            <a href="{{ route('news.detail', ['slug' => $article->slug]) }}">{{ $article->title }}</a>
        </h3>
        @if ($article->excerpt)
            <p class="mt-3 line-clamp-3 text-sm leading-relaxed text-slate-600">{{ $article->excerpt }}</p>
        @endif
        <div class="mt-auto flex items-center justify-between gap-3 border-t border-slate-100 pt-6">
            <a href="{{ route('news.detail', ['slug' => $article->slug]) }}" class="inline-flex min-h-11 items-center gap-1.5 text-sm font-bold text-[#293B91] transition-colors hover:text-[#C91D2E] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                <span>Baca selengkapnya</span>
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5-7.5M21 12H3" /></svg>
            </a>
        </div>
    </div>
</article>
