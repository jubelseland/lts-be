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

    {{-- Soft atmospheric left wash for headline & stats readability without hard boundaries --}}
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-white/92 via-white/65 via-35% to-transparent to-65%"></div>

    {{-- Player Cutout on Right Side (lts-player.png) - Scaled & Positioned with Clear Headroom --}}
    <div class="pointer-events-none absolute inset-x-0 bottom-0 mx-auto flex h-full w-full max-w-7xl items-end justify-end px-4 sm:px-6 md:px-8">
        <img
            src="{{ asset('images/lts/lts-player.png') }}"
            alt="Pemain Liga TopSkor"
            class="h-[300px] sm:h-[370px] md:h-[430px] lg:h-[490px] w-auto object-contain object-bottom drop-shadow-2xl translate-y-1 sm:translate-y-2"
        >
    </div>

    {{-- Seamless top gradient fade connecting white banner section into hero sky --}}
    <div class="pointer-events-none absolute inset-x-0 top-0 h-20 sm:h-24 md:h-32 bg-gradient-to-b from-white via-white/80 via-30% to-transparent z-10"></div>

    {{-- Subtle bottom edge blend into page --}}
    <div class="absolute inset-x-0 bottom-0 h-20 sm:h-28 bg-gradient-to-t from-white via-white/50 to-transparent"></div>
</div>
