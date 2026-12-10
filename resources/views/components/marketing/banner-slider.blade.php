@props(['banners'])

@if ($banners->isNotEmpty())
    <div class="mx-auto w-full max-w-6xl xl:max-w-7xl">
        <div
            x-data="{
                current: 0,
                total: {{ $banners->count() }},
                progress: 0,
                duration: 5000,
                stepTime: 50,
                timer: null,
                isPaused: false,
                prefersReducedMotion: false,
                touchStartX: 0,
                touchEndX: 0,
                init() {
                    const preference = window.matchMedia('(prefers-reduced-motion: reduce)');
                    this.prefersReducedMotion = preference.matches;
                    if (this.total > 1 && !this.prefersReducedMotion) this.startAutoplay();
                    preference.addEventListener('change', (event) => {
                        this.prefersReducedMotion = event.matches;
                        if (event.matches) this.stopAutoplay();
                        else if (this.total > 1 && !this.isPaused) this.startAutoplay();
                    });
                },
                startAutoplay() {
                    this.stopAutoplay();
                    if (this.total < 2 || this.prefersReducedMotion) return;
                    this.progress = 0;
                    this.timer = setInterval(() => {
                        if (!this.isPaused) {
                            this.progress += (this.stepTime / this.duration) * 100;
                            if (this.progress >= 100) this.next();
                        }
                    }, this.stepTime);
                },
                stopAutoplay() {
                    if (this.timer) {
                        clearInterval(this.timer);
                        this.timer = null;
                    }
                },
                next() {
                    this.current = (this.current + 1) % this.total;
                    this.progress = 0;
                },
                prev() {
                    this.current = (this.current - 1 + this.total) % this.total;
                    this.progress = 0;
                },
                goTo(index) {
                    this.current = index;
                    this.progress = 0;
                },
                handleTouchStart(event) {
                    this.isPaused = true;
                    this.touchStartX = event.changedTouches[0].screenX;
                },
                handleTouchEnd(event) {
                    this.isPaused = false;
                    this.touchEndX = event.changedTouches[0].screenX;
                    const difference = this.touchStartX - this.touchEndX;
                    if (Math.abs(difference) > 40) difference > 0 ? this.next() : this.prev();
                }
            }"
            @mouseenter="isPaused = true"
            @mouseleave="isPaused = false"
            @focusin="isPaused = true"
            @focusout="isPaused = false"
            @touchstart="handleTouchStart($event)"
            @touchend="handleTouchEnd($event)"
            @keydown.arrow-left.window="prev()"
            @keydown.arrow-right.window="next()"
            class="group relative aspect-[8/3] w-full select-none overflow-hidden rounded-xl border-0 bg-slate-100 shadow-md shadow-blue-900/5 outline-none ring-0 sm:rounded-2xl"
            aria-roledescription="carousel"
            aria-label="Banner Beranda Liga TopSkor"
        >
            <div class="relative h-full w-full overflow-hidden">
                @foreach ($banners as $index => $banner)
                    @php
                        $imageUrl = $banner->getFirstMediaUrl('image');
                        $ctaUrl = app(\App\Support\CmsPublicUrl::class)->safeHref($banner->cta_url);
                        $externalCta = $ctaUrl !== null && ! str_starts_with($ctaUrl, '/');
                    @endphp
                    <div
                        class="absolute inset-0 h-full w-full overflow-hidden transition-opacity duration-1000 ease-in-out motion-reduce:transition-none"
                        :class="current === {{ $index }} ? 'z-10 opacity-100 pointer-events-auto' : 'pointer-events-none z-0 opacity-0'"
                        role="group"
                        aria-roledescription="slide"
                        aria-label="{{ $banner->title ?: 'Slide ' . ($index + 1) }}"
                        :aria-hidden="current !== {{ $index }}"
                    >
                        <img
                            src="{{ $imageUrl }}"
                            alt="{{ $banner->alt_text }}"
                            width="1600"
                            height="600"
                            class="absolute inset-0 size-full object-cover object-center"
                            loading="{{ $index === 0 ? 'eager' : 'lazy' }}"
                            @if ($index === 0) fetchpriority="high" @endif
                        >
                        @if ($banner->title || $banner->subtitle || ($banner->cta_label && $ctaUrl))
                            <div class="absolute inset-x-0 bottom-0 flex flex-wrap items-end justify-between gap-3 bg-gradient-to-t from-slate-950/80 via-slate-950/35 to-transparent px-5 pb-7 pt-14 text-white sm:px-8 sm:pb-9">
                                <div class="max-w-2xl">
                                    @if ($banner->title)
                                        <p class="text-lg font-extrabold leading-tight sm:text-2xl">{{ $banner->title }}</p>
                                    @endif
                                    @if ($banner->subtitle)
                                        <p class="mt-1 max-w-xl text-sm leading-relaxed text-white/90 sm:text-base">{{ $banner->subtitle }}</p>
                                    @endif
                                </div>
                                @if ($banner->cta_label && $ctaUrl)
                                    <a
                                        href="{{ $ctaUrl }}"
                                        @if ($externalCta) target="_blank" rel="noopener noreferrer" @endif
                                        class="inline-flex min-h-11 items-center justify-center rounded-full bg-[#C91D2E] px-5 py-2 text-sm font-bold text-white transition-colors hover:bg-[#a81524] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                                    >{{ $banner->cta_label }}</a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($banners->count() > 1)
                <button type="button" @click="prev()" class="absolute left-2 top-1/2 z-20 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-slate-900/70 text-white shadow-md transition-colors hover:bg-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:left-3" aria-label="Slide sebelumnya">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" /></svg>
                </button>
                <button type="button" @click="next()" class="absolute right-2 top-1/2 z-20 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-slate-900/70 text-white shadow-md transition-colors hover:bg-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white sm:right-3" aria-label="Slide berikutnya">
                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" /></svg>
                </button>
                <div class="absolute inset-x-0 bottom-1.5 z-20 flex items-center justify-center gap-1.5">
                    @foreach ($banners as $index => $banner)
                        <button type="button" @click="goTo({{ $index }})" class="flex min-h-11 min-w-11 items-center justify-center rounded-full focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" :aria-current="current === {{ $index }} ? 'true' : 'false'" aria-label="Menuju ke slide {{ $index + 1 }}">
                            <span :class="current === {{ $index }} ? 'w-7 bg-white' : 'w-2.5 bg-white/60'" class="h-2 rounded-full transition-all motion-reduce:transition-none"></span>
                        </button>
                    @endforeach
                </div>
                <div class="pointer-events-none absolute inset-x-0 bottom-0 z-20 h-1 overflow-hidden bg-white/20" aria-hidden="true">
                    <div class="h-full bg-gradient-to-r from-[#293B91] via-[#C91D2E] to-amber-400 transition-all duration-75 ease-linear" :style="'width: ' + progress + '%'" :class="prefersReducedMotion ? 'hidden' : ''"></div>
                </div>
            @endif
        </div>
    </div>
@endif
