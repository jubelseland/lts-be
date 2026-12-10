@extends('layouts.marketing')

@section('meta_title', $metaTitle)
@section('meta_description', $metaDescription)
@section('canonical_url', $canonicalUrl)
@if ($match->status->value === 'completed' && $match->result?->isOfficial())
    @section('og_type', 'article')
@endif

@section('content')
    <x-marketing.header />
    <main id="main-content" class="min-h-screen bg-[#F8FAFC] pb-20 pt-28 text-[#172033] sm:pt-32">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8">
            <nav class="mb-6 flex flex-wrap items-center gap-2 text-sm font-medium text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('home') }}" class="hover:text-[#293B91]">Beranda</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('public.matches.index') }}" class="hover:text-[#293B91]">Pertandingan</a>
                <span aria-hidden="true">/</span>
                <a href="{{ route('public.competitions.show', ['competition' => $match->category->competition->slug]) }}" class="max-w-full break-words hover:text-[#293B91]">{{ $match->category->competition->name }}</a>
            </nav>

            <header class="mb-5">
                <h1 class="mt-2 break-words text-balance text-3xl font-extrabold tracking-tight text-[#172033] sm:text-4xl">Pertandingan #{{ $match->match_number }}</h1>
                <p class="mt-2 text-sm font-semibold text-slate-600">{{ $match->category->name }}</p>
            </header>

            <x-football.match-live-monitor
                :snapshot="$snapshot"
                :live-url="route('public.matches.live', ['match' => $match->getKey()])"
            />

            <section class="mt-5 rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6" aria-labelledby="match-context-heading">
                <h2 id="match-context-heading" class="text-lg font-extrabold text-[#172033]">Informasi pertandingan</h2>
                <dl class="mt-4 grid grid-cols-1 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Kompetisi</dt>
                        <dd class="mt-1"><a href="{{ route('public.competitions.show', ['competition' => $match->category->competition->slug]) }}" class="font-semibold text-[#293B91] hover:underline">{{ $match->category->competition->name }}</a></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Kategori</dt>
                        <dd class="mt-1 font-semibold">{{ $match->category->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Grup / Babak</dt>
                        <dd class="mt-1 font-semibold">{{ $match->group?->name ?? $match->round?->name ?? 'Pertandingan umum' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wide text-slate-500">Lapangan</dt>
                        <dd class="mt-1 font-semibold">{{ $match->venue?->name ?? 'Belum ditentukan' }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </main>
    <x-marketing.footer />
@endsection
