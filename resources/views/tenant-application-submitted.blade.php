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
            @if (filled($email = session('submitted_email')))
                <p class="mx-auto mt-4 max-w-lg text-sm leading-6 text-slate-600">Pengajuan Anda sedang ditinjau oleh tim LigaTopSkor. Jika disetujui, kami akan mengirimkan kabar ke email ini:</p>
                <p class="mx-auto mt-4 flex max-w-lg items-center justify-center gap-3 rounded-2xl border border-[#C91D2E]/30 bg-[#FDEBED] px-5 py-4 text-lg font-extrabold text-[#C91D2E]">
                    <svg class="size-6 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6.5A1.5 1.5 0 0 1 4.5 5h15A1.5 1.5 0 0 1 21 6.5v11a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 3 17.5v-11Zm.5.5 8.5 6.5L20.5 7" /></svg>
                    <span class="min-w-0 break-all">{{ $email }}</span>
                </p>
                <p class="mx-auto mt-3 max-w-lg text-xs leading-5 text-slate-500">Periksa juga folder spam. Kalau alamat email ini salah, hubungi <a href="mailto:info@ligatopskor.id" class="font-semibold text-[#293B91] hover:underline">info@ligatopskor.id</a>.</p>
            @else
                <p class="mx-auto mt-4 max-w-lg text-sm leading-6 text-slate-600">Pengajuan Anda sedang ditinjau oleh tim LigaTopSkor. Jika disetujui, kami akan mengirimkan kabar ke email yang Anda daftarkan.</p>
            @endif
            <a href="{{ route('home') }}" class="mt-8 inline-flex min-h-11 items-center justify-center rounded-xl bg-[#293B91] px-6 text-sm font-bold text-white hover:bg-[#1f2d70]">Kembali ke beranda</a>
        </section>
    </main>

    <x-marketing.footer />
@endsection
