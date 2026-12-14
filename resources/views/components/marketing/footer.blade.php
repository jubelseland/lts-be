@php
    $isTenantPortal = request()->routeIs('tenant-portal.*');
    $platformOrigin = $isTenantPortal ? request()->getScheme() . '://' . config('tenancy.base_domain') : null;
    $platformRoute = function (string $routeName) use ($isTenantPortal, $platformOrigin): string {
        return $isTenantPortal ? $platformOrigin . route($routeName, [], false) : route($routeName);
    };
    $homePrefix = request()->routeIs('home') ? '' : $platformRoute('home');
    $links = [
        ['href' => $homePrefix . '#fitur', 'label' => 'Fitur'],
        ['href' => $homePrefix . '#temukan-ssb', 'label' => 'Temukan SSB'],
        ['href' => $platformRoute('tenant-applications.create'), 'label' => 'Gabung sebagai SSB'],
        ['href' => $platformRoute('public.competitions.index'), 'label' => 'Kompetisi'],
        ['href' => $platformRoute('public.matches.index'), 'label' => 'Pertandingan'],
        ['href' => $platformRoute('news.index'), 'label' => 'Berita'],
    ];
@endphp

<div class="relative w-full bg-white overflow-hidden">
    <footer
        data-landing-reveal
        data-footer-reveal
        {{ $attributes->merge([
            'class' => 'landing-reveal landing-footer-btn relative w-full overflow-hidden rounded-t-[40px] sm:rounded-t-[56px] md:rounded-t-[72px] lg:rounded-t-[90px] bg-gradient-to-b from-[#162137] via-[#0F1728] to-[#080D1A] border-t border-white/[0.14] shadow-[inset_0_1px_1px_rgba(255,255,255,0.25)] pt-16 sm:pt-20 pb-10 sm:pb-12 text-white'
        ]) }}
    >
        {{-- Top Specular Button Highlight Rim --}}
        <div class="footer-specular-rim pointer-events-none absolute top-0 left-1/2 -translate-x-1/2 h-[1px] w-full max-w-5xl bg-gradient-to-r from-transparent via-white/50 to-transparent" aria-hidden="true"></div>

        {{-- Ambient Corner Glow Lights --}}
        <div class="footer-ambient-glow pointer-events-none absolute -top-24 -left-24 size-80 rounded-full bg-[#293B91]/30 blur-3xl" aria-hidden="true"></div>
        <div class="footer-ambient-glow pointer-events-none absolute -bottom-24 -right-24 size-80 rounded-full bg-[#C91D2E]/20 blur-3xl" aria-hidden="true"></div>

        <div class="relative z-10 mx-auto max-w-7xl px-4 md:px-8 pt-4">

            <div class="grid grid-cols-1 gap-10 border-b border-white/10 pb-12 md:grid-cols-12">
                {{-- Kolom 1: Sekretariat & Kontak (Awal teks sejajar Logo) --}}
                <div class="footer-col footer-col-1 space-y-3 md:col-span-5">
                    <h3 class="mb-3 text-xs font-bold tracking-wider text-slate-400 uppercase">Sekretariat & Kontak</h3>
                    <div class="flex items-center gap-3">
                        <div class="flex items-center justify-center rounded-lg bg-white p-1 shadow-xs shrink-0">
                            <img loading="lazy" decoding="async" src="{{ asset('images/landing/logo-lts.png') }}" alt="Liga TopSkor Logo" class="h-7 w-auto object-contain">
                        </div>
                        <span class="text-sm sm:text-base font-bold text-white tracking-wide">LIGA TOPSKOR INDONESIA</span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                        Komplek Gelora Bung Karno (GBK), VIP Barat<br>
                        Jl. Pintu Satu Senayan, Gelora, Tanah Abang<br>
                        Jakarta Pusat, DKI Jakarta 10270
                    </p>
                    <div class="pt-2 flex flex-col gap-2 text-xs sm:text-sm text-slate-300">
                        <a href="mailto:info@ligatopskor.id" class="hover:text-[#38bdf8] transition-colors flex items-center gap-2">
                            <svg class="size-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                            </svg>
                            <span>info@ligatopskor.id</span>
                        </a>
                        <a href="tel:+6281234567890" class="hover:text-[#38bdf8] transition-colors flex items-center gap-2">
                            <svg class="size-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" />
                            </svg>
                            <span>+62 812-3456-7890</span>
                        </a>
                    </div>
                </div>

                {{-- Kolom 2: Menu Navigasi (Tengah simetris) --}}
                <div class="footer-col footer-col-2 space-y-3 md:col-span-2 md:justify-self-center">
                    <h3 class="mb-3 text-xs font-bold tracking-wider text-slate-400 uppercase">Menu Navigasi</h3>
                    <ul class="space-y-2.5 text-sm font-medium text-slate-300">
                        @foreach ($links as $link)
                            <li>
                                <a href="{{ $link['href'] }}"
                                    class="group inline-flex items-center gap-2 transition-colors hover:text-[#38bdf8]">
                                    <svg class="size-3.5 text-slate-500 transition-transform duration-200 group-hover:translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                                    </svg>
                                    <span>{{ $link['label'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- Kolom 3: Developed By / Technology Partner (Akhir teks sejajar Tombol Masuk) --}}
                <div class="footer-col footer-col-3 space-y-3 md:col-span-5 md:text-right">
                    <h3 class="mb-3 text-xs font-bold tracking-wider text-slate-400 uppercase">Developed By • Technology Partner</h3>
                    <div class="flex items-center gap-2.5 md:justify-end">
                        <img loading="lazy" decoding="async" src="{{ asset('images/lts/image.png') }}" alt="Jubelse Logo" class="size-8 rounded-full object-contain shrink-0 shadow-sm">
                        <span class="text-sm sm:text-base font-bold text-white tracking-wide">PT. JUBELSE LAND INDONESIA</span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-300 leading-relaxed">
                        Apartemen Paragon Village, Blok CLG-00G<br>
                        Jl. Raya Binong Kavling 9 RT007 RW002<br>
                        Binong Curug, Tangerang 15810
                    </p>
                    <div class="pt-1">
                        <a href="tel:+6285694352237" class="hover:text-[#38bdf8] transition-colors inline-flex items-center gap-2 text-xs sm:text-sm text-slate-300">
                            <svg class="size-4 text-slate-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" />
                            </svg>
                            <span>+62 856-9435-2237</span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="footer-copyright py-6 text-center text-xs text-slate-400">
                <p>&copy; {{ now()->year }} Liga TopSkor Indonesia. Hak Cipta Dilindungi.</p>
            </div>

            <div class="footer-wordmark mt-4 flex w-full items-end justify-center select-none overflow-hidden pt-2">
                <p class="landing-wordmark block text-center w-full text-[11vw] xl:text-[124px] leading-none font-black tracking-tighter text-white/30 whitespace-nowrap">LIGA TOPSKOR</p>
            </div>
        </div>
    </footer>
</div>

