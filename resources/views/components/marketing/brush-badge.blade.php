@props([
    'text' => '',
    'class' => '',
])

<div {{ $attributes->merge(['class' => 'reveal-badge inline-flex items-center justify-center relative px-8 sm:px-11 py-2 sm:py-2.5 select-none ' . $class]) }}>
    {{-- High-Fidelity Paint Brush Stroke Banner matching reference --}}
    <svg
        class="absolute inset-0 size-full pointer-events-none drop-shadow-[0_2px_6px_rgba(201,29,46,0.3)]"
        viewBox="0 0 420 46"
        preserveAspectRatio="none"
        fill="none"
        xmlns="http://www.w3.org/2000/svg"
    >
        {{-- Main Red Brush Body with Distressed Jagged Edges --}}
        <path
            d="M 28 6.5 
               C 35 6.2, 50 6.0, 80 5.8 
               L 330 5.8 
               C 350 6.0, 365 6.3, 375 6.8 
               L 402 7.2 
               L 378 10.5 
               L 416 12.0 
               L 384 15.5 
               L 418 18.0 
               L 388 21.0 
               L 412 24.5 
               L 380 27.5 
               L 405 31.0 
               L 368 34.5 
               C 355 37.0, 335 38.5, 310 39.0 
               L 75 39.0 
               C 52 38.8, 38 38.2, 28 37.2 
               L 12 34.0 
               L 26 30.5 
               L 8 26.5 
               L 24 23.0 
               L 6 18.5 
               L 25 15.0 
               L 14 11.5 
               L 28 6.5 Z"
            fill="#C91D2E"
        />

        {{-- Left Distressed Bristle Splatters & Streaks --}}
        <path d="M 3 19.5 L 11 19 L 8 21 L 2 21.5 Z" fill="#C91D2E" />
        <path d="M 5 27 L 13 26.5 L 10 28.5 L 4 29 Z" fill="#C91D2E" />
        <path d="M 8 13 L 15 12.5 L 13 14.5 L 7 15 Z" fill="#C91D2E" />
        <path d="M 9 33.5 L 17 33 L 14 35 L 8 35.5 Z" fill="#C91D2E" />

        {{-- Right Horizontal Dry-Brush Trails (Whiskers) --}}
        <path d="M 372 9.5 L 416 9.5 L 412 11 L 372 11 Z" fill="#C91D2E" />
        <path d="M 382 14 L 419 14.5 L 415 16 L 382 15.5 Z" fill="#C91D2E" />
        <path d="M 386 19 L 418 19.5 L 414 21 L 386 20.5 Z" fill="#C91D2E" />
        <path d="M 378 25 L 415 25.5 L 411 27 L 378 26.5 Z" fill="#C91D2E" />
        <path d="M 365 31.5 L 406 32 L 401 33.5 L 365 33 Z" fill="#C91D2E" />
    </svg>

    {{-- Bold Athletic White Headline Text --}}
    <span class="relative z-10 font-athletic text-[13px] sm:text-[15px] md:text-base font-extrabold tracking-[0.14em] text-white uppercase drop-shadow-[0_1px_2px_rgba(0,0,0,0.5)] whitespace-nowrap leading-none pt-0.5">
        {{ $text ?: $slot }}
    </span>
</div>
