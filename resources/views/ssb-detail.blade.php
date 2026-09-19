@extends('layouts.marketing')

@section('content')
    <x-marketing.header />

    <main id="main-content" class="min-h-screen bg-slate-50 selection:bg-[#293B91] selection:text-white" x-data="{
        lightboxOpen: false,
        activeImage: null,
        activeTitle: '',
        activeCaption: '',
        activeCategory: '',
        galleryItems: {{ Js::from($ssb['gallery'] ?? []) }},
        activeSection: 'tentang',
        navSections: [
            { id: 'tentang', num: '01', label: 'Tentang SSB' },
            { id: 'status-pendaftaran', num: '02', label: 'Status Pendaftaran' },
            { id: 'jadwal-lokasi', num: '03', label: 'Jadwal & Lokasi' },
            { id: 'biaya', num: '04', label: 'Informasi Biaya' },
            { id: 'galeri', num: '05', label: 'Galeri Kegiatan' },
            { id: 'dokumen', num: '06', label: 'Dokumen Pendaftaran' }
        ],
        scrollTo(id) {
            this.activeSection = id;
            const el = document.getElementById(id);
            if (el) {
                const yOffset = -90;
                const y = el.getBoundingClientRect().top + window.pageYOffset + yOffset;
                window.scrollTo({ top: y, behavior: 'smooth' });
            }
        },
        initScrollSpy() {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        this.activeSection = entry.target.id;
                    }
                });
            }, {
                rootMargin: '-20% 0px -55% 0px',
                threshold: 0
            });

            this.navSections.forEach(sec => {
                const el = document.getElementById(sec.id);
                if (el) observer.observe(el);
            });
        },
        openLightbox(item) {
            this.activeImage = item.src;
            this.activeTitle = item.title;
            this.activeCaption = item.caption;
            this.activeCategory = item.category;
            this.lightboxOpen = true;
            document.body.classList.add('overflow-hidden');
        },
        closeLightbox() {
            this.lightboxOpen = false;
            document.body.classList.remove('overflow-hidden');
        },
        nextImage() {
            const idx = this.galleryItems.findIndex(i => i.src === this.activeImage);
            const nextIdx = (idx + 1) % this.galleryItems.length;
            const nextItem = this.galleryItems[nextIdx];
            this.openLightbox(nextItem);
        },
        prevImage() {
            const idx = this.galleryItems.findIndex(i => i.src === this.activeImage);
            const prevIdx = (idx - 1 + this.galleryItems.length) % this.galleryItems.length;
            const prevItem = this.galleryItems[prevIdx];
            this.openLightbox(prevItem);
        }
    }" x-init="initScrollSpy()">
        {{-- HERO SECTION: STADIUM BACKGROUND & FLOATING PROFILE CARD --}}
        <section class="relative pt-24 pb-16 md:pt-28 md:pb-24 overflow-hidden bg-slate-950 text-white">
            {{-- Stadium Background Image with Parallax / Zoom Feel --}}
            <div class="absolute inset-0 z-0">
                <img
                    src="{{ $ssb['hero_stadium_image'] }}"
                    alt="{{ $ssb['name'] }} Homebase Stadium"
                    class="size-full object-cover object-center scale-105 transition-transform duration-1000 ease-out"
                >
                {{-- Cinematic Gradients & Noise Overlay --}}
                <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/75 to-black/45"></div>
                <div class="absolute inset-0 bg-radial from-transparent via-slate-950/60 to-slate-950"></div>
            </div>

            <div class="relative z-10 mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                {{-- Breadcrumb Navigation --}}
                <nav class="flex items-center gap-2 text-xs font-medium text-slate-300/80 mb-6 sm:mb-8" aria-label="Breadcrumb">
                    <a href="{{ route('home') }}" class="hover:text-white transition-colors flex items-center gap-1">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                        </svg>
                        <span>Beranda</span>
                    </a>
                    <span>/</span>
                    <a href="{{ route('home') }}#fitur" class="hover:text-white transition-colors">Direktori SSB</a>
                    <span>/</span>
                    <span class="text-white font-semibold truncate">{{ $ssb['name'] }}</span>
                </nav>

                {{-- Hero Banner Profile Card --}}
                <div class="rounded-3xl border border-white/15 bg-white/10 p-6 sm:p-8 md:p-10 backdrop-blur-xl shadow-2xl shadow-black/40">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-8">
                        {{-- Left: Logo + Info Details --}}
                        <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5 sm:gap-7">
                            {{-- Logo Badge --}}
                            <div class="relative size-24 sm:size-28 md:size-32 rounded-3xl bg-white p-2.5 shadow-xl ring-2 ring-white/30 shrink-0 flex items-center justify-center overflow-hidden">
                                <img
                                    src="{{ $ssb['logo'] }}"
                                    alt="Logo {{ $ssb['name'] }}"
                                    class="size-full object-contain"
                                >
                            </div>

                            {{-- Title, Tags, Location, Rating --}}
                            <div class="space-y-2.5">
                                <div class="flex items-center gap-2.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/20 border border-emerald-400/40 px-3 py-0.5 text-xs font-bold text-emerald-300">
                                        <svg class="size-3.5" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                                        </svg>
                                        <span>Terverifikasi Resmi PSSI</span>
                                    </span>
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-500/20 border border-blue-400/30 px-3 py-0.5 text-xs font-semibold text-blue-200">
                                        <span class="size-1.5 rounded-full bg-blue-400"></span>
                                        <span>Rapor Digital LTS</span>
                                    </span>
                                </div>

                                <h1 class="text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight text-white leading-tight">
                                    {{ $ssb['name'] }}
                                </h1>

                                <p class="text-sm sm:text-base font-medium text-slate-200/90 max-w-2xl">
                                    {{ $ssb['tagline'] }}
                                </p>

                                {{-- Meta Row: Pin Location & Rating --}}
                                <div class="flex items-center gap-4 sm:gap-6 flex-wrap pt-1 text-xs sm:text-sm text-slate-300">
                                    <div class="flex items-center gap-1.5">
                                        <svg class="size-4 text-[#C91D2E] shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                        </svg>
                                        <span class="font-semibold text-white">{{ $ssb['city'] }}</span>, <span>{{ $ssb['province'] }}</span>
                                    </div>

                                    <div class="flex items-center gap-1.5 bg-black/30 rounded-full px-3 py-1 border border-white/10">
                                        <div class="flex items-center text-amber-400">
                                            @for ($i = 0; $i < 5; $i++)
                                                <svg class="size-4 fill-amber-400" viewBox="0 0 20 20">
                                                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
                                                </svg>
                                            @endfor
                                        </div>
                                        <span class="font-bold text-white">{{ $ssb['rating'] }}</span>
                                        <span class="text-slate-400 text-xs">({{ $ssb['reviews_count'] }})</span>
                                    </div>

                                    <div class="flex items-center gap-1.5 text-blue-300 font-semibold text-xs">
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                        </svg>
                                        <span>{{ $ssb['active_students'] }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Right: CTA Buttons & Quick Badge --}}
                        <div class="flex flex-col sm:flex-row lg:flex-col gap-3 shrink-0 lg:w-64">
                            <a
                                href="{{ url('/app/login') }}"
                                class="group relative inline-flex items-center justify-center gap-2.5 rounded-2xl bg-gradient-to-r from-[#C91D2E] via-[#D82638] to-[#A31624] px-7 py-3.5 text-sm sm:text-base font-bold text-white shadow-xl shadow-red-900/40 transition-all duration-300 hover:scale-[1.03] hover:shadow-2xl hover:shadow-red-900/60 active:scale-95 cursor-pointer text-center"
                            >
                                <span class="relative z-10">Daftar Akademi</span>
                                <svg class="size-4.5 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                </svg>
                            </a>

                            <a
                                href="#jadwal-lokasi"
                                @click.prevent="scrollTo('jadwal-lokasi')"
                                class="inline-flex items-center justify-center gap-2 rounded-2xl border border-white/20 bg-white/10 hover:bg-white/15 px-5 py-3 text-xs sm:text-sm font-bold text-white transition-colors text-center cursor-pointer"
                            >
                                <svg class="size-4 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 9v7.5" />
                                </svg>
                                <span>Lihat Jadwal & Lokasi</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- FLOATING SIDE SECTION INDICATOR (GARIS-GARIS DARI SAMPING) --}}
        <aside
            aria-label="Navigasi Halaman"
            class="fixed right-3 sm:right-6 top-1/2 -translate-y-1/2 z-40 hidden md:flex flex-col items-end pointer-events-auto select-none"
        >
            <div class="flex flex-col items-end gap-3 bg-white/80 hover:bg-white/95 backdrop-blur-md px-3 py-4 rounded-2xl border border-slate-200/80 shadow-xl shadow-slate-900/5 transition-all duration-300">
                <template x-for="(sec, idx) in navSections" :key="sec.id">
                    <button
                        type="button"
                        @click="scrollTo(sec.id)"
                        class="group relative flex items-center gap-2.5 py-1 cursor-pointer focus:outline-none"
                        :aria-label="sec.label"
                    >
                        {{-- Tooltip / Title on hover --}}
                        <span
                            class="pointer-events-none absolute right-full mr-3 whitespace-nowrap rounded-lg bg-slate-900/95 backdrop-blur-xs px-2.5 py-1 text-xs font-semibold text-white shadow-lg opacity-0 -translate-x-1 group-hover:opacity-100 group-hover:translate-x-0 transition-all duration-200"
                            x-text="(idx + 1) + '. ' + sec.label"
                        ></span>

                        {{-- Section Number --}}
                        <span
                            class="text-[10px] font-mono font-bold transition-colors duration-200"
                            :class="activeSection === sec.id ? 'text-[#293B91] font-extrabold' : 'text-slate-400 group-hover:text-slate-600'"
                            x-text="sec.num"
                        ></span>

                        {{-- Garis Garis (Line Indicator) --}}
                        <span
                            class="block rounded-full transition-all duration-300 ease-out"
                            :class="activeSection === sec.id
                                ? 'w-9 h-[3.5px] bg-[#293B91] shadow-xs shadow-[#293B91]/40'
                                : 'w-4 h-[2px] bg-slate-300 group-hover:w-7 group-hover:bg-slate-400'"
                        ></span>
                    </button>
                </template>
            </div>
        </aside>

        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 py-12 md:py-16 space-y-16 sm:space-y-20">
            
            {{-- 1. TENTANG SSB --}}
            <section id="tentang" class="scroll-mt-32">
                <div class="flex items-center gap-3 mb-6">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-[#293B91] text-white font-bold text-sm">1</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Tentang Akademi</h2>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    {{-- Deskripsi, Visi, Misi --}}
                    <div class="lg:col-span-2 space-y-6">
                        <div class="rounded-3xl bg-white p-6 sm:p-8 border border-slate-200/80 shadow-sm space-y-6">
                            <div>
                                <h3 class="text-lg font-bold text-slate-900 mb-2">Filosofi & Profil Singkat</h3>
                                <p class="text-slate-600 leading-relaxed text-sm sm:text-base">
                                    {{ $ssb['description'] }}
                                </p>
                            </div>

                            <div class="border-t border-slate-100 pt-5">
                                <h3 class="text-lg font-bold text-slate-900 mb-2 flex items-center gap-2">
                                    <svg class="size-5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    </svg>
                                    <span>Visi Akademi</span>
                                </h3>
                                <p class="text-slate-600 text-sm sm:text-base font-medium italic bg-slate-50 p-3.5 rounded-2xl border border-slate-200/60">
                                    "{{ $ssb['vision'] }}"
                                </p>
                            </div>

                            <div class="border-t border-slate-100 pt-5">
                                <h3 class="text-lg font-bold text-slate-900 mb-3">Misi Pembinaan</h3>
                                <ul class="space-y-2.5">
                                    @foreach ($ssb['missions'] as $mission)
                                        <li class="flex items-start gap-3 text-sm text-slate-700">
                                            <div class="flex size-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-600 mt-0.5">
                                                <svg class="size-3" fill="currentColor" viewBox="0 0 20 20">
                                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                                                </svg>
                                            </div>
                                            <span>{{ $mission }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>

                        {{-- Kurikulum Banner --}}
                        <div class="rounded-3xl bg-gradient-to-r from-[#293B91] to-[#1E2B6B] p-6 sm:p-8 text-white shadow-md">
                            <div class="flex items-start gap-4">
                                <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/15 border border-white/20">
                                    <svg class="size-6 text-white" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.26 10.147a60.438 60.438 0 0 0-.491 6.347A48.62 48.62 0 0 1 12 20.904a48.62 48.62 0 0 1 8.232-4.41 60.46 60.46 0 0 0-.491-6.347m-15.482 0a50.636 50.636 0 0 0-2.658-.813A59.906 59.906 0 0 1 12 3.493a59.903 59.903 0 0 1 10.399 5.84c-.896.248-1.783.52-2.658.814m-15.482 0A50.717 50.717 0 0 1 12 13.489a50.702 50.702 0 0 1 7.74-3.342M6.75 15a.75.75 0 1 0 0-1.5.75.75 0 0 0 0 1.5Zm0 0v-3.675A55.378 55.378 0 0 1 12 8.443m-7.007 11.55A5.981 5.981 0 0 0 6.75 15.75v-1.5" />
                                    </svg>
                                </div>
                                <div>
                                    <span class="text-xs font-bold uppercase tracking-wider text-blue-200">Standar Kurikulum</span>
                                    <h4 class="text-lg sm:text-xl font-bold mt-0.5">{{ $ssb['curriculum'] }}</h4>
                                    <p class="text-xs sm:text-sm text-slate-200/90 mt-2 leading-relaxed">
                                        Setiap siswa dipandu dengan modul berjenjang berdasarkan usia biologis & psikomotorik, diiringi evaluasi fisik berkala dan rapor digital.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Staf Pelatih & Fasilitas --}}
                    <div class="space-y-6">
                        {{-- Staf Pelatih --}}
                        <div class="rounded-3xl bg-white p-6 border border-slate-200/80 shadow-sm">
                            <h3 class="text-base font-bold text-slate-900 mb-4 flex items-center justify-between">
                                <span>Tim Pelatih Berlisensi</span>
                                <span class="text-xs font-normal text-slate-500">Resmi AFC & PSSI</span>
                            </h3>

                            <div class="space-y-4">
                                @foreach ($ssb['coaches'] as $coach)
                                    <div class="flex items-center gap-3.5 p-3 rounded-2xl bg-slate-50 border border-slate-200/70">
                                        <img
                                            src="{{ $coach['photo'] }}"
                                            alt="{{ $coach['name'] }}"
                                            class="size-12 rounded-xl object-cover shrink-0 ring-1 ring-slate-200"
                                        >
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-slate-900 truncate">{{ $coach['name'] }}</p>
                                            <p class="text-[11px] font-semibold text-[#293B91]">{{ $coach['role'] }}</p>
                                            <span class="inline-block text-[10px] font-bold text-emerald-700 bg-emerald-100/70 px-2 py-0.5 rounded-md mt-0.5">
                                                {{ $coach['license'] }}
                                            </span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        {{-- Fasilitas --}}
                        <div class="rounded-3xl bg-white p-6 border border-slate-200/80 shadow-sm">
                            <h3 class="text-base font-bold text-slate-900 mb-4">Fasilitas Utama</h3>
                            <div class="space-y-3">
                                @foreach ($ssb['facilities'] as $fac)
                                    <div class="flex items-start gap-3 text-xs">
                                        <div class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#293B91] font-bold">
                                            ✓
                                        </div>
                                        <div>
                                            <p class="font-bold text-slate-800">{{ $fac['name'] }}</p>
                                            <p class="text-slate-500 text-[11px] mt-0.5">{{ $fac['desc'] }}</p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- 2. STATUS PENDAFTARAN & LIGA RESMI --}}
            <section id="status-pendaftaran" class="scroll-mt-32">
                <div class="flex items-center gap-3 mb-6">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-[#293B91] text-white font-bold text-sm">2</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Status Pendaftaran</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    {{-- Card 1: Kuota Tersedia --}}
                    <div class="rounded-3xl bg-white p-6 sm:p-7 border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 px-3 py-1 text-xs font-bold">
                                    <span class="size-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                    <span>{{ $ssb['registration']['status'] }}</span>
                                </span>
                                <span class="text-xs font-bold text-rose-600 bg-rose-50 border border-rose-200 px-2.5 py-0.5 rounded-full">
                                    {{ $ssb['registration']['deadline_badge'] }}
                                </span>
                            </div>

                            <h3 class="text-3xl font-black text-slate-900 mt-4 tracking-tight">
                                {{ $ssb['registration']['quota_available'] }}
                            </h3>
                            <p class="text-xs text-slate-500 mt-1 font-medium">
                                Dari total kuota {{ $ssb['registration']['quota_total'] }} siswa gelombang ini.
                            </p>

                            {{-- Visual Progress Bar --}}
                            <div class="mt-4 space-y-1.5">
                                <div class="flex justify-between text-xs font-semibold text-slate-600">
                                    <span>Terisi {{ $ssb['registration']['quota_filled'] }} siswa</span>
                                    <span>{{ $ssb['registration']['quota_percentage'] }}%</span>
                                </div>
                                <div class="h-3 w-full rounded-full bg-slate-100 overflow-hidden p-0.5 border border-slate-200/70">
                                    <div
                                        class="h-full rounded-full bg-gradient-to-r from-blue-500 to-[#293B91] transition-all duration-1000"
                                        style="width: {{ $ssb['registration']['quota_percentage'] }}%"
                                    ></div>
                                </div>
                            </div>
                        </div>

                        <div class="pt-5 border-t border-slate-100 mt-6 text-xs text-slate-600 space-y-1">
                            <p><strong class="text-slate-800">Batas Waktu:</strong> {{ $ssb['registration']['deadline_date'] }}</p>
                            <p><strong class="text-slate-800">Kelompok Usia:</strong> {{ $ssb['registration']['age_groups'] }}</p>
                        </div>
                    </div>

                    {{-- Card 2 & 3: Liga Resmi yang Diikuti --}}
                    <div class="md:col-span-2 rounded-3xl bg-white p-6 sm:p-7 border border-slate-200/80 shadow-sm flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-4">
                                <h3 class="text-lg font-bold text-slate-900">Kompetisi & Liga Resmi</h3>
                                <span class="text-xs font-semibold text-slate-500">Jadwal Agenda Tetap</span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                                @foreach ($ssb['official_leagues'] as $league)
                                    <div class="rounded-2xl bg-slate-50 p-4 border border-slate-200/70 hover:border-slate-300 transition-colors flex flex-col justify-between">
                                        <div>
                                            <span class="inline-block rounded-md bg-blue-100 text-[#293B91] font-bold text-[10px] px-2 py-0.5 mb-2">
                                                {{ $league['badge'] }}
                                            </span>
                                            <h4 class="text-sm font-bold text-slate-900 leading-snug">{{ $league['name'] }}</h4>
                                            <p class="text-[11px] text-slate-500 mt-1">{{ $league['organizer'] }}</p>
                                        </div>
                                        <p class="text-xs font-semibold text-emerald-700 mt-3 pt-2 border-t border-slate-200/60 flex items-center gap-1">
                                            <svg class="size-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 20 20">
                                                <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                                            </svg>
                                            <span>{{ $league['status'] }}</span>
                                        </p>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="mt-5 p-3 rounded-2xl bg-amber-50/80 border border-amber-200/70 flex items-center justify-between gap-3 text-xs">
                            <div class="flex items-center gap-2 text-amber-900 font-medium">
                                <svg class="size-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z" />
                                </svg>
                                <span>Pendaftaran turnamen terintegrasi otomatis dengan sistem kartu lisensi pemain LTS.</span>
                            </div>
                            <a href="{{ url('/app/login') }}" class="font-bold text-[#293B91] hover:underline shrink-0">Daftar Sekarang →</a>
                        </div>
                    </div>
                </div>
            </section>

            {{-- 3. JADWAL & LOKASI DENGAN GOOGLE MAPS --}}
            <section id="jadwal-lokasi" class="scroll-mt-32">
                <div class="flex items-center gap-3 mb-6">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-[#293B91] text-white font-bold text-sm">3</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Jadwal Latihan & Peta Lokasi</h2>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    {{-- Jadwal Reguler --}}
                    <div class="lg:col-span-2 space-y-4">
                        <div class="rounded-3xl bg-white p-6 sm:p-8 border border-slate-200/80 shadow-sm space-y-4">
                            <h3 class="text-lg font-bold text-slate-900 mb-2">Jadwal Sesi Latihan Reguler</h3>

                            <div class="space-y-3.5">
                                @foreach ($ssb['schedules'] as $sch)
                                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:border-slate-300 transition-colors">
                                        <div class="space-y-1">
                                            <span class="inline-block text-[11px] font-bold text-[#293B91] bg-blue-100/70 px-2.5 py-0.5 rounded-full">
                                                {{ $sch['category'] }}
                                            </span>
                                            <p class="text-xs text-slate-500">{{ $sch['focus'] }}</p>
                                        </div>

                                        <div class="sm:text-right shrink-0">
                                            <p class="text-sm font-bold text-slate-900">{{ $sch['days'] }}</p>
                                            <p class="text-xs font-semibold text-emerald-600 flex items-center sm:justify-end gap-1 mt-0.5">
                                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                </svg>
                                                <span>{{ $sch['time'] }}</span>
                                            </p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <p class="text-xs text-slate-400 italic pt-2">
                                * Siswa diwajibkan hadir 15 menit sebelum sesi latihan dimulai untuk pemanasan dan absensi kartu digital.
                            </p>
                        </div>
                    </div>

                    {{-- Foto Homebase & Peta Google Maps --}}
                    <div class="space-y-4">
                        <div class="rounded-3xl bg-white p-6 border border-slate-200/80 shadow-sm space-y-4">
                            <div>
                                <h3 class="text-base font-bold text-slate-900">{{ $ssb['homebase_name'] }}</h3>
                                <p class="text-xs text-slate-500 mt-0.5 leading-relaxed">{{ $ssb['homebase_address'] }}</p>
                            </div>

                            {{-- Foto Homebase --}}
                            <div class="relative h-36 w-full rounded-2xl overflow-hidden shadow-xs border border-slate-200">
                                <img
                                    src="{{ $ssb['homebase_image'] }}"
                                    alt="{{ $ssb['homebase_name'] }}"
                                    class="size-full object-cover"
                                >
                                <div class="absolute bottom-2 left-2 rounded-lg bg-black/60 px-2.5 py-1 text-[11px] font-medium text-white backdrop-blur-md">
                                    Homebase Lapangan
                                </div>
                            </div>

                            {{-- Google Maps Embed Frame --}}
                            <div class="relative h-44 w-full rounded-2xl overflow-hidden border border-slate-200 bg-slate-100">
                                <iframe
                                    src="{{ $ssb['google_maps_embed_url'] }}"
                                    width="100%"
                                    height="100%"
                                    style="border:0;"
                                    allowfullscreen=""
                                    loading="lazy"
                                    referrerpolicy="no-referrer-when-downgrade"
                                    class="size-full"
                                ></iframe>
                            </div>

                            <a
                                href="{{ $ssb['google_maps_link'] }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 py-2.5 text-xs font-bold transition-colors"
                            >
                                <svg class="size-4 text-[#C91D2E]" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                </svg>
                                <span>Buka Rute di Google Maps</span>
                            </a>
                        </div>
                    </div>
                </div>
            </section>

            {{-- 4. INFORMASI BIAYA LENGKAP & TRANSPARAN --}}
            <section id="biaya" class="scroll-mt-32">
                <div class="flex items-center gap-3 mb-6">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-[#293B91] text-white font-bold text-sm">4</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Informasi Biaya Transparan</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-8">
                    {{-- 1. Uang Pangkal / Pendaftaran --}}
                    <div class="rounded-3xl bg-white p-6 sm:p-8 border border-slate-200/80 shadow-sm flex flex-col justify-between relative overflow-hidden">
                        <div class="absolute top-0 right-0 rounded-bl-2xl bg-blue-50 border-b border-l border-blue-100 px-4 py-1 text-xs font-bold text-[#293B91]">
                            1x di Awal
                        </div>

                        <div>
                            <h3 class="text-lg font-bold text-slate-900">Uang Pangkal & Registrasi</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Sudah termasuk seluruh perlengkapan awal siswa.</p>

                            <div class="my-5">
                                <span class="text-3xl sm:text-4xl font-extrabold text-[#293B91]">{{ $ssb['pricing']['registration_fee'] }}</span>
                                <span class="text-xs font-semibold text-slate-400 block mt-1">{{ $ssb['pricing']['registration_period'] }}</span>
                            </div>

                            <div class="border-t border-slate-100 pt-4 space-y-3">
                                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Perlengkapan yang Didapat:</p>
                                <ul class="space-y-2.5">
                                    @foreach ($ssb['pricing']['registration_includes'] as $inc)
                                        <li class="flex items-start gap-2.5 text-xs text-slate-700">
                                            <svg class="size-4 text-emerald-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                            </svg>
                                            <span>{{ $inc }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>

                        <div class="mt-6 pt-4 border-t border-slate-100">
                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 bg-emerald-50 px-3 py-1 rounded-full border border-emerald-200/70">
                                <span class="size-1.5 rounded-full bg-emerald-500"></span>
                                <span>Tanpa biaya terselubung atau iuran tambahan</span>
                            </span>
                        </div>
                    </div>

                    {{-- 2. SPP Bulanan --}}
                    <div class="rounded-3xl bg-white p-6 sm:p-8 border border-slate-200/80 shadow-sm flex flex-col justify-between relative overflow-hidden">
                        <div class="absolute top-0 right-0 rounded-bl-2xl bg-emerald-50 border-b border-l border-emerald-100 px-4 py-1 text-xs font-bold text-emerald-700">
                            Iuran Rutin
                        </div>

                        <div>
                            <h3 class="text-lg font-bold text-slate-900">Iuran SPP Bulanan</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Biaya pelatihan berkelanjutan dan operasional lapangan.</p>

                            <div class="my-5">
                                <span class="text-3xl sm:text-4xl font-extrabold text-emerald-600">{{ $ssb['pricing']['monthly_tuition'] }}</span>
                                <span class="text-xs font-semibold text-slate-400 block mt-1">{{ $ssb['pricing']['tuition_period'] }}</span>
                            </div>

                            <div class="border-t border-slate-100 pt-4 space-y-3">
                                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Fasilitas yang Didapat Tiap Bulan:</p>
                                <ul class="space-y-2.5">
                                    @foreach ($ssb['pricing']['tuition_includes'] as $tInc)
                                        <li class="flex items-start gap-2.5 text-xs text-slate-700">
                                            <svg class="size-4 text-emerald-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                            </svg>
                                            <span>{{ $tInc }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>

                        <div class="mt-6 pt-4 border-t border-slate-100 space-y-2">
                            <p class="text-xs font-bold text-slate-700">Pilihan Pembayaran Resmi:</p>
                            <div class="flex items-center gap-2 flex-wrap">
                                @foreach ($ssb['pricing']['payment_methods'] as $pay)
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600 border border-slate-200">
                                        {{ $pay }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- 5. GALERI & KEGIATAN DENGAN MODAL LIGHTBOX --}}
            <section id="galeri" class="scroll-mt-32">
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center gap-3">
                        <span class="flex size-9 items-center justify-center rounded-xl bg-[#293B91] text-white font-bold text-sm">5</span>
                        <div>
                            <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Galeri & Kegiatan</h2>
                            <p class="text-xs sm:text-sm text-slate-500">Klik salah satu foto untuk melihat tampilan penuh resolusi tinggi.</p>
                        </div>
                    </div>
                </div>

                {{-- Photo Grid --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                    @foreach ($ssb['gallery'] as $item)
                        <div
                            @click="openLightbox({{ Js::from($item) }})"
                            class="group relative h-64 sm:h-72 rounded-3xl overflow-hidden bg-slate-900 border border-slate-200 shadow-sm hover:shadow-xl transition-all duration-300 cursor-pointer"
                        >
                            <img
                                src="{{ $item['src'] }}"
                                alt="{{ $item['title'] }}"
                                class="size-full object-cover transition-transform duration-700 group-hover:scale-110"
                            >
                            {{-- Gradient Overlay --}}
                            <div class="absolute inset-0 bg-gradient-to-t from-black/85 via-black/25 to-transparent opacity-80 group-hover:opacity-95 transition-opacity"></div>

                            {{-- Top Tag --}}
                            <div class="absolute top-4 left-4 z-10">
                                <span class="rounded-full bg-white/20 backdrop-blur-md px-3 py-1 text-[11px] font-bold text-white border border-white/30">
                                    {{ $item['category'] }}
                                </span>
                            </div>

                            {{-- Center Hover Zoom Icon --}}
                            <div class="absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity duration-300">
                                <div class="size-12 rounded-full bg-white/30 backdrop-blur-md flex items-center justify-center text-white ring-2 ring-white/60">
                                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607ZM10.5 7.5v6m3-3h-6" />
                                    </svg>
                                </div>
                            </div>

                            {{-- Caption Content --}}
                            <div class="absolute bottom-4 inset-x-4 z-10 text-white">
                                <h4 class="text-base font-bold leading-snug group-hover:text-amber-300 transition-colors">{{ $item['title'] }}</h4>
                                <p class="text-xs text-slate-300 mt-1 line-clamp-2 leading-relaxed">{{ $item['caption'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- 6. DOKUMEN PENDAFTARAN (DOWNLOADABLE) --}}
            <section id="dokumen" class="scroll-mt-32">
                <div class="flex items-center gap-3 mb-6">
                    <span class="flex size-9 items-center justify-center rounded-xl bg-[#293B91] text-white font-bold text-sm">6</span>
                    <h2 class="text-2xl sm:text-3xl font-extrabold text-slate-900 tracking-tight">Dokumen Pendaftaran & Panduan</h2>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    @foreach ($ssb['documents'] as $doc)
                        <div class="rounded-3xl bg-white p-6 sm:p-7 border border-slate-200/80 shadow-sm flex flex-col justify-between hover:border-slate-300 transition-colors">
                            <div>
                                <div class="flex items-center justify-between">
                                    <div class="flex size-12 items-center justify-center rounded-2xl bg-rose-50 text-rose-600 border border-rose-100">
                                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                        </svg>
                                    </div>
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">
                                        {{ $doc['type'] }} • {{ $doc['size'] }}
                                    </span>
                                </div>

                                <h3 class="text-base font-bold text-slate-900 mt-4 leading-snug">{{ $doc['title'] }}</h3>
                                <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">{{ $doc['desc'] }}</p>
                            </div>

                            {{-- Download Action Button --}}
                            <div class="mt-6 pt-4 border-t border-slate-100">
                                <a
                                    href="#"
                                    @click.prevent="alert('Sedang mengunduh dokumen: {{ $doc['filename'] }}')"
                                    class="group inline-flex w-full items-center justify-center gap-2 rounded-xl bg-slate-100 hover:bg-[#293B91] text-slate-800 hover:text-white py-2.5 px-4 text-xs font-bold transition-all duration-200 cursor-pointer shadow-2xs"
                                >
                                    <svg class="size-4 transition-transform group-hover:-translate-y-0.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                    </svg>
                                    <span>Unduh Dokumen ({{ $doc['size'] }})</span>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- BOTTOM FINAL REGISTRATION CALL TO ACTION --}}
            <section class="relative rounded-3xl overflow-hidden bg-gradient-to-r from-[#1E2B6B] via-[#293B91] to-[#6B2C5C] text-white p-8 sm:p-12 md:p-16 shadow-2xl text-center">
                <div class="relative z-10 max-w-3xl mx-auto space-y-5">
                    <span class="inline-flex items-center gap-2 rounded-full bg-white/20 backdrop-blur-md px-4 py-1 text-xs font-bold text-emerald-300">
                        <span class="size-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>Gelombang Pendaftaran Aktif</span>
                    </span>

                    <h2 class="text-3xl sm:text-4xl md:text-5xl font-black tracking-tight leading-tight">
                        Wujudkan Potensi Terbaik Anak Anda Bersama {{ $ssb['short_name'] ?? $ssb['name'] }}
                    </h2>

                    <p class="text-sm sm:text-base text-slate-200/90 leading-relaxed">
                        Bergabunglah dengan ratusan talenta muda lainnya. Dapatkan pembinaan berstandar AFC, akses rapor digital berkala, dan jam terbang kompetisi resmi tingkat nasional.
                    </p>

                    <div class="pt-4 flex flex-col sm:flex-row items-center justify-center gap-4">
                        <a
                            href="{{ url('/app/login') }}"
                            class="inline-flex h-13 items-center justify-center gap-2.5 rounded-full bg-[#C91D2E] hover:bg-[#a81524] px-8 text-base font-bold text-white shadow-xl shadow-red-950/40 transition-all duration-200 hover:scale-105 active:scale-95 cursor-pointer w-full sm:w-auto"
                        >
                            <span>Daftar Sekarang Secara Online</span>
                            <svg class="size-4.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                            </svg>
                        </a>

                        <a
                            href="{{ route('home') }}"
                            class="inline-flex h-13 items-center justify-center gap-2 rounded-full border border-white/30 bg-white/10 hover:bg-white/20 px-7 text-sm font-semibold text-white transition-colors w-full sm:w-auto"
                        >
                            <span>Kembali ke Beranda</span>
                        </a>
                    </div>
                </div>
            </section>
        </div>

        {{-- LIGHTBOX MODAL (PHOTO VIEWER) --}}
        <div
            x-show="lightboxOpen"
            x-transition:enter="transition ease-out duration-300"
            x-transition:enter-start="opacity-0"
            x-transition:enter-end="opacity-100"
            x-transition:leave="transition ease-in duration-200"
            x-transition:leave-start="opacity-100"
            x-transition:leave-end="opacity-0"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 p-4 sm:p-6 backdrop-blur-md"
            style="display: none;"
            @keydown.escape.window="closeLightbox()"
        >
            {{-- Backdrop click to close --}}
            <div class="absolute inset-0" @click="closeLightbox()"></div>

            <div
                class="relative z-10 max-w-4xl w-full rounded-3xl overflow-hidden bg-slate-900 border border-white/20 shadow-2xl flex flex-col"
                @click.stop
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="opacity-0 scale-95"
                x-transition:enter-end="opacity-100 scale-100"
                x-transition:leave="transition ease-in duration-200"
                x-transition:leave-start="opacity-100 scale-100"
                x-transition:leave-end="opacity-0 scale-95"
            >
                {{-- Close Button --}}
                <button
                    type="button"
                    @click="closeLightbox()"
                    class="absolute top-4 right-4 z-20 size-10 rounded-full bg-black/50 hover:bg-black/80 text-white flex items-center justify-center backdrop-blur-md transition-colors cursor-pointer"
                    title="Tutup Preview"
                >
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>

                {{-- Previous Button --}}
                <button
                    type="button"
                    @click="prevImage()"
                    class="absolute left-4 top-1/2 -translate-y-1/2 z-20 size-11 rounded-full bg-black/50 hover:bg-black/80 text-white flex items-center justify-center backdrop-blur-md transition-colors cursor-pointer"
                    title="Foto Sebelumnya"
                >
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5" />
                    </svg>
                </button>

                {{-- Next Button --}}
                <button
                    type="button"
                    @click="nextImage()"
                    class="absolute right-4 top-1/2 -translate-y-1/2 z-20 size-11 rounded-full bg-black/50 hover:bg-black/80 text-white flex items-center justify-center backdrop-blur-md transition-colors cursor-pointer"
                    title="Foto Selanjutnya"
                >
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </button>

                {{-- Full Image Container --}}
                <div class="relative max-h-[68vh] w-full bg-black flex items-center justify-center overflow-hidden">
                    <img
                        :src="activeImage"
                        :alt="activeTitle"
                        class="max-h-[68vh] w-full object-contain"
                    >
                </div>

                {{-- Modal Footer Caption --}}
                <div class="p-6 bg-slate-900 border-t border-white/10 text-white">
                    <div class="flex items-center gap-2 mb-1.5">
                        <span class="rounded-full bg-blue-500/30 text-blue-300 border border-blue-400/30 px-2.5 py-0.5 text-[11px] font-bold" x-text="activeCategory"></span>
                        <h4 class="text-base sm:text-lg font-bold" x-text="activeTitle"></h4>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-300 leading-relaxed" x-text="activeCaption"></p>
                </div>
            </div>
        </div>
    </main>

    <x-marketing.footer />
@endsection
