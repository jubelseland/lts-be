@props([
    'banners' => [
        [
            'image' => asset('images/lts/banner.png'),
            'alt' => 'Liga TopSkor Yogyakarta 2027 - We Are Back #TimeToLevelUp',
            'title' => 'Liga TopSkor Yogyakarta 2027',
        ],
        [
            'image' => asset('images/lts/banner-1.png'),
            'alt' => 'Kontribusi Alumni Liga TopSkor - Kualifikasi Asian Cup U-20 2027',
            'title' => 'Alumni Liga TopSkor di Timnas',
        ],
    ],
])

<div
    id="home-banner"
    class="mx-auto w-full max-w-6xl xl:max-w-7xl"
>
    <div
            x-data="{
                current: 0,
                total: {{ count($banners) }},
                progress: 0,
                duration: 5000,
                stepTime: 50,
                timer: null,
                isPaused: false,
                touchStartX: 0,
                touchEndX: 0,

                init() {
                    this.startAutoplay();
                },

                startAutoplay() {
                    this.stopAutoplay();
                    this.progress = 0;
                    this.timer = setInterval(() => {
                        if (!this.isPaused) {
                            this.progress += (this.stepTime / this.duration) * 100;
                            if (this.progress >= 100) {
                                this.next();
                            }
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

                pause() {
                    this.isPaused = true;
                },

                resume() {
                    this.isPaused = false;
                },

                handleTouchStart(e) {
                    this.pause();
                    this.touchStartX = e.changedTouches[0].screenX;
                },

                handleTouchEnd(e) {
                    this.resume();
                    this.touchEndX = e.changedTouches[0].screenX;
                    const diff = this.touchStartX - this.touchEndX;
                    if (Math.abs(diff) > 40) {
                        if (diff > 0) {
                            this.next();
                        } else {
                            this.prev();
                        }
                    }
                }
            }"
            @mouseenter="pause()"
            @mouseleave="resume()"
            @touchstart="handleTouchStart($event)"
            @touchend="handleTouchEnd($event)"
            @keydown.arrow-left.window="prev()"
            @keydown.arrow-right.window="next()"
            class="group relative overflow-hidden rounded-xl sm:rounded-2xl border-0 outline-none ring-0 bg-transparent shadow-md shadow-blue-900/5 w-full h-[140px] sm:h-[180px] md:h-[220px] lg:h-[250px] xl:h-[270px] select-none"
            style="min-height: 140px;"
            aria-roledescription="carousel"
            aria-label="Banner Beranda Liga TopSkor"
        >
            {{-- Carousel Slides Track (Cinematic Crossfade + Ken Burns Effect) --}}
            <div class="relative h-full w-full overflow-hidden">
                @foreach ($banners as $index => $banner)
                    <div
                        class="absolute inset-0 h-full w-full overflow-hidden transition-opacity duration-1000 ease-in-out will-change-[opacity]"
                        :class="current === {{ $index }} ? 'opacity-100 z-10 pointer-events-auto' : 'opacity-0 z-0 pointer-events-none'"
                        style="position: absolute; inset: 0; height: 100%; width: 100%;"
                        role="group"
                        aria-roledescription="slide"
                        aria-label="{{ $banner['title'] ?? 'Slide ' . ($index + 1) }}"
                    >
                        <img
                            src="{{ $banner['image'] }}"
                            alt="{{ $banner['alt'] }}"
                            class="absolute inset-0 size-full object-cover object-center transition-transform duration-[5500ms] ease-out will-change-transform"
                            :class="current === {{ $index }} ? 'scale-105' : 'scale-100'"
                            style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; object-position: center;"
                            @if ($index === 0)
                                loading="eager"
                                fetchpriority="high"
                            @else
                                loading="lazy"
                            @endif
                        >
                    </div>
                @endforeach
            </div>

            {{-- Navigation Button: Previous --}}
            <button
                type="button"
                @click="prev()"
                class="absolute top-1/2 left-2 sm:left-3 z-20 -translate-y-1/2 flex size-7 sm:size-8 md:size-9 items-center justify-center rounded-full bg-slate-900/60 text-white shadow-md backdrop-blur-md transition-all duration-200 hover:scale-105 hover:bg-slate-900/90 active:scale-95 cursor-pointer opacity-80 sm:opacity-0 sm:group-hover:opacity-100 focus:opacity-100"
                aria-label="Slide sebelumnya"
            >
                <svg class="size-3.5 sm:size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                </svg>
            </button>

            {{-- Navigation Button: Next --}}
            <button
                type="button"
                @click="next()"
                class="absolute top-1/2 right-2 sm:right-3 z-20 -translate-y-1/2 flex size-7 sm:size-8 md:size-9 items-center justify-center rounded-full bg-slate-900/60 text-white shadow-md backdrop-blur-md transition-all duration-200 hover:scale-105 hover:bg-slate-900/90 active:scale-95 cursor-pointer opacity-80 sm:opacity-0 sm:group-hover:opacity-100 focus:opacity-100"
                aria-label="Slide berikutnya"
            >
                <svg class="size-3.5 sm:size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                </svg>
            </button>


            {{-- Slide Indicators / Pagination Pills (Bottom Center) --}}
            <div class="absolute bottom-2 sm:bottom-3 inset-x-0 z-20 flex items-center justify-center gap-1.5">
                @foreach ($banners as $index => $banner)
                    <button
                        type="button"
                        @click="goTo({{ $index }})"
                        :class="current === {{ $index }} ? 'w-5 sm:w-7 bg-white shadow-sm' : 'w-2 sm:w-2.5 bg-white/50 hover:bg-white/80'"
                        class="h-1.5 sm:h-2 rounded-full transition-all duration-300 cursor-pointer"
                        aria-label="Menuju ke slide {{ $index + 1 }}"
                    ></button>
                @endforeach
            </div>

            {{-- Dynamic Progress Bar Line --}}
            <div class="pointer-events-none absolute bottom-0 inset-x-0 z-20 h-0.5 sm:h-1 overflow-hidden bg-white/20" aria-hidden="true">
                <div
                    class="h-full bg-gradient-to-r from-[#293B91] via-[#C91D2E] to-amber-400 transition-all duration-75 ease-linear"
                    :style="'width: ' + progress + '%'"
                ></div>
            </div>
        </div>
    </div>
</div>
