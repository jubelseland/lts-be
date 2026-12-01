@extends('layouts.marketing')

@section('meta_title', $metaTitle)
@section('meta_description', $metaDescription)
@section('canonical_url', $canonicalUrl)

@section('content')
    <x-marketing.header />
    <main id="main-content" class="min-h-screen bg-[#F4F6FA] pb-20 pt-24 text-[#172033] sm:pt-28">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <nav class="mb-6 text-sm font-medium text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="hover:text-[#293B91]">Beranda</a>
                <span aria-hidden="true"> / </span>
                <a href="{{ route('public.competitions.index') }}" class="hover:text-[#293B91]">Kompetisi</a>
                <span aria-hidden="true"> / </span>
                <span aria-current="page" class="text-slate-700">{{ $competition->name }}</span>
            </nav>

            @php
                $registeredTeamCount = $categories->sum('approved_entries_count');
                $publicMatchCount = $categories->sum('public_matches_count');
            @endphp
            <header class="relative isolate overflow-hidden rounded-[1.75rem] bg-[#17264B] text-white shadow-lg shadow-[#17264B]/10">
                <div aria-hidden="true" class="absolute inset-y-0 right-0 hidden w-[38%] border-l border-white/10 bg-[#1D2F5B] lg:block"></div>
                <div class="relative grid gap-8 p-6 sm:p-8 lg:grid-cols-[minmax(0,1.35fr)_minmax(260px,0.75fr)] lg:gap-10 lg:p-10">
                    <div class="flex min-w-0 flex-col items-start">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="inline-flex min-h-8 items-center rounded-full border border-white/20 bg-white/10 px-3 text-sm font-bold text-white">{{ $competition->type->getLabel() }}</span>
                            <x-football.status-badge :status="$competition->status" />
                        </div>
                        <h1 class="mt-5 max-w-4xl break-words text-balance text-3xl font-extrabold leading-tight tracking-tight sm:text-4xl lg:text-5xl">{{ $competition->name }}</h1>
                        @if ($competition->season_label)
                            <p class="mt-2 text-base font-semibold text-blue-100">Musim {{ $competition->season_label }}</p>
                        @endif

                        <dl class="mt-6 grid w-full gap-4 border-t border-white/15 pt-5 sm:grid-cols-2">
                            <div>
                                <dt class="text-xs font-semibold text-blue-100/70">Tanggal pelaksanaan</dt>
                                <dd class="mt-1 font-semibold text-white">
                                    @if ($competition->starts_on)
                                        {{ $competition->starts_on->locale('id')->translatedFormat('d F Y') }}
                                        @if ($competition->ends_on)
                                            <span aria-hidden="true">–</span> {{ $competition->ends_on->locale('id')->translatedFormat('d F Y') }}
                                        @endif
                                    @else
                                        Jadwal menyusul
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs font-semibold text-blue-100/70">Wilayah</dt>
                                <dd class="mt-1 font-semibold text-white">{{ $competition->zone?->name ?? $competition->region?->name ?? 'Terbuka untuk semua wilayah' }}</dd>
                            </div>
                        </dl>

                        <div class="mt-7 flex flex-wrap items-center gap-3">
                            <a href="{{ route('public.competitions.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-white/30 px-5 text-sm font-bold text-white transition-colors hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Semua kompetisi</a>
                            @if ($competition->status === \App\Enums\CompetitionStatus::Registration)
                                <a href="{{ \App\Filament\App\Pages\AvailableCompetitions::getUrl(panel: 'ssb') }}" class="inline-flex min-h-12 items-center justify-center rounded-full bg-white px-6 text-sm font-bold text-[#17264B] transition-colors hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Daftarkan tim</a>
                            @endif
                        </div>
                    </div>

                    <dl class="relative grid grid-cols-2 content-center gap-x-5 gap-y-7 border-t border-white/15 pt-6 sm:gap-x-8 lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0">
                        <div>
                            <dt class="text-sm text-blue-100/75">Kategori tersedia</dt>
                            <dd class="mt-2 text-3xl font-extrabold tracking-tight text-white">{{ $categories->count() }}</dd>
                        </div>
                        <div>
                            <dt class="text-sm text-blue-100/75">Tim terdaftar</dt>
                            <dd class="mt-2 text-3xl font-extrabold tracking-tight text-white">{{ $registeredTeamCount }}</dd>
                        </div>
                        <div class="col-span-2 border-t border-white/15 pt-5">
                            <dt class="text-sm text-blue-100/75">Pertandingan</dt>
                            <dd class="mt-1 font-semibold text-white">{{ $publicMatchCount }} pertandingan dipublikasikan</dd>
                        </div>
                    </dl>
                </div>
            </header>

            @if ($categories->isNotEmpty())
                <form method="GET" action="{{ request()->url() }}" class="mt-6 flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 sm:flex-row sm:items-end sm:justify-between sm:p-5">
                    <div class="w-full sm:max-w-sm">
                        <label for="category" class="mb-2 block text-sm font-bold text-[#172033]">Kategori</label>
                        <select id="category" name="category" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                            @foreach ($categories as $competitionCategory)
                                <option value="{{ $competitionCategory->slug }}" @selected($category?->is($competitionCategory))>{{ $competitionCategory->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-full bg-[#293B91] px-5 py-2 text-sm font-bold text-white transition-colors hover:bg-[#1E2A68] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Lihat kategori</button>
                </form>
            @endif

            <nav class="mt-6 rounded-2xl border border-slate-200/80 bg-white p-2 shadow-sm" aria-label="Navigasi kompetisi">
                <ul class="flex flex-wrap gap-1">
                    @php
                        $competitionTabs = [
                            ['key' => 'overview', 'label' => 'Ringkasan', 'route' => 'public.competitions.show'],
                            ['key' => 'matches', 'label' => 'Pertandingan', 'route' => 'public.competitions.matches'],
                            ['key' => 'results', 'label' => 'Hasil', 'route' => 'public.competitions.results'],
                            ['key' => 'top-scorers', 'label' => 'Top Skor', 'route' => 'public.competitions.top-scorers'],
                            ['key' => 'teams', 'label' => 'Peserta', 'route' => 'public.competitions.teams'],
                        ];

                        if ($competition->type !== \App\Enums\CompetitionType::Friendly) {
                            array_splice($competitionTabs, 3, 0, [[
                                'key' => 'standings',
                                'label' => 'Klasemen',
                                'route' => 'public.competitions.standings',
                            ]]);
                        }
                    @endphp
                    @foreach ($competitionTabs as $tab)
                        @php($tabUrl = route($tab['route'], ['competition' => $competition->slug]) . ($category ? '?' . http_build_query(['category' => $category->slug]) : ''))
                        <li>
                            <a href="{{ $tabUrl }}" @class(['inline-flex min-h-11 items-center rounded-xl px-4 text-sm font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]', 'bg-[#293B91] text-white' => $activeTab === $tab['key'], 'text-slate-700 hover:bg-slate-100 hover:text-[#293B91]' => $activeTab !== $tab['key']]) @if ($activeTab === $tab['key']) aria-current="page" @endif>
                                {{ $tab['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <section class="mt-8" aria-label="{{ $metaTitle }}">
                @if ($category)
                    @include('competitions.partials.' . $activeTab)
                @else
                    <div class="rounded-3xl border border-dashed border-slate-300 bg-white px-6 py-12 text-center">
                        <h2 class="text-lg font-bold text-[#172033]">Kategori kompetisi belum tersedia.</h2>
                        <p class="mt-2 text-sm text-slate-600">Informasi kategori dan pesertanya akan muncul setelah tersedia.</p>
                    </div>
                @endif
            </section>
        </div>
    </main>
    <x-marketing.footer />
@endsection
