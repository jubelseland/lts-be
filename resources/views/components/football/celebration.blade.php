@props(['title' => 'Kejuaraan selesai', 'subtitle' => null])

@php
    $ribbonColors = ['#F5B301', '#FFD966', '#FFFFFF', '#C9D2F5', '#293B91', '#D4122B'];
    $trophyPath = 'M18 6h28v4h10a2 2 0 0 1 2 2v4c0 8-5.5 14-13.2 15.6A16 16 0 0 1 35 38.8V46h8a2 2 0 0 1 2 2v4h3a2 2 0 0 1 2 2v4H14v-4a2 2 0 0 1 2-2h3v-4a2 2 0 0 1 2-2h8v-7.2a16 16 0 0 1-9.8-9.2C9.5 30 4 24 4 16v-4a2 2 0 0 1 2-2h12V6Zm-8 8v2c0 5.2 3.2 9.2 8.2 10.9A27 27 0 0 1 18 22v-8h-8Zm44 0h-8v8c0 1.7-.1 3.4-.2 4.9C50.8 25.2 54 21.2 54 16v-2Z';
@endphp

<div
    x-data="{ playing: true, lite: (navigator.deviceMemory ?? 8) <= 2 || (navigator.hardwareConcurrency ?? 8) <= 2 }"
    x-init="setTimeout(() => playing = false, 11000)"
    data-celebration
>
    <svg class="hidden" aria-hidden="true" focusable="false">
        <symbol id="celebration-football" viewBox="0 0 100 100">
            <circle cx="50" cy="50" r="47" fill="#fff" stroke="#172033" stroke-width="3"/>
            <path d="M50 33 66 45 60 64H40L34 45Z" fill="#172033"/>
            <path d="M50 33V5M66 45l27-9M60 64l16 22M40 64 24 86M34 45 7 36" stroke="#172033" stroke-width="3" stroke-linecap="round" fill="none"/>
            <path d="M50 5 38 10 36 22 50 18 64 22 62 10Z" fill="#172033"/>
            <path d="m93 36-3 14-12 4-3-14 8-9Z" fill="#172033"/>
            <path d="m7 36 3 14 12 4 3-14-8-9Z" fill="#172033"/>
        </symbol>
    </svg>

    <template x-if="playing">
        <div class="pointer-events-none fixed inset-0 z-40 overflow-hidden [contain:layout_paint_style]" aria-hidden="true">
            @foreach ([20, 50, 80] as $spotlightIndex => $spotlightLeft)
                <span class="celebration-spotlight max-sm:hidden" x-show="! lite" style="left: {{ $spotlightLeft }}%; --celebration-sweep: {{ $spotlightIndex % 2 === 0 ? 16 : -16 }}deg;"></span>
            @endforeach

            @foreach (range(1, 60) as $piece)
                <span
                    @class(['celebration-piece', 'max-sm:hidden' => $piece > 30])
                    @if ($piece > 30) x-show="! lite" @endif
                    style="left: {{ mt_rand(0, 100) }}%; --celebration-delay: {{ mt_rand(0, 30) / 10 }}s; --celebration-duration: {{ mt_rand(32, 64) / 10 }}s; --celebration-drift: {{ mt_rand(-14, 14) }}vw; --celebration-spin: {{ mt_rand(-1100, 1100) }}deg; width: {{ mt_rand(4, 7) }}px; height: {{ mt_rand(14, 26) }}px; background: {{ $ribbonColors[array_rand($ribbonColors)] }};"
                ></span>
            @endforeach

            @foreach (range(1, 6) as $ball)
                <svg
                    @class(['celebration-ball', 'max-sm:hidden' => $ball > 3])
                    @if ($ball > 3) x-show="! lite" @endif
                    viewBox="0 0 100 100"
                    style="left: {{ 6 + $ball * 14 }}%; --celebration-delay: {{ mt_rand(0, 22) / 10 }}s; --celebration-drift: {{ mt_rand(-8, 8) }}vw;"
                ><use href="#celebration-football"/></svg>
            @endforeach
        </div>
    </template>

    <template x-if="playing">
        <div class="pointer-events-none fixed inset-x-0 top-20 z-40 flex justify-center px-4" aria-hidden="true">
            <div class="celebration-banner flex items-center gap-4 rounded-2xl border border-amber-400/70 bg-gradient-to-r from-[#0B1230] via-[#172033] to-[#0B1230] px-5 py-3 text-white shadow-2xl">
                <svg viewBox="0 0 64 64" class="size-10 shrink-0 text-amber-400"><path fill="currentColor" d="{{ $trophyPath }}"/></svg>
                <p class="text-left">
                    <span class="block text-xs font-extrabold uppercase tracking-[0.25em] text-amber-400">{{ $title }}</span>
                    @if ($subtitle)
                        <span class="block text-base font-extrabold leading-tight sm:text-lg">{{ $subtitle }}</span>
                    @endif
                </p>
            </div>
        </div>
    </template>

    <button
        type="button"
        x-show="! playing"
        x-cloak
        x-on:click="playing = false; $nextTick(() => playing = true); setTimeout(() => playing = false, 11000)"
        class="fixed bottom-5 right-5 z-30 inline-flex min-h-11 items-center gap-2 rounded-full border border-amber-400/70 bg-[#172033] px-4 text-sm font-extrabold text-white shadow-lg transition-colors hover:bg-[#0B1230] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400"
    >
        <svg viewBox="0 0 64 64" class="size-5 text-amber-400" aria-hidden="true"><path fill="currentColor" d="{{ $trophyPath }}"/></svg>
        Rayakan lagi
    </button>
</div>
