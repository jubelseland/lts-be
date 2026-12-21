@extends('layouts.marketing')

@section('meta_title', $metaTitle)
@section('meta_description', $metaDescription)
@section('canonical_url', $canonicalUrl)

@section('content')
    <x-marketing.header />
    <main id="main-content" class="min-h-screen bg-[#F8FAFC] pb-20 pt-28 text-[#172033] sm:pt-32">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <nav class="mb-7 text-sm font-medium text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="transition-colors hover:text-[#293B91]">Beranda</a>
                <span class="px-1.5 text-slate-300" aria-hidden="true">/</span>
                <span aria-current="page" class="text-slate-700">Pertandingan</span>
            </nav>

            <header class="flex flex-col justify-between gap-5 border-b border-slate-200 pb-7 sm:flex-row sm:items-end">
                <div class="max-w-2xl">
                    <h1 class="text-balance text-3xl font-extrabold tracking-tight text-[#172033] sm:text-4xl md:text-5xl">Jadwal &amp; Hasil Pertandingan</h1>
                    <p class="mt-3 max-w-xl text-base leading-relaxed text-slate-600 sm:text-lg">Ikuti laga antar tim turnamen SSB, lengkap dengan jadwal, lokasi, dan hasil resminya.</p>
                </div>
                @if ($matches->total() > 0)
                    <p class="shrink-0 text-sm font-semibold text-slate-600"><span class="text-[#293B91]">{{ number_format($matches->total(), 0, ',', '.') }}</span> pertandingan ditemukan</p>
                @endif
            </header>

            <form method="GET" action="{{ route('public.matches.index') }}" class="mt-7 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" aria-label="Filter pertandingan">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="min-w-0 lg:col-span-2">
                        <label for="competition-filter" class="mb-2 block text-sm font-bold text-[#172033]">Kompetisi</label>
                        <select id="competition-filter" name="competition" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                            <option value="">Semua kompetisi</option>
                            @foreach ($competitions as $listedCompetition)
                                <option value="{{ $listedCompetition->slug }}" @selected($competition?->is($listedCompetition))>{{ $listedCompetition->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label for="category-filter" class="mb-2 block text-sm font-bold text-[#172033]">Kelompok pertandingan</label>
                        <select id="category-filter" name="category" @disabled($competition === null) class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                            <option value="">Semua kelompok</option>
                            @foreach ($categories as $listedCategory)
                                <option value="{{ $listedCategory->getKey() }}" @selected(($filters['category'] ?? null) === $listedCategory->getKey())>{{ $listedCategory->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label for="status-filter" class="mb-2 block text-sm font-bold text-[#172033]">Status laga</label>
                        <select id="status-filter" name="status" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                            <option value="">Semua status</option>
                            @foreach (\App\Enums\CompetitionMatchStatus::cases() as $matchStatus)
                                @if ($matchStatus !== \App\Enums\CompetitionMatchStatus::Draft)
                                    <option value="{{ $matchStatus->value }}" @selected(($filters['status'] ?? null) === $matchStatus->value)>{{ $matchStatus->getLabel() }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="min-w-0">
                        <label for="date-from-filter" class="mb-2 block text-sm font-bold text-[#172033]">Tanggal mulai</label>
                        <input id="date-from-filter" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                    </div>
                    <div class="min-w-0">
                        <label for="date-to-filter" class="mb-2 block text-sm font-bold text-[#172033]">Tanggal selesai</label>
                        <input id="date-to-filter" type="date" name="date_to" value="{{ $enteredDateTo }}" @if ($filterErrors->has('date_to')) aria-invalid="true" aria-describedby="matches-filter-error" @endif class="min-h-11 w-full rounded-xl border border-slate-300 bg-white px-3 text-sm text-[#172033] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">
                    </div>
                </div>

                @if ($filterErrors->isNotEmpty())
                    <p id="matches-filter-error" role="alert" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium leading-relaxed text-red-800">{{ $filterErrors->first() }}</p>
                @endif

                <div class="mt-5 flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs leading-relaxed text-slate-500">
                        @if ($competition === null)
                            Pilih kompetisi untuk menyaring kelompok pertandingan.
                        @else
                            Atur rentang tanggal untuk menemukan jadwal tertentu.
                        @endif
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('public.matches.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-bold text-slate-700 transition-colors hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Hapus filter</a>
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-[#293B91] px-5 text-sm font-bold text-white transition-colors hover:bg-[#1E2A68] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Tampilkan pertandingan</button>
                    </div>
                </div>
            </form>

            @if ($matches->isNotEmpty())
                <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
                    @foreach ($matches as $match)
                        <x-football.match-card :match="$match" :show-competition="true" />
                    @endforeach
                </div>
                <nav class="mt-8" aria-label="Navigasi halaman pertandingan">{{ $matches->links() }}</nav>
            @else
                <section class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white px-6 py-14 text-center" aria-labelledby="matches-empty-title">
                    <span class="mx-auto flex size-12 items-center justify-center rounded-full bg-[#EEF1FA] text-[#293B91]" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" class="size-6" stroke="currentColor" stroke-width="1.8"><path d="M5 5.5h14v13H5z"/><path d="M8 3v5m8-5v5M5 10h14M8 14h3m-3 3h5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    <h2 id="matches-empty-title" class="mt-4 text-balance text-lg font-bold text-[#172033]">Belum ada pertandingan yang cocok</h2>
                    <p class="mx-auto mt-2 max-w-md text-sm leading-relaxed text-slate-600">Coba ubah filter kompetisi, kelompok, status, atau tanggal untuk melihat pertandingan lainnya.</p>
                    <a href="{{ route('public.matches.index') }}" class="mt-5 inline-flex min-h-10 items-center justify-center rounded-xl border border-slate-300 px-4 text-sm font-bold text-slate-700 transition-colors hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Lihat semua pertandingan</a>
                </section>
            @endif
        </div>
    </main>
    <x-marketing.footer />
@endsection
