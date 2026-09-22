<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 z-0 overflow-hidden']) }} data-hero-sky aria-hidden="true">
    <div class="absolute inset-0 bg-[#dbeaf5]"></div>

    {{-- Stadium & Field Scenic Background (bg.png) --}}
    <img
        src="{{ asset('images/lts/bg.png') }}"
        alt=""
        class="absolute inset-0 size-full object-cover object-bottom md:object-center"
    >

    {{-- Visible Moving Clouds in the Sky (Only over the sky area, behind player) --}}
    <div
        class="landing-cloud-sky-canopy pointer-events-none absolute inset-x-0 top-0 h-[46%] sm:h-[48%] md:h-[50%] overflow-hidden mix-blend-screen opacity-75 select-none"
        style="-webkit-mask-image: linear-gradient(to bottom, #000 0%, #000 50%, rgba(0, 0, 0, 0.4) 75%, transparent 100%); mask-image: linear-gradient(to bottom, #000 0%, #000 50%, rgba(0, 0, 0, 0.4) 75%, transparent 100%);"
        data-cloud-canopy
    >
        <div
            class="landing-cloud-strip hero-cloud-drift-1"
            style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}')"
        ></div>
        <div
            class="landing-cloud-strip landing-cloud-strip-slow hero-cloud-drift-2"
            style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}')"
        ></div>
    </div>

    {{-- Player Cutout on Right Side (lts-player.png) --}}
    <div class="pointer-events-none absolute inset-x-0 bottom-0 mx-auto flex h-full w-full max-w-7xl items-end justify-end px-4 sm:px-6 md:px-8">
        <img
            src="{{ asset('images/lts/lts-player.png') }}"
            alt="Pemain Liga TopSkor"
            class="h-[360px] sm:h-[440px] md:h-[520px] lg:h-[580px] w-auto object-contain object-bottom drop-shadow-2xl translate-y-2 sm:translate-y-3 md:translate-y-4"
        >
    </div>

    {{-- Top soft atmospheric fade from banner section --}}
    <div class="absolute inset-x-0 top-0 h-12 sm:h-16 bg-gradient-to-b from-white via-white/50 to-transparent"></div>

    {{-- Left-side soft atmospheric wash to make left-aligned text crystal clear against trees and stadium --}}
    <div class="absolute inset-0 bg-gradient-to-r from-white/95 via-white/70 via-[42%] to-transparent to-[75%] md:from-white/95 md:via-white/70 md:via-[46%] md:to-transparent md:to-[75%]"></div>

    {{-- Seamless bottom fade into page body --}}
    <div class="absolute inset-0 bg-gradient-to-b from-transparent from-0% via-transparent via-[80%] to-white to-[100%]"></div>
</div>
