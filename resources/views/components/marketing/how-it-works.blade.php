@php
    $steps = [
        [
            'title' => 'Admin kelola di web',
            'summary' => 'Data siswa, kelompok, jadwal, dan tagihan disiapkan dari satu tempat.',
            'eyebrow' => 'Panel admin',
            'caption' => 'Satu tempat untuk data berat. Bukan spreadsheet tercecer.',
            'image' => 'sec4.jpeg',
            'alt' => 'Pengelola menyiapkan data SSB dari web',
        ],
        [
            'title' => 'Pelatih input di lapangan',
            'summary' => 'Absensi dan penilaian dicatat lewat PWA saat aktivitas masih berlangsung.',
            'eyebrow' => 'Sesi latihan',
            'caption' => 'Setelah peluit, datanya sudah ada. Bukan diketik ulang malam hari.',
            'image' => 'sec2.jpeg',
            'alt' => 'Pemain SSB sedang latihan',
        ],
        [
            'title' => 'Orang tua pantau dari HP',
            'summary' => 'Kehadiran, progres, informasi, dan pembayaran hadir dalam akses yang ringkas.',
            'eyebrow' => 'PWA orang tua',
            'caption' => 'Orang tua melihat yang perlu, tanpa menunggu kabar dari grup chat.',
            'image' => 'mock2.png',
            'alt' => 'Pratinjau aplikasi orang tua',
        ],
    ];
@endphp

<section
    id="cara-kerja"
    class="landing-reveal relative scroll-mt-28 bg-white py-16 md:py-20"
    data-landing-reveal
    x-data="howItWorks({{ count($steps) }})"
    @mouseenter="pause()"
    @mouseleave="resume()"
>
    <div class="relative z-10 mx-auto max-w-6xl px-6">
        <div class="grid items-center gap-12 lg:grid-cols-[0.9fr_1.1fr] lg:gap-16">
            <div>
                <p class="text-sm font-semibold tracking-[0.16em] text-pitch uppercase">Cara kerja</p>
                <h2 class="mt-3 text-3xl font-bold tracking-tight text-balance md:text-5xl">
                    Data bergerak bersama tim.
                </h2>

                <ol class="relative mt-10">
                    <span class="absolute top-1 bottom-3 left-0.75 w-px bg-line" aria-hidden="true"></span>

                    @foreach ($steps as $index => $step)
                        <li class="relative">
                            <span
                                class="absolute top-1 left-0 w-1.5 rounded-full bg-pitch transition-all duration-500"
                                :class="active === {{ $index }} ? 'h-[calc(100%-1.25rem)] opacity-100' : 'h-0 opacity-0'"
                                aria-hidden="true"
                            ></span>
                            <button
                                type="button"
                                class="w-full pl-7 text-left {{ $index === array_key_last($steps) ? 'pb-0' : 'pb-6' }}"
                                @click="goTo({{ $index }})"
                                :aria-current="active === {{ $index }} ? 'step' : false"
                            >
                                <p
                                    class="text-lg font-semibold transition-colors duration-300"
                                    :class="active === {{ $index }} ? 'text-ink' : 'text-mute'"
                                >
                                    {{ $step['title'] }}
                                </p>
                                <p
                                    class="grid transition-[grid-template-rows,opacity,margin] duration-300"
                                    :class="active === {{ $index }} ? 'mt-2 grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'"
                                >
                                    <span class="overflow-hidden text-sm text-mute md:text-base">{{ $step['summary'] }}</span>
                                </p>
                            </button>
                        </li>
                    @endforeach
                </ol>
            </div>

            <article class="overflow-hidden rounded-[1.75rem] border border-line bg-white shadow-[0_24px_60px_rgba(15,23,42,0.08)]">
                <div class="h-1 bg-mist">
                    <template x-for="tick in [active]" :key="tick">
                        <div
                            class="landing-flow-progress h-full bg-pitch"
                            :class="paused && 'is-paused'"
                        ></div>
                    </template>
                </div>

                @foreach ($steps as $index => $step)
                    <div x-show="active === {{ $index }}" x-cloak>
                        <div class="flex items-center justify-between px-5 pt-4">
                            <p class="text-xs font-semibold tracking-wide text-mute uppercase">{{ $step['eyebrow'] }}</p>
                            <p class="font-mono text-xs text-mute">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }} / {{ str_pad((string) count($steps), 2, '0', STR_PAD_LEFT) }}</p>
                        </div>
                        <div class="min-h-72 px-5 py-4">
                            <img
                                src="{{ asset('images/landing/'.$step['image']) }}"
                                alt="{{ $step['alt'] }}"
                                class="h-72 w-full rounded-2xl object-cover {{ $step['image'] === 'mock2.png' ? 'object-top' : '' }}"
                                loading="lazy"
                            >
                        </div>
                        <div class="flex items-center justify-between gap-4 border-t border-line px-5 py-3">
                            <p class="text-sm text-mute">{{ $step['caption'] }}</p>
                            <div class="flex shrink-0 gap-2">
                                <button
                                    type="button"
                                    class="inline-flex size-9 items-center justify-center rounded-full border border-line hover:bg-mist"
                                    @click="prev()"
                                    aria-label="Langkah sebelumnya"
                                >
                                    <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                        <path d="M12.5 5 7.5 10l5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex size-9 items-center justify-center rounded-full border border-line hover:bg-mist"
                                    @click="next()"
                                    aria-label="Langkah berikutnya"
                                >
                                    <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                                        <path d="M7.5 5 12.5 10l-5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>
                @endforeach
            </article>
        </div>
    </div>
</section>
