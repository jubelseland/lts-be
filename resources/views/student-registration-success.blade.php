@extends('layouts.marketing')

@section('meta_title', 'Pendaftaran Diterima | ' . $tenant->name)
@section('meta_description', 'Konfirmasi pendaftaran siswa ke ' . $tenant->name)
@section('meta_robots', 'noindex,nofollow')

@section('content')
    @php($tenantProfileUrl = route('ssb.detail', ['slug' => $tenant->slug]))
    <x-marketing.header />

    <main id="main-content" class="flex min-h-[70vh] items-center bg-slate-50 px-4 py-12 sm:px-6 lg:px-8">
        <section class="mx-auto w-full max-w-2xl rounded-3xl border border-slate-200 bg-white p-7 text-center shadow-xl shadow-slate-900/5 sm:p-12" aria-labelledby="registration-success-heading">
            <span class="mx-auto flex size-16 items-center justify-center rounded-full bg-emerald-100 text-3xl font-black text-emerald-700" aria-hidden="true">✓</span>
            <p class="mt-6 text-xs font-extrabold uppercase tracking-[0.18em] text-emerald-700">Pendaftaran terkirim</p>
            <h1 id="registration-success-heading" class="mt-3 text-3xl font-extrabold tracking-tight text-slate-950 sm:text-4xl">Terima kasih sudah mendaftar</h1>
            <p class="mx-auto mt-4 max-w-xl text-base leading-7 text-slate-600">Pendaftaran ke <strong class="text-slate-900">{{ $confirmation['tenant_name'] ?? $tenant->name }}</strong> sudah diterima dan akan ditinjau oleh admin akademi.</p>

            @if (filled($confirmation['phone'] ?? null))
                <div class="mx-auto mt-6 max-w-xl rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-left text-sm leading-6 text-emerald-900" role="status">
                    <p class="font-extrabold">Konfirmasi lewat WhatsApp</p>
                    <p class="mt-1">Pihak {{ $confirmation['tenant_name'] ?? $tenant->name }} akan mengonfirmasi pendaftaran ini melalui WhatsApp ke nomor <strong class="whitespace-nowrap">{{ $confirmation['phone'] }}</strong> yang Anda cantumkan pada formulir. Pastikan nomor tersebut aktif dan dapat dihubungi.</p>
                </div>
            @endif

            <div class="mt-7 grid gap-3 rounded-2xl bg-slate-50 p-5 text-left sm:grid-cols-2">
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Nomor pendaftaran</p>
                    <p class="mt-1 font-extrabold text-slate-950">{{ $confirmation['reference'] ?? 'Tersimpan' }}</p>
                </div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wide text-slate-500">Email orang tua/wali</p>
                    <p class="mt-1 break-all font-bold text-slate-950">{{ ($confirmation['email'] ?? null) ?: 'Tidak dicantumkan' }}</p>
                </div>
            </div>

            <a href="{{ $tenantProfileUrl }}" class="mt-7 inline-flex min-h-12 items-center justify-center rounded-xl bg-[#293B91] px-6 font-extrabold text-white hover:bg-[#1d2d75]">Kembali ke profil akademi</a>
        </section>
    </main>

    <x-marketing.footer />
@endsection
