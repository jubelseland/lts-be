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
                @php($featuredCompetition = $competitions->first())
                @php($otherCompetitions = $competitions->getCollection()->skip(1))

                <article class="relative isolate overflow-hidden rounded-[1.75rem] bg-[#17264B] text-white shadow-lg shadow-[#17264B]/10">
                    <div aria-hidden="true" class="absolute inset-y-0 right-0 hidden w-[42%] border-l border-white/10 bg-[#1D2F5B] lg:block"></div>
                    <div class="relative grid gap-8 p-6 sm:p-8 lg:grid-cols-[minmax(0,1.4fr)_minmax(280px,0.75fr)] lg:gap-10 lg:p-10">
                        <div class="flex min-w-0 flex-col items-start">
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="inline-flex min-h-8 items-center rounded-full border border-white/20 bg-white/10 px-3 text-sm font-bold text-white">{{ $featuredCompetition->type->getLabel() }}</span>
                                <x-football.status-badge :status="$featuredCompetition->status" />
                            </div>
                            <h2 class="mt-5 max-w-3xl text-balance text-3xl font-extrabold leading-tight tracking-tight sm:text-4xl lg:text-5xl">
                                {{ $featuredCompetition->name }}
                            </h2>
                            @if ($featuredCompetition->season_label)
                                <p class="mt-2 text-base font-semibold text-blue-100">Musim {{ $featuredCompetition->season_label }}</p>
                            @endif
                            @if (filled($featuredCompetition->description))
                                <p class="mt-4 max-w-2xl text-sm leading-6 text-blue-100/85 sm:text-base">{{ str($featuredCompetition->description)->stripTags()->squish()->limit(220)->toString() }}</p>
                            @endif

                            <dl class="mt-6 grid w-full gap-4 border-t border-white/15 pt-5 sm:grid-cols-2">
                                <div>
                                    <dt class="text-xs font-semibold text-blue-100/70">Tanggal pelaksanaan</dt>
                                    <dd class="mt-1 font-semibold text-white">
                                        @if ($featuredCompetition->starts_on)
                                            {{ $featuredCompetition->starts_on->locale('id')->translatedFormat('d M Y') }}
                                            @if ($featuredCompetition->ends_on)
                                                <span aria-hidden="true">–</span> {{ $featuredCompetition->ends_on->locale('id')->translatedFormat('d M Y') }}
                                            @endif
                                        @else
                                            Jadwal menyusul
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold text-blue-100/70">Wilayah</dt>
                                    <dd class="mt-1 font-semibold text-white">{{ $featuredCompetition->zone?->name ?? $featuredCompetition->region?->name ?? 'Terbuka untuk semua wilayah' }}</dd>
                                </div>
                            </dl>

                            <div class="mt-7 flex flex-wrap items-center gap-3">
                                <a href="{{ route('public.competitions.show', ['competition' => $featuredCompetition->slug]) }}" class="inline-flex min-h-12 items-center justify-center rounded-full bg-white px-6 text-sm font-bold text-[#17264B] transition-colors hover:bg-blue-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Lihat detail kompetisi</a>
                                @if ($featuredCompetition->status === \App\Enums\CompetitionStatus::Registration)
                                    <a href="{{ \App\Filament\App\Pages\AvailableCompetitions::getUrl(panel: 'ssb') }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-white/30 px-6 text-sm font-bold text-white transition-colors hover:bg-white/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Daftarkan tim</a>
                                @endif
                            </div>
                        </div>

                        <dl class="relative grid grid-cols-2 content-center gap-x-5 gap-y-7 border-t border-white/15 pt-6 sm:gap-x-8 lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0">
                            <div>
                                <dt class="text-sm text-blue-100/75">Kategori</dt>
                                <dd class="mt-2 text-3xl font-extrabold tracking-tight text-white">{{ $featuredCompetition->categories_count }}</dd>
                                <dd class="mt-1 text-xs text-blue-100/75">tersedia</dd>
                            </div>
                            <div>
                                <dt class="text-sm text-blue-100/75">Tim terdaftar</dt>
                                <dd class="mt-2 text-3xl font-extrabold tracking-tight text-white">{{ $featuredCompetition->approved_entries_count }}</dd>
                                <dd class="mt-1 text-xs text-blue-100/75">peserta disetujui</dd>
                            </div>
                            <div class="col-span-2 border-t border-white/15 pt-5">
                                <a href="{{ route('public.competitions.matches', ['competition' => $featuredCompetition->slug]) }}" class="inline-flex min-h-11 items-center font-bold text-white underline-offset-4 hover:text-blue-100 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white">Lihat jadwal dan hasil <span aria-hidden="true" class="ml-2">→</span></a>
                            </div>
                        </dl>
                    </div>
                </article>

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
