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
            <x-football.competition-hero
                :competition="$competition"
                heading="h1"
                :categories-count="$categories->count()"
                :teams-count="$registeredTeamCount"
                :matches-count="$publicMatchCount"
            >
                <x-slot:actions>
                    @if ($competition->status === \App\Enums\CompetitionStatus::Registration)
                        <a href="{{ \App\Filament\App\Pages\AvailableCompetitions::getUrl(panel: 'ssb') }}" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-amber-400 px-6 text-sm font-extrabold text-[#101B45] transition-colors hover:bg-amber-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Daftarkan tim</a>
                    @endif
                    <a href="{{ route('public.competitions.index') }}" class="inline-flex min-h-12 items-center text-sm font-bold text-white underline decoration-white/40 underline-offset-4 transition-colors hover:decoration-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">&larr; Semua kompetisi</a>
                </x-slot:actions>
            </x-football.competition-hero>

            @if ($categories->isNotEmpty())
                <form method="GET" action="{{ request()->url() }}" class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="w-full sm:max-w-xs">
                        <label for="category" class="mb-1.5 block text-xs font-bold uppercase tracking-wider text-slate-500">Kategori</label>
                        <select id="category" name="category" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                            @foreach ($categories as $competitionCategory)
                                <option value="{{ $competitionCategory->slug }}" @selected($category?->is($competitionCategory))>{{ $competitionCategory->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#293B91] px-5 py-2 text-sm font-bold text-white transition-colors hover:bg-[#1E2A68] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Lihat kategori</button>
                </form>
            @endif

            <nav class="mt-8 border-b border-slate-200" aria-label="Navigasi kompetisi">
                <ul class="-mb-px flex gap-6 overflow-x-auto">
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
                            <a href="{{ $tabUrl }}" @class(['inline-flex min-h-12 items-center whitespace-nowrap border-b-2 px-0.5 text-sm font-bold transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]', 'border-[#293B91] text-[#293B91]' => $activeTab === $tab['key'], 'border-transparent text-slate-600 hover:border-slate-300 hover:text-[#172033]' => $activeTab !== $tab['key']]) @if ($activeTab === $tab['key']) aria-current="page" @endif>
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
