@props([
    'images' => [],
    'cards' => 9,
    'speed' => 20,
    'cardWidth' => 14,
    'cardHeight' => 19,
    'cardRadius' => 1,
])

@php
    // Default fallback football images if not supplied by controller
    if (empty($images)) {
        $images = [
            ['src' => asset('images/lts/as-1.png'), 'alt' => 'Sesi latihan sepak bola'],
            ['src' => asset('images/lts/as-2.png'), 'alt' => 'Aktivitas pemain muda di lapangan'],
            ['src' => asset('images/lts/as-3.png'), 'alt' => 'Fasilitas dan latihan SSB'],
            ['src' => asset('images/lts/champion.png'), 'alt' => 'Prestasi tim sepak bola'],
            ['src' => asset('images/lts/final.png'), 'alt' => 'Laga kompetisi sepak bola'],
            ['src' => asset('images/lts/afc-u20.png'), 'alt' => 'Kompetisi turnamen bergengsi'],
            ['src' => asset('images/lts/champion-1.png'), 'alt' => 'Selebrasi juara turnamen'],
        ];
    }
@endphp

<section
    {{ $attributes->merge(['class' => 'image-stream-hero relative w-full overflow-hidden bg-transparent flex flex-col justify-start items-center pt-28 md:pt-36 pb-4 md:pb-8']) }}
    data-image-stream-hero
    data-images="{{ json_encode($images) }}"
    data-cards="{{ $cards }}"
    data-speed="{{ $speed }}"
    data-card-width="{{ $cardWidth }}"
    data-card-height="{{ $cardHeight }}"
    data-card-radius="{{ $cardRadius }}"
>
    {{-- 1. Foreground Hero Content --}}
    <div class="relative z-20 w-full">
        {{ $slot }}
    </div>

    {{-- 2. 3D Image Corridor Stage Area --}}
    <div class="relative z-10 w-full mt-2 md:mt-4">
        {{-- 3D Rails Wrapper --}}
        <div
            data-rails-wrapper
            class="pointer-events-none relative z-10 w-full h-[360px] md:h-[440px] overflow-hidden select-none"
            style="perspective: 1000px; perspective-origin: 50% 50%; transform-style: preserve-3d;"
            aria-hidden="true"
        >
            {{-- Left Rail --}}
            <div data-rail="left" class="absolute inset-0 size-full pointer-events-none" style="transform-style: preserve-3d;">
                @for ($i = 0; $i < $cards; $i++)
                    @php $img = $images[$i % count($images)]; @endphp
                    <div
                        data-stream-card="left"
                        data-index="{{ $i }}"
                        class="absolute top-1/2 left-1/2 overflow-hidden shadow-[0_16px_40px_rgba(0,0,0,0.22)] border border-slate-200/50 bg-slate-900 will-change-transform pointer-events-none select-none"
                        style="width: min({{ $cardWidth }}rem, 30vw); height: min({{ $cardHeight }}rem, 40vw); border-radius: {{ $cardRadius }}rem; transform-style: preserve-3d; backface-visibility: hidden; opacity: 0;"
                    >
                        <img
                            src="{{ $img['src'] }}"
                            alt="{{ $img['alt'] ?? '' }}"
                            loading="lazy"
                            decoding="async"
                            class="size-full object-cover rounded-[inherit] pointer-events-none"
                        >
                    </div>
                @endfor
            </div>

            {{-- Right Rail --}}
            <div data-rail="right" class="absolute inset-0 size-full pointer-events-none" style="transform-style: preserve-3d;">
                @for ($i = 0; $i < $cards; $i++)
                    @php $img = $images[$i % count($images)]; @endphp
                    <div
                        data-stream-card="right"
                        data-index="{{ $i }}"
                        class="absolute top-1/2 left-1/2 overflow-hidden shadow-[0_16px_40px_rgba(0,0,0,0.22)] border border-slate-200/50 bg-slate-900 will-change-transform pointer-events-none select-none"
                        style="width: min({{ $cardWidth }}rem, 30vw); height: min({{ $cardHeight }}rem, 40vw); border-radius: {{ $cardRadius }}rem; transform-style: preserve-3d; backface-visibility: hidden; opacity: 0;"
                    >
                        <img
                            src="{{ $img['src'] }}"
                            alt="{{ $img['alt'] ?? '' }}"
                            loading="lazy"
                            decoding="async"
                            class="size-full object-cover rounded-[inherit] pointer-events-none"
                        >
                    </div>
                @endfor
            </div>
        </div>
    </div>
</section>
