<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 z-0 overflow-hidden']) }} data-hero-sky aria-hidden="true">
    <div class="absolute inset-0 bg-[#dbeaf5]"></div>

    <img
        src="{{ asset('images/lts/background.png') }}"
        alt=""
        class="absolute inset-0 size-full object-cover object-bottom md:object-[right_bottom]"
    >

    {{-- Left-side soft atmospheric wash to make left-aligned text crystal clear against trees and stadium --}}
    <div class="absolute inset-0 bg-gradient-to-r from-white/90 via-white/55 via-[42%] to-transparent to-[75%] md:from-white/95 md:via-white/60 md:via-[46%] md:to-transparent md:to-[75%]"></div>

    {{-- Seamless bottom fade into page body --}}
    <div class="absolute inset-0 bg-gradient-to-b from-transparent from-0% via-transparent via-[70%] to-white to-[100%]"></div>
</div>
