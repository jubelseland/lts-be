@extends('layouts.marketing')

@section('meta_title', 'Gabung sebagai SSB | Liga TopSkor')
@section('meta_description', 'Ajukan akademi sepak bola Anda untuk bergabung dengan ekosistem LigaTopSkor.')
@section('minimal_marketing_assets', true)

@section('content')
    <x-marketing.header />

    <main id="main-content" class="tenant-application-page min-h-screen bg-[#F3F4F6] text-[#172033]">
        @if ($plans->isNotEmpty() && $selectedPlan === null)
            <x-marketing.plan-picker :plans="$plans" :months="$selectedMonths" />
        @else
        <section class="relative isolate overflow-hidden bg-[#111d38] pb-12 pt-28 text-white sm:pb-16 sm:pt-32" style="background: linear-gradient(112deg, #111d38 0%, #1E2A68 56%, #293B91 100%);">
            <div class="pointer-events-none absolute inset-0 z-0 bg-[radial-gradient(circle_at_top_right,_rgba(41,59,145,0.2),_transparent_55%)]"></div>
            <div class="relative z-10 mx-auto max-w-[1320px] px-4 sm:px-7 lg:px-12">
                <nav class="mb-7 flex items-center gap-2 text-sm text-white/90" aria-label="Breadcrumb">
                    <a href="{{ route('home') }}" class="hover:text-white">Beranda</a>
                    <span aria-hidden="true">/</span>
                    <span class="font-semibold text-white">Gabung sebagai SSB</span>
                </nav>

                <div class="flex flex-col gap-8 md:flex-row md:items-center md:justify-between">
                    <div class="max-w-3xl">
                        <span class="inline-flex items-center gap-2 rounded-full border border-blue-300/20 bg-blue-300/10 px-3 py-1 text-xs font-bold uppercase tracking-[0.14em] text-blue-100">
                            <span class="size-2 rounded-full bg-[#C91D2E]"></span>
                            Kemitraan akademi
                        </span>
                        <h1 class="mt-5 font-serif text-3xl font-bold tracking-tight sm:text-4xl lg:text-5xl">Ajukan akademi Anda</h1>
                        <p class="mt-4 max-w-2xl text-base leading-7 text-slate-200 sm:text-lg">
                            Ceritakan tentang SSB Anda. Admin LigaTopSkor akan meninjau pengajuan dan menghubungi narahubung untuk langkah berikutnya.
                        </p>
                    </div>

                    <div class="grid size-20 shrink-0 place-items-center rounded-2xl border border-white/15 bg-white p-3 shadow-lg shadow-slate-950/15 md:mr-3" aria-label="Logo Liga TopSkor">
                        <img src="{{ asset('images/landing/logo-lts.png') }}" alt="Liga TopSkor" class="max-h-full w-full object-contain">
                    </div>
                </div>
            </div>
        </section>

        <section class="mx-auto max-w-[1320px] px-4 py-8 sm:px-7 sm:py-12 lg:px-12">
            <div class="grid items-start gap-8 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    @if ($errors->any())
                        <div role="alert" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                            <p class="font-bold">Periksa kembali informasi pengajuan Anda.</p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ route('tenant-applications.store') }}" class="space-y-6" x-data="tenantApplicationAddressForm()" @submit="handleSubmit($event)">
                        @csrf

                        @if ($selectedPlan !== null)
                            <section class="overflow-hidden rounded-3xl bg-white shadow-sm ring-2 ring-[#293B91]" aria-labelledby="subscription-plan-heading">
                                <input type="hidden" name="subscription_plan_id" value="{{ $selectedPlan->id }}">
                                <div class="flex flex-wrap items-center justify-between gap-4 bg-[#E8EEFF] px-5 py-5 sm:px-8">
                                    <div>
                                        <h2 id="subscription-plan-heading" class="text-lg font-extrabold text-[#1E2A68] sm:text-xl">{{ $selectedPlan->name }}</h2>
                                        @if ($selectedPlan->trial_days > 0)
                                            <p class="mt-1 text-sm font-bold text-emerald-800">Trial {{ $selectedPlan->trial_days }} hari sebelum tagihan pertama</p>
                                        @endif
                                    </div>
                                    <a href="{{ route('tenant-applications.create') }}" class="inline-flex min-h-11 items-center rounded-xl border border-[#293B91]/30 bg-white px-4 text-sm font-bold text-[#293B91] transition hover:bg-[#F5F7FF] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Ganti paket</a>
                                </div>
                                <fieldset class="p-5 sm:p-8">
                                    <legend class="float-left mb-3 w-full text-sm font-bold text-slate-800">Siklus pembayaran <span class="text-red-600">*</span></legend>
                                    <div class="clear-left grid grid-cols-[repeat(auto-fit,minmax(9.5rem,1fr))] gap-3">
                                        @foreach ($selectedPlan->cycleMonths() as $months)
                                            <label class="flex cursor-pointer flex-col rounded-2xl border border-slate-300 p-4 transition has-checked:border-[#293B91] has-checked:bg-[#E8EEFF] has-checked:ring-1 has-checked:ring-[#293B91] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-[#293B91]">
                                                <input type="radio" name="month_count" value="{{ $months }}" @checked($selectedMonths === $months) required class="sr-only">
                                                <span class="text-sm font-bold text-[#1E2A68]">{{ $months }} bulan</span>
                                                <span class="mt-1 text-xl font-extrabold text-[#172033] tabular-nums">{{ \App\Support\RupiahFormatter::format($selectedPlan->price($months)) }}</span>
                                                @if (($note = app(\App\Services\SubscriptionInvoiceService::class)->feeNote($selectedPlan->price($months))) !== null)
                                                    <span class="text-xs leading-5 text-slate-600">{{ $note }}</span>
                                                @endif
                                                <span @class(['mt-1 text-xs leading-5', 'font-bold text-emerald-700' => $selectedPlan->cycleSaving($months) > 0, 'text-slate-600' => $selectedPlan->cycleSaving($months) === 0])>{{ $selectedPlan->cycleNote($months) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @error('month_count') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                                    @error('subscription_plan_id') <p class="mt-2 text-sm text-red-700">{{ $message }}</p> @enderror
                                </fieldset>
                            </section>
                        @endif

                        <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm" aria-labelledby="academy-profile-heading">
                            <div class="border-b border-slate-100 px-5 py-5 sm:px-8">
                                <div class="flex items-start gap-4">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#293B91] text-sm font-extrabold text-white">01</span>
                                    <div>
                                        <h2 id="academy-profile-heading" class="text-lg font-extrabold text-slate-900 sm:text-xl">Profil SSB</h2>
                                        <p class="mt-1 text-sm leading-6 text-slate-500">Kenalkan nama dan program akademi Anda.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-8">
                                <div>
                                    <label for="academy_name" class="mb-2 block text-sm font-bold text-slate-800">Nama SSB <span class="text-red-600">*</span></label>
                                    <input id="academy_name" name="academy_name" value="{{ old('academy_name') }}" required maxlength="150" autocomplete="organization" class="application-field @error('academy_name') !border-red-500 @enderror" placeholder="Contoh: SSB Garuda Muda" @error('academy_name') aria-invalid="true" @enderror>
                                    @error('academy_name') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="slug" class="mb-2 block text-sm font-bold text-slate-800">Alamat halaman SSB <span class="text-red-600">*</span></label>
                                    <div class="flex min-h-12 overflow-hidden rounded-xl border border-slate-300 focus-within:border-[#293B91] focus-within:ring-2 focus-within:ring-[#293B91]/10">
                                        <span class="inline-flex shrink-0 items-center border-r border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600">{{ parse_url(url('/'), PHP_URL_HOST) }}/ssb/</span>
                                        <input id="slug" name="slug" value="{{ old('slug') }}" required maxlength="63" autocomplete="off" autocapitalize="none" spellcheck="false" class="application-field min-w-0 flex-1 rounded-none border-0 focus:ring-0 @error('slug') !border-red-500 @enderror" placeholder="ssb-garuda" data-slug-input @error('slug') aria-invalid="true" @enderror>
                                    </div>
                                    <p class="mt-1.5 text-xs leading-5 text-slate-500">Gunakan huruf kecil, angka, atau tanda hubung. Nama ini menjadi alamat halaman SSB Anda.</p>
                                    <div class="mt-2 space-y-1" aria-live="polite">
                                        <p class="text-sm font-semibold text-slate-600" data-slug-feedback role="status"></p>
                                        <p class="hidden text-xs font-medium text-slate-600" data-slug-preview></p>
                                    </div>
                                    @error('slug') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="website" class="mb-2 block text-sm font-bold text-slate-800">Website atau media sosial <span class="font-medium text-slate-500">(opsional)</span></label>
                                    <input id="website" name="website" type="url" value="{{ old('website') }}" maxlength="255" class="application-field @error('website') !border-red-500 @enderror" placeholder="https://instagram.com/ssb-anda" @error('website') aria-invalid="true" @enderror>
                                    @error('website') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <div class="sm:col-span-2">
                                    <label for="message" class="mb-2 block text-sm font-bold text-slate-800">Ceritakan tentang SSB Anda <span class="font-medium text-slate-500">(opsional)</span></label>
                                    <textarea id="message" name="message" rows="4" maxlength="3000" class="application-field @error('message') !border-red-500 @enderror" placeholder="Program, kelompok usia, atau hal lain yang perlu kami ketahui" @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
                                    @error('message') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </section>

                        <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm" aria-labelledby="contact-person-heading">
                            <div class="border-b border-slate-100 px-5 py-5 sm:px-8">
                                <div class="flex items-start gap-4">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#293B91] text-sm font-extrabold text-white">02</span>
                                    <div>
                                        <h2 id="contact-person-heading" class="text-lg font-extrabold text-slate-900 sm:text-xl">Kontak narahubung</h2>
                                        <p class="mt-1 text-sm leading-6 text-slate-500">Admin LTS menggunakan informasi ini untuk menghubungi Anda.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-8">
                                <div>
                                    <label for="contact_name" class="mb-2 block text-sm font-bold text-slate-800">Nama narahubung <span class="text-red-600">*</span></label>
                                    <input id="contact_name" name="contact_name" value="{{ old('contact_name') }}" required maxlength="150" autocomplete="name" class="application-field @error('contact_name') !border-red-500 @enderror" placeholder="Nama pengelola atau pemilik" @error('contact_name') aria-invalid="true" @enderror>
                                    @error('contact_name') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="phone" class="mb-2 block text-sm font-bold text-slate-800">Nomor WhatsApp <span class="text-red-600">*</span></label>
                                    <input
                                        id="phone"
                                        name="phone"
                                        type="tel"
                                        inputmode="tel"
                                        pattern="^\+?[0-9]{8,16}$"
                                        value="{{ old('phone') }}"
                                        required
                                        maxlength="20"
                                        autocomplete="tel"
                                        data-whatsapp-input
                                        class="application-field @error('phone') !border-red-500 @enderror"
                                        placeholder="081234567890 atau +6281234567890"
                                        @error('phone') aria-invalid="true" @enderror
                                    >
                                    <p class="mt-1.5 text-xs leading-5 text-slate-500">Hanya menerima angka (contoh: 081234567890 atau +6281234567890).</p>
                                    <p class="mt-1 hidden text-xs font-semibold text-amber-700" data-whatsapp-feedback role="status"></p>
                                    @error('phone') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                @php
                                    $emailVerification = [
                                        'email' => (string) old('email', ''),
                                        'token' => (string) old('email_verification_token', ''),
                                        'verified' => app(\App\Services\TenantApplicationEmailVerification::class)->isVerified(old('email_verification_token'), old('email')),
                                        'sendUrl' => route('tenant-applications.email-code.send'),
                                        'verifyUrl' => route('tenant-applications.email-code.verify'),
                                        'csrf' => csrf_token(),
                                    ];
                                @endphp
                                <div class="sm:col-span-2" x-data="tenantApplicationEmailVerification(@js($emailVerification))" @email-verification-required.window="requireVerification()" @verification-code-submit="verifyCode()">
                                    <label for="email" class="mb-2 block text-sm font-bold text-slate-800">Email narahubung <span class="text-red-600">*</span></label>
                                    <div class="flex flex-col gap-2 sm:flex-row">
                                        <input id="email" name="email" type="email" value="{{ old('email') }}" x-model.trim="email" @input="emailChanged()" x-ref="email" required maxlength="150" autocomplete="email" class="application-field sm:flex-1 @error('email') !border-red-500 @enderror @error('email_verification_token') !border-red-500 @enderror" placeholder="nama@akademi.id" @error('email') aria-invalid="true" @enderror aria-describedby="email-verification-help">
                                        <button type="button" x-show="!verified && !codeSent" @click="sendCode()" :disabled="sending || cooldown > 0" class="inline-flex min-h-12 shrink-0 items-center justify-center rounded-xl bg-[#293B91] px-5 text-sm font-bold text-white transition hover:bg-[#1E2A68] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91] disabled:cursor-not-allowed disabled:opacity-60 tabular-nums" x-text="sendLabel">Kirim kode verifikasi</button>
                                        <span x-cloak x-show="verified" class="inline-flex min-h-12 shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-50 px-5 text-sm font-bold text-emerald-700 ring-1 ring-emerald-200">
                                            <svg class="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 5.29a1 1 0 0 1 .006 1.414l-7.5 7.57a1 1 0 0 1-1.42 0l-3.5-3.53a1 1 0 1 1 1.42-1.408l2.79 2.814 6.79-6.854a1 1 0 0 1 1.414-.006Z" clip-rule="evenodd"/></svg>
                                            Terverifikasi
                                        </span>
                                    </div>
                                    <p id="email-verification-help" x-show="!codeSent && !verified" class="mt-1.5 text-xs leading-5 text-slate-500">Kami kirim kode 6 angka ke email ini untuk memastikan alamatnya benar. Hasil peninjauan juga dikirim ke email ini.</p>

                                    <div x-cloak x-show="codeSent && !verified" x-transition.opacity.duration.200ms class="mt-3 rounded-2xl border border-[#293B91]/15 bg-[#F5F7FF] p-4 sm:p-5">
                                        <div class="flex items-start gap-3">
                                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-white text-[#293B91] shadow-sm ring-1 ring-[#293B91]/10" aria-hidden="true">
                                                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/></svg>
                                            </span>
                                            <div class="min-w-0 flex-1">
                                                <p id="email-otp-label" class="text-sm font-bold text-slate-900">Masukkan kode verifikasi</p>
                                                <p class="mt-0.5 text-sm leading-6 text-slate-600">Kode 6 angka sudah dikirim ke</p>
                                                <p class="truncate text-sm font-semibold text-slate-900" x-text="codeEmail"></p>
                                            </div>
                                        </div>

                                        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center">
                                            <div x-data="verificationCodeDigits()" x-modelable="state" x-model="code" role="group" aria-labelledby="email-otp-label" class="grid w-full grid-cols-6 gap-2 sm:w-[22rem]">
                                                @foreach (range(1, 6) as $position)
                                                    <input
                                                        @if ($position === 1)
                                                            id="email_otp"
                                                            autocomplete="one-time-code"
                                                            aria-label="Angka ke-1 dari 6"
                                                        @else
                                                            autocomplete="off"
                                                            aria-label="Angka ke-{{ $position }} dari 6"
                                                        @endif
                                                        data-code-digit
                                                        type="text"
                                                        inputmode="numeric"
                                                        :disabled="verifying"
                                                        :class="message && messageIsError ? 'border-red-400' : 'border-slate-300'"
                                                        class="h-12 w-full min-w-0 rounded-xl border bg-white p-0 text-center text-xl font-bold text-slate-900 tabular-nums caret-[#293B91] shadow-sm transition focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/15 focus:outline-none disabled:opacity-60 sm:h-14 sm:text-2xl"
                                                    >
                                                @endforeach
                                            </div>
                                            <button type="button" @click="verifyCode()" :disabled="verifying" class="inline-flex min-h-12 shrink-0 items-center justify-center rounded-xl bg-[#293B91] px-6 text-sm font-bold text-white transition hover:bg-[#1E2A68] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91] disabled:cursor-wait disabled:opacity-60 sm:min-h-14" x-text="verifying ? 'Memeriksa…' : 'Verifikasi'">Verifikasi</button>
                                        </div>

                                        <p x-show="message" x-text="message" :class="messageIsError ? 'text-red-700' : 'text-emerald-700'" class="mt-3 text-sm font-semibold" role="status" aria-live="polite"></p>

                                        <div class="mt-4 flex flex-col gap-2 border-t border-[#293B91]/10 pt-3 text-xs leading-5 text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                                            <span>Berlaku 10 menit · cek juga folder spam</span>
                                            <div class="flex items-center justify-between gap-5 sm:justify-end">
                                                <button type="button" @click="changeEmail()" class="font-bold text-slate-600 underline-offset-2 hover:text-[#293B91] hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91]">Ganti email</button>
                                                <button type="button" @click="sendCode()" :disabled="sending || cooldown > 0" class="font-bold text-[#293B91] tabular-nums underline-offset-2 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#293B91] disabled:cursor-not-allowed disabled:text-slate-400 disabled:no-underline" x-text="resendLabel">Kirim ulang kode</button>
                                            </div>
                                        </div>
                                    </div>

                                    <p x-cloak x-show="message && !(codeSent && !verified)" x-text="message" :class="messageIsError ? 'text-red-700' : 'text-emerald-700'" class="mt-2 text-sm font-semibold" role="status" aria-live="polite"></p>
                                    <input type="hidden" name="email_verification_token" :value="token" value="{{ old('email_verification_token') }}">
                                    @error('email') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                    @error('email_verification_token') <p class="mt-1.5 text-sm text-red-700" x-show="!verified">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        </section>

                        <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm" aria-labelledby="academy-address-heading">
                            <div class="border-b border-slate-100 px-5 py-5 sm:px-8">
                                <div class="flex items-start gap-4">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#293B91] text-sm font-extrabold text-white">03</span>
                                    <div>
                                        <h2 id="academy-address-heading" class="text-lg font-extrabold text-slate-900 sm:text-xl">Lokasi akademi</h2>
                                        <p class="mt-1 text-sm leading-6 text-slate-500">Pilih wilayah dari daftar agar alamat tercatat konsisten.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-8">
                                <div>
                                    <label for="province_code" class="mb-2 block text-sm font-bold text-slate-800">Provinsi <span class="text-red-600">*</span></label>
                                    <select id="province_code" name="province_code" required autocomplete="address-level1" x-model="provinceCode" @change="provinceChanged()" class="application-field @error('province_code') !border-red-500 @enderror" @error('province_code') aria-invalid="true" @enderror>
                                        <option value="">{{ $provinces === [] ? 'Data provinsi belum tersedia' : 'Pilih provinsi' }}</option>
                                        @foreach ($provinces as $province)
                                            <option value="{{ $province['code'] }}" @selected(old('province_code') === $province['code'])>{{ $province['name'] }}</option>
                                        @endforeach
                                    </select>
                                    @if ($provinces === [])
                                        <p class="mt-1.5 text-sm text-amber-700">Data wilayah belum tersedia. Silakan hubungi admin LigaTopSkor.</p>
                                    @endif
                                    @error('province_code') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="regency_code" class="mb-2 block text-sm font-bold text-slate-800">Kabupaten / kota <span class="text-red-600">*</span></label>
                                    <select id="regency_code" name="regency_code" required autocomplete="address-level2" x-model="regencyCode" @change="regencyChanged()" :disabled="!provinceCode || loading.regencies" class="application-field @error('regency_code') !border-red-500 @enderror" @error('regency_code') aria-invalid="true" @enderror>
                                        <option value="" x-text="loading.regencies ? 'Memuat kabupaten / kota…' : 'Pilih kabupaten / kota'"></option>
                                        <template x-for="option in regencies" :key="option.code"><option :value="option.code" x-text="option.name"></option></template>
                                    </select>
                                    @error('regency_code') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="district_code" class="mb-2 block text-sm font-bold text-slate-800">Kecamatan <span class="font-medium text-slate-500">(opsional)</span></label>
                                    <select id="district_code" name="district_code" autocomplete="address-level3" x-model="districtCode" @change="districtChanged()" :disabled="!regencyCode || loading.districts" class="application-field @error('district_code') !border-red-500 @enderror" @error('district_code') aria-invalid="true" @enderror>
                                        <option value="" x-text="loading.districts ? 'Memuat kecamatan…' : 'Pilih kecamatan'"></option>
                                        <template x-for="option in districts" :key="option.code"><option :value="option.code" x-text="option.name"></option></template>
                                    </select>
                                    @error('district_code') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <div>
                                    <label for="village_code" class="mb-2 block text-sm font-bold text-slate-800">Desa / kelurahan <span class="font-medium text-slate-500">(opsional)</span></label>
                                    <select id="village_code" name="village_code" autocomplete="address-level4" x-model="villageCode" :disabled="!districtCode || loading.villages" class="application-field @error('village_code') !border-red-500 @enderror" @error('village_code') aria-invalid="true" @enderror>
                                        <option value="" x-text="loading.villages ? 'Memuat desa / kelurahan…' : 'Pilih desa / kelurahan'"></option>
                                        <template x-for="option in villages" :key="option.code"><option :value="option.code" x-text="option.name"></option></template>
                                    </select>
                                    @error('village_code') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                </div>

                                <p x-cloak x-show="regionError" role="status" class="sm:col-span-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" x-text="regionError"></p>

                                <div class="sm:col-span-2">
                                    <label for="address" class="mb-2 block text-sm font-bold text-slate-800">Alamat jalan / patokan <span class="font-medium text-slate-500">(opsional)</span></label>
                                    <textarea id="address" name="address" rows="3" maxlength="2000" autocomplete="street-address" class="application-field @error('address') !border-red-500 @enderror" placeholder="Nama jalan, nomor, atau patokan lapangan" @error('address') aria-invalid="true" @enderror>{{ old('address') }}</textarea>
                                    @error('address') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                    <p class="mt-1.5 text-xs leading-5 text-slate-500">Kode pos diambil otomatis jika desa atau kelurahan dipilih.</p>
                                </div>
                            </div>
                        </section>

                        <div class="space-y-2">
                            <label for="privacy_consent" class="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm @error('privacy_consent') !border-red-400 @enderror">
                                <input id="privacy_consent" name="privacy_consent" type="checkbox" value="1" @checked(old('privacy_consent')) required class="mt-1 size-4 shrink-0 rounded border-slate-300 text-[#293B91] focus:ring-[#293B91]">
                                <span class="text-sm leading-6 text-slate-700">Saya menyetujui LigaTopSkor menghubungi saya dan menggunakan informasi ini untuk meninjau pengajuan SSB. <span class="text-red-600">*</span></span>
                            </label>
                            @error('privacy_consent') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                        </div>

                        <div class="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <a href="{{ route('home') }}" class="inline-flex min-h-11 items-center justify-center rounded-xl border border-slate-300 bg-white px-5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">Kembali ke beranda</a>
                            <button type="submit" :disabled="submitting" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#C91D2E] px-6 text-sm font-bold text-white shadow-sm transition hover:bg-[#A91625] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C91D2E] disabled:cursor-wait disabled:opacity-70">
                                <span x-text="submitting ? 'Mengirim pengajuan…' : 'Kirim pengajuan'">Kirim pengajuan</span>
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6" /></svg>
                            </button>
                        </div>
                    </form>
                </div>

                <aside class="space-y-5 lg:col-span-1 lg:sticky lg:top-24">
                    <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7">
                        <div class="flex items-center gap-3">
                            <span class="flex size-12 items-center justify-center rounded-2xl bg-[#E8EEFF] text-[#293B91]" aria-hidden="true">
                                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5h15A2.5 2.5 0 0 1 22 10v8a2.5 2.5 0 0 1-2.5 2.5h-15A2.5 2.5 0 0 1 2 18v-8a2.5 2.5 0 0 1 2.5-2.5Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 7.5V6a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v1.5M8 12h8m-8 3.5h5" />
                                </svg>
                            </span>
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-500">Kemitraan akademi</p>
                                <h2 class="mt-1 font-extrabold text-slate-900">Proses pengajuan</h2>
                            </div>
                        </div>
                        <div class="mt-6 space-y-4 border-t border-slate-100 pt-5 text-sm leading-6 text-slate-600">
                            <p class="flex gap-3"><span class="font-black text-[#293B91]">1.</span><span>Isi profil SSB dan kontak narahubung yang dapat dihubungi.</span></p>
                            <p class="flex gap-3"><span class="font-black text-[#293B91]">2.</span><span>Admin LTS menerima dan meninjau informasi akademi Anda.</span></p>
                            <p class="flex gap-3"><span class="font-black text-[#293B91]">3.</span><span>Tim kami menghubungi Anda untuk tindak lanjut setelah peninjauan.</span></p>
                        </div>
                    </section>

                    <section class="rounded-3xl border border-blue-100 bg-blue-50 p-6 text-sm leading-6 text-blue-950">
                        <h2 class="font-extrabold">Pengajuan belum membuat akun</h2>
                        <p class="mt-2">Akun pengelola dan halaman publik SSB disiapkan setelah pengajuan disetujui Admin LTS.</p>
                    </section>
                </aside>
            </div>
        </section>
        @endif
    </main>

    <x-marketing.footer />

    <style>
        .application-field {
            width: 100%;
            min-height: 48px;
            border: 1px solid rgb(148 163 184 / 28%);
            border-radius: 0.75rem;
            background: #ffffff;
            padding: 0.75rem 1rem;
            color: #172033;
            font-size: 0.875rem;
            line-height: 1.25rem;
            outline: none;
            transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease;
        }

        .application-field::placeholder {
            color: #94a3b8;
        }

        .application-field:focus {
            border-color: #293B91;
            background: #ffffff;
            box-shadow: 0 0 0 3px rgb(41 59 145 / 10%);
        }

        .application-field:disabled {
            cursor: not-allowed;
            color: #64748b;
            background: #f1f5f9;
        }

        .application-field option {
            color: #172033;
            background: #ffffff;
        }
    </style>

    <script>
        (() => {
            const phoneInput = document.querySelector('[data-whatsapp-input]');

            if (phoneInput) {
                const phoneFeedback = document.querySelector('[data-whatsapp-feedback]');
                const sanitizeWhatsapp = (raw) => raw.replace(/[^0-9+]/g, '').replace(/(?!^)\+/g, '');

                const showPhoneHint = (message) => {
                    if (!phoneFeedback) {
                        return;
                    }

                    if (message) {
                        phoneFeedback.textContent = message;
                        phoneFeedback.classList.remove('hidden');
                    } else {
                        phoneFeedback.textContent = '';
                        phoneFeedback.classList.add('hidden');
                    }
                };

                phoneInput.addEventListener('keydown', (event) => {
                    if (event.ctrlKey || event.metaKey || event.altKey) {
                        return;
                    }

                    const allowedKeys = ['Backspace', 'Delete', 'Tab', 'Escape', 'Enter', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'];

                    if (allowedKeys.includes(event.key) || /^[0-9]$/.test(event.key)) {
                        return;
                    }

                    if (event.key === '+' && phoneInput.selectionStart === 0 && !phoneInput.value.startsWith('+')) {
                        return;
                    }

                    event.preventDefault();
                    showPhoneHint('Kolom nomor WhatsApp hanya menerima angka.');
                });

                phoneInput.addEventListener('input', () => {
                    const sanitized = sanitizeWhatsapp(phoneInput.value);

                    if (phoneInput.value !== sanitized) {
                        phoneInput.value = sanitized;
                        showPhoneHint('Karakter teks otomatis dihapus. Masukkan angka saja.');
                    } else {
                        showPhoneHint('');
                    }
                });

                phoneInput.value = sanitizeWhatsapp(phoneInput.value);
            }
        })();

        (() => {
            const input = document.querySelector('[data-slug-input]');

            if (!input) {
                return;
            }

            const feedback = document.querySelector('[data-slug-feedback]');
            const preview = document.querySelector('[data-slug-preview]');
            const endpoint = @js(route('tenant-applications.slugs.available'));
            let timer = null;
            let controller = null;

            const clearPreview = () => {
                if (!preview) {
                    return;
                }

                preview.textContent = '';
                preview.classList.add('hidden');
            };

            const checkAvailability = () => {
                window.clearTimeout(timer);
                controller?.abort();

                const slug = input.value.trim().toLowerCase();

                if (!feedback || slug === '') {
                    if (feedback) {
                        feedback.textContent = '';
                    }

                    clearPreview();

                    return;
                }

                if (!/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(slug)) {
                    feedback.textContent = 'Format tidak valid. Gunakan 1–63 huruf kecil, angka, atau tanda hubung.';
                    feedback.className = 'mt-1 text-sm font-semibold text-red-700';
                    clearPreview();

                    return;
                }

                feedback.textContent = 'Memeriksa ketersediaan alamat…';
                feedback.className = 'mt-1 text-sm font-semibold text-slate-600';
                clearPreview();

                timer = window.setTimeout(async () => {
                    controller = new AbortController();
                    const url = new URL(endpoint, window.location.origin);
                    url.searchParams.set('slug', slug);

                    try {
                        const response = await fetch(url, {
                            headers: { Accept: 'application/json' },
                            cache: 'no-store',
                            signal: controller.signal,
                        });

                        if (!response.ok) {
                            throw new Error('Availability check failed');
                        }

                        const result = await response.json();

                        if (input.value.trim().toLowerCase() !== slug) {
                            return;
                        }

                        feedback.textContent = result.available
                            ? 'Tersedia — alamat ini bisa digunakan.'
                            : `Tidak tersedia — ${result.message}`;
                        feedback.className = `mt-1 text-sm font-semibold ${result.available ? 'text-emerald-700' : 'text-red-700'}`;

                        if (preview && result.url) {
                            preview.textContent = `Alamat halaman: ${result.url}`;
                            preview.classList.remove('hidden');
                        }
                    } catch (error) {
                        if (error.name !== 'AbortError') {
                            feedback.textContent = 'Ketersediaan belum dapat diperiksa. Formulir akan memeriksa ulang saat dikirim.';
                            feedback.className = 'mt-1 text-sm font-semibold text-amber-700';
                            clearPreview();
                        }
                    }
                }, 350);
            };

            input.addEventListener('input', checkAvailability);

            if (input.value.trim() !== '') {
                checkAvailability();
            }
        })();

        /**
         * Six one-digit boxes that act as one code field: typing moves to the next box, Backspace
         * goes back, and a pasted or autofilled code is spread across every box.
         */
        window.verificationCodeDigits = () => ({
            inputs: [],
            state: '',

            init() {
                this.inputs = Array.from(this.$root.querySelectorAll('input'));
                this.distribute(this.state);

                this.$watch('state', (state) => {
                    if (this.read() !== (state ?? '')) {
                        this.distribute(state);
                    }
                });

                this.inputs.forEach((input, index) => {
                    input.addEventListener('input', (event) => {
                        event.stopPropagation();
                        const value = event.target.value;

                        if (value.length > 1) {
                            this.distribute(value);
                            this.commit();
                            this.focusInput(this.firstEmptyIndex());

                            return;
                        }

                        if (/\D/.test(value)) {
                            event.target.value = '';

                            return;
                        }

                        this.commit();

                        if (value !== '') {
                            this.focusInput(index + 1);
                        }
                    });

                    input.addEventListener('keydown', (event) => {
                        if (['Backspace', 'Delete'].includes(event.key) && event.target.value === '') {
                            this.focusInput(index - 1);
                        } else if (event.key === 'ArrowLeft') {
                            event.preventDefault();
                            this.focusInput(index - 1);
                        } else if (event.key === 'ArrowRight') {
                            event.preventDefault();
                            this.focusInput(index + 1);
                        } else if (event.key === 'Enter') {
                            event.preventDefault();
                            this.$dispatch('verification-code-submit');
                        }
                    });

                    input.addEventListener('focus', (event) => event.target.setSelectionRange(0, 1));

                    input.addEventListener('pointerdown', (event) => {
                        const target = Math.min(index, this.firstEmptyIndex());

                        if (target !== index) {
                            event.preventDefault();
                            this.focusInput(target);
                        }
                    });
                });
            },

            distribute(value) {
                const digits = String(value ?? '').replace(/\D/g, '').slice(0, this.inputs.length);

                this.inputs.forEach((input, index) => {
                    input.value = digits[index] ?? '';
                });
            },

            read() {
                return this.inputs.map((input) => input.value).join('');
            },

            commit() {
                this.state = this.read();
            },

            firstEmptyIndex() {
                const index = this.inputs.findIndex((input) => input.value === '');

                return index === -1 ? this.inputs.length - 1 : index;
            },

            focusInput(index) {
                const input = this.inputs[Math.max(0, Math.min(index, this.inputs.length - 1))];

                if (document.activeElement === input) {
                    input.setSelectionRange(0, 1);

                    return;
                }

                input?.focus();
            },
        });

        window.tenantApplicationEmailVerification = (config) => ({
            email: config.email,
            token: config.verified ? config.token : '',
            verified: config.verified,
            verifiedEmail: config.verified ? config.email.toLowerCase() : '',
            codeEmail: '',
            codeSent: false,
            code: '',
            sending: false,
            verifying: false,
            cooldown: 0,
            timer: null,
            message: '',
            messageIsError: false,

            init() {
                this.$watch('code', (code) => {
                    if (this.messageIsError && (code ?? '') !== '') {
                        this.say('');
                    }

                    if (/^\d{6}$/.test(code ?? '') && !this.verifying) {
                        this.verifyCode();
                    }
                });
            },

            get resendLabel() {
                if (this.sending) {
                    return 'Mengirim…';
                }

                if (this.cooldown > 0) {
                    return `Kirim ulang (${Math.floor(this.cooldown / 60)}:${String(this.cooldown % 60).padStart(2, '0')})`;
                }

                return 'Kirim ulang kode';
            },

            focusCode() {
                this.$nextTick(() => this.$root.querySelector('#email_otp')?.focus());
            },

            changeEmail() {
                this.codeSent = false;
                this.code = '';
                this.say('');
                this.$nextTick(() => {
                    this.$refs.email.focus();
                    this.$refs.email.select();
                });
            },

            get sendLabel() {
                if (this.sending) {
                    return 'Mengirim…';
                }

                if (this.cooldown > 0) {
                    return `Kirim ulang (${this.cooldown} dtk)`;
                }

                return this.codeSent ? 'Kirim ulang kode' : 'Kirim kode verifikasi';
            },

            say(message, isError = false) {
                this.message = message;
                this.messageIsError = isError;
            },

            emailChanged() {
                const current = this.email.toLowerCase();

                if (this.verified && current !== this.verifiedEmail) {
                    this.verified = false;
                    this.token = '';
                    this.say('Email berubah. Kirim kode verifikasi untuk email yang baru.');
                }

                if (this.codeSent && current !== this.codeEmail) {
                    this.codeSent = false;
                    this.code = '';
                }
            },

            requireVerification() {
                this.say(this.codeSent
                    ? 'Masukkan kode dari email, lalu tekan Verifikasi sebelum mengirim pengajuan.'
                    : 'Verifikasi email narahubung dulu: tekan "Kirim kode verifikasi", lalu masukkan kodenya.', true);
                this.$refs.email.scrollIntoView({ behavior: 'smooth', block: 'center' });

                if (this.codeSent) {
                    this.focusCode();
                } else {
                    this.$refs.email.focus({ preventScroll: true });
                }
            },

            async post(url, body) {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': config.csrf,
                    },
                    body: JSON.stringify(body),
                });
                let data = {};

                try {
                    data = await response.json();
                } catch {
                    data = {};
                }

                return { response, data };
            },

            errorFrom(data) {
                const first = Object.values(data.errors ?? {})[0];

                return Array.isArray(first) ? first[0] : (data.message ?? 'Terjadi kesalahan. Coba lagi.');
            },

            startCooldown(seconds) {
                clearInterval(this.timer);
                this.cooldown = Math.max(0, Math.ceil(Number(seconds) || 0));

                if (this.cooldown === 0) {
                    return;
                }

                this.timer = setInterval(() => {
                    this.cooldown -= 1;

                    if (this.cooldown <= 0) {
                        this.cooldown = 0;
                        clearInterval(this.timer);
                    }
                }, 1000);
            },

            async sendCode() {
                if (this.email === '') {
                    this.say('Isi email narahubung terlebih dahulu.', true);
                    this.$refs.email.focus();

                    return;
                }

                const isResend = this.codeSent;

                this.sending = true;
                this.say('');

                try {
                    const { response, data } = await this.post(config.sendUrl, { email: this.email });

                    if (response.ok) {
                        this.codeSent = true;
                        this.codeEmail = this.email.toLowerCase();
                        this.code = '';
                        this.say(isResend ? 'Kode baru sudah dikirim. Gunakan kode yang terbaru.' : '');
                        this.startCooldown(data.retry_after ?? 60);
                        this.focusCode();
                    } else if (response.status === 429) {
                        this.say(data.retry_after ? data.message : 'Terlalu banyak permintaan kode dari perangkat ini. Coba lagi beberapa menit lagi.', true);
                        this.startCooldown(data.retry_after ?? response.headers.get('Retry-After') ?? 60);
                    } else {
                        this.say(this.errorFrom(data), true);
                    }
                } catch {
                    this.say('Kode tidak dapat dikirim. Periksa koneksi, lalu coba lagi.', true);
                } finally {
                    this.sending = false;
                }
            },

            async verifyCode() {
                if (this.verifying) {
                    return;
                }

                if (!/^\d{6}$/.test(this.code ?? '')) {
                    this.say('Masukkan 6 angka kode verifikasi dari email.', true);
                    this.focusCode();

                    return;
                }

                this.verifying = true;

                try {
                    const { response, data } = await this.post(config.verifyUrl, { email: this.email, otp: this.code });

                    if (response.ok) {
                        this.token = data.token;
                        this.verified = true;
                        this.verifiedEmail = this.email.toLowerCase();
                        this.codeSent = false;
                        this.code = '';
                        this.startCooldown(0);
                        this.say('Email terverifikasi. Silakan lanjutkan mengisi formulir.');
                    } else if (response.status === 429) {
                        this.say('Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.', true);
                    } else {
                        this.say(this.errorFrom(data), true);
                        this.code = '';
                    }
                } catch {
                    this.say('Kode tidak dapat diperiksa. Periksa koneksi, lalu coba lagi.', true);
                } finally {
                    this.verifying = false;

                    if (!this.verified) {
                        this.focusCode();
                    }
                }
            },
        });

        window.tenantApplicationAddressForm = () => ({
            provinceCode: @js(old('province_code', '')),
            regencyCode: @js(old('regency_code', '')),
            districtCode: @js(old('district_code', '')),
            villageCode: @js(old('village_code', '')),
            regencies: [],
            districts: [],
            villages: [],
            submitting: false,
            loading: { regencies: false, districts: false, villages: false },

            handleSubmit(event) {
                const proof = event.target.querySelector('[name="email_verification_token"]');

                if (proof && proof.value === '') {
                    event.preventDefault();
                    window.dispatchEvent(new CustomEvent('email-verification-required'));

                    return;
                }

                this.submitting = true;
            },
            regionError: '',
            endpoint: @js(route('tenant-applications.regions', ['level' => '__LEVEL__'])),

            async init() {
                const saved = {
                    regency: this.regencyCode,
                    district: this.districtCode,
                    village: this.villageCode,
                };

                if (!this.provinceCode) {
                    return;
                }

                this.regencyCode = '';
                this.districtCode = '';
                this.villageCode = '';

                const [regencies, districts, villages] = await Promise.all([
                    this.load('regencies', 'province_code', this.provinceCode),
                    this.load('districts', 'regency_code', saved.regency),
                    this.load('villages', 'district_code', saved.district),
                ]);

                this.regencies = regencies;
                this.districts = districts;
                this.villages = villages;

                await this.$nextTick();

                this.regencyCode = saved.regency;
                this.districtCode = saved.district;
                this.villageCode = saved.village;
            },

            async load(level, parameter, code) {
                if (!code) {
                    return [];
                }

                this.loading[level] = true;
                this.regionError = '';
                const url = new URL(this.endpoint.replace('__LEVEL__', level), window.location.origin);
                url.searchParams.set(parameter, code);

                try {
                    const response = await fetch(url, { headers: { Accept: 'application/json' } });
                    if (!response.ok) {
                        this.regionError = 'Data wilayah tidak dapat dimuat. Periksa pilihan sebelumnya, lalu coba lagi.';
                        return [];
                    }

                    return await response.json();
                } catch {
                    this.regionError = 'Data wilayah tidak dapat dimuat. Periksa koneksi, lalu coba lagi.';
                    return [];
                } finally {
                    this.loading[level] = false;
                }
            },

            async provinceChanged() {
                this.regencyCode = '';
                this.districtCode = '';
                this.villageCode = '';
                this.districts = [];
                this.villages = [];
                this.regencies = await this.load('regencies', 'province_code', this.provinceCode);
            },

            async regencyChanged() {
                this.districtCode = '';
                this.villageCode = '';
                this.villages = [];
                this.districts = await this.load('districts', 'regency_code', this.regencyCode);
            },

            async districtChanged() {
                this.villageCode = '';
                this.villages = await this.load('villages', 'district_code', this.districtCode);
            },
        });
    </script>
@endsection
