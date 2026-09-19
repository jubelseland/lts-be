@props([
    'showName' => false,
])

<span {{ $attributes->merge(['class' => 'brand-marks inline-flex shrink-0 items-center gap-2']) }}>
    <img src="{{ asset('images/landing/logo-lts.png') }}" alt="Liga Top Skor" width="160" height="48"
        class="h-9 w-auto object-contain md:h-11">
</span>
