@php
    $appUrl = config('services.pwa.url');
    $features = [
        ['title' => 'Jadwal & absensi', 'text' => 'Lihat jadwal latihan dan catatan kehadiran.', 'icon' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5'],
        ['title' => 'Rapor & prestasi', 'text' => 'Ikuti perkembangan dan pencapaian pemain.', 'icon' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z'],
        ['title' => 'Tagihan SPP', 'text' => 'Cek tagihan dan lakukan pembayaran.', 'icon' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z'],
    ];
@endphp

@if (filled($appUrl))
    <section
        id="unduh-aplikasi"
        class="landing-reveal relative scroll-mt-24 overflow-hidden bg-white px-4 pb-16 sm:px-8"
        aria-labelledby="unduh-aplikasi-heading"
        data-landing-reveal
    >
        {{-- z-10 keeps the card above the white wash that app.css paints over the top of every landing section. --}}
        <div class="relative z-10 mx-auto max-w-7xl overflow-hidden rounded-[2rem] bg-gradient-to-br from-[#111d38] via-[#1c2a63] to-[#293B91] text-white shadow-[0_32px_90px_rgba(17,29,56,0.28)]">
            <div class="pointer-events-none absolute -bottom-40 -left-32 size-96 rounded-full bg-[#C91D2E]/30 blur-3xl" aria-hidden="true"></div>

            <div class="relative grid items-center gap-10 px-6 py-10 sm:px-12 lg:grid-cols-[1.25fr_1fr] lg:gap-8 lg:px-14 lg:py-8">
                <div class="flex flex-col items-start gap-5">
                    <div class="flex flex-col items-start gap-3">
                        <span class="rounded-full border border-white/15 bg-white/10 px-4 py-1.5 text-xs font-extrabold uppercase tracking-widest text-blue-100">
                            Aplikasi Liga TopSkor
                        </span>

                        <h2 id="unduh-aplikasi-heading" class="text-balance text-3xl font-extrabold leading-[1.12] tracking-tight sm:text-4xl xl:text-5xl">
                            Akademi ada di
                            <span class="bg-gradient-to-r from-[#A9B8FF] to-[#FF97A2] bg-clip-text text-transparent">genggaman Anda</span>
                        </h2>

                        <p class="max-w-xl text-base leading-relaxed text-slate-300 xl:text-lg">
                            Satu aplikasi untuk pemain dan orang tua. Pasang di HP, lalu buka langsung dari layar utama.
                        </p>
                    </div>

                    <ul class="flex flex-col gap-3">
                        @foreach ($features as $feature)
                            <li class="flex items-center gap-3.5">
                                <span class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-white/10 bg-white/10 text-[#A9B8FF]">
                                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $feature['icon'] }}" />
                                    </svg>
                                </span>
                                <span class="flex flex-col">
                                    <span class="text-sm font-bold">{{ $feature['title'] }}</span>
                                    <span class="text-xs text-slate-300 sm:text-sm">{{ $feature['text'] }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>

                    <div class="flex w-full flex-col gap-5 border-t border-white/10 pt-5 sm:flex-row sm:items-center">
                        <div class="hidden shrink-0 rounded-2xl bg-white p-2.5 shadow-lg lg:block">
                            <img
                                src="data:image/svg+xml;base64,{{ base64_encode((string) \F9WebLtd\QrCode\Facades\QrCode::format('svg')->size(96)->margin(0)->generate($appUrl)) }}"
                                alt="Kode QR untuk membuka aplikasi Liga TopSkor di HP"
                                width="96"
                                height="96"
                                class="size-24"
                            >
                        </div>

                        <div class="flex flex-col items-start gap-2.5">
                            <p class="hidden text-sm font-semibold text-blue-100 lg:block">Pindai dengan kamera HP, atau klik tombol.</p>

                            <a
                                href="{{ $appUrl }}"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex min-h-12 w-full items-center justify-center gap-2.5 rounded-full bg-gradient-to-r from-[#DC2436] to-[#B01729] px-8 text-base font-bold shadow-lg shadow-black/25 transition-all duration-200 hover:scale-105 hover:shadow-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white active:scale-95 sm:w-auto"
                            >
                                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2.2" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                                Pasang Aplikasi
                            </a>

                            <p class="max-w-sm text-xs leading-relaxed text-slate-300">
                                Tanpa Play Store atau App Store. Di Chrome pilih <strong class="text-white">Install app</strong>, di Safari pilih <strong class="text-white">Add to Home Screen</strong>.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="relative flex justify-center">
                    <div class="pointer-events-none absolute inset-0 flex items-center justify-center" aria-hidden="true">
                        <div class="absolute size-72 rounded-full bg-[#5B6FE0]/35 blur-3xl"></div>
                        <div class="absolute size-[22rem] shrink-0 rounded-full border border-white/10 sm:size-[25rem]"></div>
                        <div class="absolute size-[29rem] shrink-0 rounded-full border border-white/5 sm:size-[32rem]"></div>
                    </div>

                    <img
                        src="{{ asset('images/landing/app-portal-phone.webp') }}"
                        alt="Tampilan beranda aplikasi Liga TopSkor di HP"
                        width="363"
                        height="764"
                        loading="lazy"
                        decoding="async"
                        class="relative h-auto w-64 drop-shadow-[0_30px_45px_rgba(0,0,0,0.45)] lg:h-[clamp(26rem,calc(100svh-12rem),34rem)] lg:w-auto"
                    >
                </div>
            </div>
        </div>
    </section>
@endif
