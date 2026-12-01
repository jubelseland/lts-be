@extends('layouts.marketing')

@section('meta_title', 'Pengajuan terkirim | LigaTopSkor')
@section('meta_robots', 'noindex,nofollow')

@section('content')
    <x-marketing.header class="bg-[#111d38]/95" />

    <main id="main-content" class="flex min-h-[70vh] items-center bg-[#f5f7fb] px-4 pb-16 pt-32 sm:px-8">
        <section class="mx-auto w-full max-w-2xl rounded-3xl border border-slate-200 bg-white p-7 text-center shadow-[0_16px_48px_rgba(15,23,42,0.07)] sm:p-12">
            <div class="mx-auto flex size-16 items-center justify-center rounded-full bg-emerald-50 text-emerald-700">
                <svg class="size-8" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
            </div>
            <p class="mt-6 text-sm font-semibold text-[#293B91]">Pengajuan SSB</p>
            <h1 class="mt-2 text-3xl font-extrabold tracking-tight text-[#172033]">Informasi berhasil dikirim</h1>
            <p class="mx-auto mt-4 max-w-lg text-sm leading-6 text-slate-600">Terima kasih telah mengajukan akademi Anda. Admin LigaTopSkor akan meninjau pengajuan dan menghubungi narahubung yang didaftarkan.</p>
            <a href="{{ route('home') }}" class="mt-8 inline-flex min-h-11 items-center justify-center rounded-xl bg-[#293B91] px-6 text-sm font-bold text-white hover:bg-[#1f2d70]">Kembali ke beranda</a>
        </section>
    </main>

    <x-marketing.footer />
@endsection
