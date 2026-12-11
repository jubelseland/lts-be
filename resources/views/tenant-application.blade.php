@extends('layouts.marketing')

@section('meta_title', 'Gabung sebagai SSB | Liga TopSkor')
@section('meta_description', 'Ajukan akademi sepak bola Anda untuk bergabung dengan ekosistem LigaTopSkor.')
@section('minimal_marketing_assets', true)

@section('content')
    <x-marketing.header />

    <main id="main-content" class="tenant-application-page min-h-screen bg-[#F3F4F6] text-[#172033]">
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

                    <form method="POST" action="{{ route('tenant-applications.store') }}" class="space-y-6" x-data="tenantApplicationAddressForm()" @submit="submitting = true">
                        @csrf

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
                                    <label for="subdomain" class="mb-2 block text-sm font-bold text-slate-800">Subdomain portal SSB <span class="text-red-600">*</span></label>
                                    <div class="flex min-h-12 overflow-hidden rounded-xl border border-slate-300 focus-within:border-[#293B91] focus-within:ring-2 focus-within:ring-[#293B91]/10">
                                        <input id="subdomain" name="subdomain" value="{{ old('subdomain') }}" required maxlength="63" autocomplete="off" autocapitalize="none" spellcheck="false" class="application-field min-w-0 flex-1 rounded-none border-0 focus:ring-0 @error('subdomain') !border-red-500 @enderror" placeholder="ssb-garuda" data-subdomain-input @error('subdomain') aria-invalid="true" @enderror>
                                        <span class="inline-flex shrink-0 items-center border-l border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-600">.{{ config('tenancy.base_domain') }}</span>
                                    </div>
                                    <p class="mt-1.5 text-xs leading-5 text-slate-500">Gunakan huruf kecil, angka, atau tanda hubung. Nama ini menjadi alamat portal SSB Anda.</p>
                                    <div class="mt-2 space-y-1" aria-live="polite">
                                        <p class="text-sm font-semibold text-slate-600" data-subdomain-feedback role="status"></p>
                                        <p class="hidden text-xs font-medium text-slate-600" data-subdomain-preview></p>
                                    </div>
                                    @error('subdomain') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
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

                                <div class="sm:col-span-2">
                                    <label for="email" class="mb-2 block text-sm font-bold text-slate-800">Email narahubung <span class="text-red-600">*</span></label>
                                    <input id="email" name="email" type="email" value="{{ old('email') }}" required maxlength="150" autocomplete="email" class="application-field @error('email') !border-red-500 @enderror" placeholder="nama@akademi.id" @error('email') aria-invalid="true" @enderror>
                                    @error('email') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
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

                        @if ($plans->isNotEmpty())
                            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm" aria-labelledby="subscription-plan-heading" x-data="{ billingCycle: @js(old('billing_cycle', 'monthly')), monthCount: @js((int) old('month_count', 1)), rupiah(value) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(value) } }">
                                <div class="border-b border-slate-100 px-5 py-5 sm:px-8">
                                    <div class="flex items-start gap-4">
                                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#293B91] text-sm font-extrabold text-white">04</span>
                                        <div>
                                            <h2 id="subscription-plan-heading" class="text-lg font-extrabold text-slate-900 sm:text-xl">Pilih paket</h2>
                                            <p class="mt-1 text-sm leading-6 text-slate-500">Pilihan dipakai saat pengajuan disetujui. Trial, bila ada, mulai dari tanggal persetujuan.</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-8">
                                    <fieldset>
                                        <legend class="mb-2 block text-sm font-bold text-slate-800">Siklus pembayaran <span class="text-red-600">*</span></legend>
                                        <div class="grid grid-cols-2 gap-2">
                                            @foreach (\App\Enums\BillingCycle::cases() as $cycle)
                                                <label class="flex min-h-11 cursor-pointer items-center justify-center rounded-xl border border-slate-300 text-sm font-semibold text-slate-700 has-checked:border-[#293B91] has-checked:bg-[#E8EEFF] has-checked:text-[#293B91] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-[#293B91]">
                                                    <input type="radio" name="billing_cycle" value="{{ $cycle->value }}" x-model="billingCycle" @checked(old('billing_cycle', 'monthly') === $cycle->value) required class="sr-only">
                                                    {{ $cycle->getLabel() }}
                                                </label>
                                            @endforeach
                                        </div>
                                        @error('billing_cycle') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                    </fieldset>

                                    <div x-show="billingCycle === 'monthly'">
                                        <label for="month_count" class="mb-2 block text-sm font-bold text-slate-800">Jumlah bulan <span class="text-red-600">*</span></label>
                                        <input id="month_count" name="month_count" type="number" inputmode="numeric" min="1" max="{{ \App\Enums\BillingCycle::MAX_MONTH_COUNT }}" value="{{ old('month_count', 1) }}" x-model.number="monthCount" :disabled="billingCycle !== 'monthly'" required class="application-field @error('month_count') !border-red-500 @enderror" @error('month_count') aria-invalid="true" @enderror>
                                        @error('month_count') <p class="mt-1.5 text-sm text-red-700">{{ $message }}</p> @enderror
                                    </div>

                                    <fieldset class="grid gap-3 sm:col-span-2">
                                        <legend class="sr-only">Paket langganan</legend>
                                        @foreach ($plans as $plan)
                                            <label class="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200 p-4 transition has-checked:border-[#293B91] has-checked:bg-[#F5F7FF] sm:p-5">
                                                <input type="radio" name="subscription_plan_id" value="{{ $plan->id }}" @checked(old('subscription_plan_id') === $plan->id) required class="mt-1 size-4 shrink-0 border-slate-300 text-[#293B91] focus:ring-[#293B91]">
                                                <span class="min-w-0 flex-1">
                                                    <span class="flex flex-wrap items-center justify-between gap-2">
                                                        <span class="flex flex-wrap items-center gap-2">
                                                            <span class="text-base font-extrabold text-slate-900">{{ $plan->name }}</span>
                                                            @if ($plan->trial_days > 0)
                                                                <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-bold text-emerald-800">Trial {{ $plan->trial_days }} hari</span>
                                                            @endif
                                                        </span>
                                                        <span class="text-sm font-bold text-[#293B91]">
                                                            <span x-show="billingCycle === 'monthly'">{{ \App\Support\RupiahFormatter::format($plan->monthly_price) }} / bulan</span>
                                                            <span x-cloak x-show="billingCycle === 'yearly'">{{ \App\Support\RupiahFormatter::format($plan->yearly_price) }} / tahun</span>
                                                        </span>
                                                    </span>
                                                    @if (filled($plan->description))
                                                        <span class="mt-1 block text-sm leading-6 text-slate-600">{{ $plan->description }}</span>
                                                    @endif
                                                    <span x-cloak x-show="billingCycle === 'monthly' && monthCount > 1 && monthCount <= {{ \App\Enums\BillingCycle::MAX_MONTH_COUNT }}" class="mt-1 block text-sm font-semibold text-slate-700" x-text="'Total ' + monthCount + ' bulan: ' + rupiah({{ $plan->monthly_price }} * monthCount)"></span>
                                                    <span class="mt-2 block text-xs leading-5 text-slate-500">{{ collect($plan->features)->map(fn (string $feature): ?string => \App\Enums\SubscriptionFeature::tryFrom($feature)?->getLabel())->filter()->implode(' · ') }}</span>
                                                </span>
                                            </label>
                                        @endforeach
                                        @error('subscription_plan_id') <p class="text-sm text-red-700">{{ $message }}</p> @enderror
                                    </fieldset>
                                </div>
                            </section>
                        @endif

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
            const input = document.querySelector('[data-subdomain-input]');

            if (!input) {
                return;
            }

            const feedback = document.querySelector('[data-subdomain-feedback]');
            const preview = document.querySelector('[data-subdomain-preview]');
            const endpoint = @js(route('tenant-applications.subdomains.available'));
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

                const subdomain = input.value.trim().toLowerCase();

                if (!feedback || subdomain === '') {
                    if (feedback) {
                        feedback.textContent = '';
                    }

                    clearPreview();

                    return;
                }

                if (!/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/.test(subdomain)) {
                    feedback.textContent = 'Format tidak valid. Gunakan 1–63 huruf kecil, angka, atau tanda hubung.';
                    feedback.className = 'mt-1 text-sm font-semibold text-red-700';
                    clearPreview();

                    return;
                }

                feedback.textContent = 'Memeriksa ketersediaan subdomain…';
                feedback.className = 'mt-1 text-sm font-semibold text-slate-600';
                clearPreview();

                timer = window.setTimeout(async () => {
                    controller = new AbortController();
                    const url = new URL(endpoint, window.location.origin);
                    url.searchParams.set('subdomain', subdomain);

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

                        if (input.value.trim().toLowerCase() !== subdomain) {
                            return;
                        }

                        feedback.textContent = result.available
                            ? 'Tersedia — subdomain ini bisa digunakan.'
                            : `Tidak tersedia — ${result.message}`;
                        feedback.className = `mt-1 text-sm font-semibold ${result.available ? 'text-emerald-700' : 'text-red-700'}`;

                        if (preview && result.portal) {
                            preview.textContent = `Preview alamat portal: ${window.location.protocol}//${result.portal}`;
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
            regionError: '',
            endpoint: @js(route('tenant-applications.regions', ['level' => '__LEVEL__'])),

            async init() {
                if (this.provinceCode) {
                    this.regencies = await this.load('regencies', 'province_code', this.provinceCode);
                }

                if (this.regencyCode) {
                    this.districts = await this.load('districts', 'regency_code', this.regencyCode);
                }

                if (this.districtCode) {
                    this.villages = await this.load('villages', 'district_code', this.districtCode);
                }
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
