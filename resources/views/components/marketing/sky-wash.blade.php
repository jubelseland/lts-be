<div {{ $attributes->merge(['class' => 'pointer-events-none absolute inset-0 isolate overflow-hidden']) }} data-sky-wash aria-hidden="true">
    <div class="absolute inset-0 bg-[#d7ebf8]"></div>
    <img
        src="{{ asset('images/landing/sky-hero.webp') }}"
        alt=""
        class="absolute inset-0 size-full object-cover object-center"
    >
    <div class="absolute inset-0 mix-blend-screen">
        <div
            class="landing-cloud-strip"
            style="background-image: url('{{ asset('images/landing/clouds-photo.webp') }}')"
        ></div>
    </div>
    <div class="absolute inset-0 mix-blend-screen">
        <div
            class="landing-cloud-strip landing-cloud-strip-slow"
            style="background-image: url('{{ asset('images/landing/clouds-photo.webp') }}')"
        ></div>
    </div>
    <div
        class="absolute inset-x-0 top-0 h-52 bg-linear-to-b from-white from-0% via-white via-[22%] via-white/45 via-[58%] to-transparent md:h-72"
    ></div>
    <div
        class="absolute inset-x-0 bottom-0 h-36 bg-linear-to-b from-transparent via-white/40 via-[40%] to-white md:h-48"
    ></div>
</div>
