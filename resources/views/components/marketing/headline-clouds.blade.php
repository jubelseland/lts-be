@props([
    'variant' => 'light', // 'light' | 'dark'
])

<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 overflow-hidden select-none']) }} aria-hidden="true">
    @if ($variant === 'dark')
        {{-- Ambient Dark Cloud Glow --}}
        <div class="absolute inset-0 bg-[radial-gradient(ellipse_at_center,_rgba(59,130,246,0.18)_0%,_rgba(30,43,107,0.10)_50%,_transparent_75%)]"></div>

        {{-- Drifting Screen Clouds for Dark Section --}}
        <div class="landing-cloud-sky-canopy absolute inset-0 mix-blend-screen opacity-45" data-cloud-canopy>
            <div
                class="landing-cloud-strip landing-cloud-strip-header"
                style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}')"
            ></div>
            <div
                class="landing-cloud-strip landing-cloud-strip-slow landing-cloud-strip-header-slow"
                style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}')"
            ></div>
        </div>
    @else
        {{-- Full-Width Ultra-Realistic Daytime Sky Atmosphere Canopy with Seamless Feathering --}}
        <div
            class="landing-cloud-sky-canopy absolute inset-0"
            style="-webkit-mask-image: linear-gradient(to bottom, transparent 0%, rgba(0,0,0,0.25) 8%, rgba(0,0,0,0.85) 22%, #000 35%, #000 65%, rgba(0,0,0,0.7) 82%, transparent 100%); mask-image: linear-gradient(to bottom, transparent 0%, rgba(0,0,0,0.25) 8%, rgba(0,0,0,0.85) 22%, #000 35%, #000 65%, rgba(0,0,0,0.7) 82%, transparent 100%);"
            data-cloud-canopy
        >
            {{-- 1. Real Daytime Sky Photo with Subtle Panoramic Floating Drift --}}
            <div class="absolute -inset-x-6 -inset-y-3 overflow-hidden">
                <img
                    src="{{ asset('images/landing/sky-hero.jpg') }}"
                    alt=""
                    class="absolute inset-0 size-full object-cover object-[center_top] opacity-75 transform-gpu motion-safe:animate-[sky-photo-breathe_80s_ease-in-out_infinite_alternate]"
                >
            </div>

            {{-- 2. Soft Natural Atmospheric Sunbeam & Sky Blue Harmonizer --}}
            <div class="absolute inset-0 bg-gradient-to-b from-[#38bdf8]/15 via-[#60a5fa]/8 to-transparent"></div>
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_70%_50%_at_18%_15%,_rgba(255,255,255,0.40)_0%,_transparent_70%)]"></div>

            {{-- 3. Realistic Feathered Drifting Clouds with Parallax Depth --}}
            <div class="absolute inset-0 mix-blend-screen opacity-45">
                <div
                    class="landing-cloud-strip"
                    style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}')"
                ></div>
            </div>
            <div class="absolute inset-0 mix-blend-screen opacity-30">
                <div
                    class="landing-cloud-strip landing-cloud-strip-slow"
                    style="background-image: url('{{ asset('images/landing/clouds-photo.jpg') }}')"
                ></div>
            </div>

            {{-- 4. Soft Atmospheric Sunlight Radial Diffusion for 100% Crisp Headline Readability --}}
            <div class="absolute inset-0 bg-[radial-gradient(ellipse_80%_65%_at_50%_42%,rgba(255,255,255,0.75)_0%,rgba(255,255,255,0.30)_50%,transparent_85%)]"></div>

            {{-- 5. Seamless Feathered Top & Bottom Mist Gradients --}}
            <div class="absolute inset-x-0 top-0 h-28 bg-gradient-to-b from-white/90 via-white/30 to-transparent"></div>
            <div class="absolute inset-x-0 bottom-0 h-44 bg-gradient-to-b from-transparent via-white/50 to-white"></div>
        </div>
    @endif
</div>
