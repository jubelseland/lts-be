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
                <span aria-current="page" class="text-slate-700">Kompetisi</span>
            </nav>

            <header class="mb-8 max-w-3xl border-b border-slate-200 pb-6 sm:mb-10">
                <div class="max-w-3xl">
                    <h1 class="text-balance text-3xl font-extrabold tracking-tight text-[#172033] sm:text-4xl md:text-5xl">Kompetisi Liga TopSkor</h1>
                    <p class="mt-3 text-base leading-relaxed text-slate-600 sm:text-lg">Jadwal, peserta, dan hasil kompetisi sepak bola usia muda dalam satu tempat.</p>
                </div>
            </header>

            @if ($competitions->isNotEmpty())
                @php($featuredCompetition = $competitions->currentPage() === 1 ? $competitions->first() : null)
                @php($otherCompetitions = $featuredCompetition ? $competitions->getCollection()->skip(1) : $competitions->getCollection())

                @if ($featuredCompetition)
                <x-football.competition-hero
                    :competition="$featuredCompetition"
                    heading="h2"
                    :eyebrow="$featuredCompetition->is_featured ? 'Unggulan' : null"
                    :categories-count="$featuredCompetition->categories_count"
                    :teams-count="$featuredCompetition->approved_entries_count"
                >
                    <x-slot:actions>
                        <a href="{{ route('public.competitions.show', ['competition' => $featuredCompetition->slug]) }}" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-amber-400 px-6 text-sm font-extrabold text-[#101B45] transition-colors hover:bg-amber-300 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Lihat detail kompetisi</a>
                        @if ($featuredCompetition->status === \App\Enums\CompetitionStatus::Registration)
                            <a href="{{ \App\Filament\App\Pages\AvailableCompetitions::getUrl(panel: 'ssb') }}" class="inline-flex min-h-12 items-center justify-center rounded-xl border border-white/30 px-6 text-sm font-bold text-white transition-colors hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Daftarkan tim</a>
                        @endif
                        <a href="{{ route('public.competitions.matches', ['competition' => $featuredCompetition->slug]) }}" class="inline-flex min-h-12 items-center text-sm font-bold text-white underline decoration-white/40 underline-offset-4 transition-colors hover:decoration-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Lihat jadwal dan hasil &rarr;</a>
                    </x-slot:actions>
                </x-football.competition-hero>
                @endif

                @if ($otherCompetitions->isNotEmpty())
                    <section class="mt-11" aria-labelledby="other-competitions-heading">
                        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
                            <div>
                                <h2 id="other-competitions-heading" class="text-2xl font-extrabold tracking-tight sm:text-3xl">Kompetisi lainnya</h2>
                                <p class="mt-1.5 text-sm text-slate-600">Pilih kompetisi untuk melihat kategori, peserta, dan jadwalnya.</p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:gap-6">
                            @foreach ($otherCompetitions as $competition)
                                <x-football.competition-card :competition="$competition" />
                            @endforeach
                        </div>
                    </section>
                @endif

                @if ($competitions->hasPages())
                    <nav class="mt-10" aria-label="Navigasi halaman kompetisi">{{ $competitions->links() }}</nav>
                @endif
            @else
                <section class="rounded-[1.75rem] border border-dashed border-slate-300 bg-white px-6 py-16 text-center" aria-labelledby="competitions-empty-title">
                    <h2 id="competitions-empty-title" class="text-balance text-xl font-bold text-[#172033]">Kompetisi belum tersedia.</h2>
                    <p class="mx-auto mt-2 max-w-xl text-sm leading-relaxed text-slate-600">Kompetisi resmi Liga TopSkor akan tampil di halaman ini setelah pendaftaran dibuka.</p>
                </section>
            @endif
        </div>
    </main>
    <x-marketing.footer />
@endsection
