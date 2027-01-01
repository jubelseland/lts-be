@extends('layouts.marketing')

@section('meta_title', 'Pendaftaran Siswa | ' . $tenant->name)
@section('meta_description', 'Daftarkan calon siswa ke ' . $tenant->name . ' melalui formulir pendaftaran resmi.')
@section('meta_robots', 'noindex,follow')

@section('content')
    @php($tenantLogoUrl = \App\Support\TenantLogoStorage::url($tenant->logo_path))
    @php($tenantProfileUrl = route('ssb.detail', ['slug' => $tenant->slug]))
    @php($registrationFormAction = route('ssb.registration.store', ['slug' => $tenant->slug]))
    <x-marketing.header />

    <main id="main-content" class="student-registration-page min-h-screen bg-[#F3F4F6]">
        <section class="relative isolate overflow-hidden bg-[#101a34] pb-12 pt-28 text-white sm:pb-16 sm:pt-32">
            <div class="absolute inset-0 -z-10 bg-[radial-gradient(circle_at_top_right,_rgba(41,59,145,0.85),_transparent_55%)]"></div>
            <div class="mx-auto max-w-[1320px] px-4 sm:px-7 lg:px-12">
                <nav class="mb-7 flex items-center gap-2 text-sm text-white/90" aria-label="Breadcrumb">
                    <a href="{{ route('home') }}" class="hover:text-white">Beranda</a>
                    <span aria-hidden="true">/</span>
                    <a href="{{ $tenantProfileUrl }}" class="hover:text-white">{{ $tenant->name }}</a>
                    <span aria-hidden="true">/</span>
                    <span class="font-semibold text-white">Pendaftaran siswa</span>
                </nav>

                <div class="flex flex-col gap-8 md:flex-row md:items-center md:justify-between">
                    <div class="max-w-3xl">
                        <span class="inline-flex items-center gap-2 rounded-full border border-emerald-300/25 bg-emerald-300/10 px-3 py-1 text-xs font-bold uppercase tracking-[0.16em] text-emerald-200">
                            <span class="size-2 rounded-full bg-emerald-300"></span>
                            Pendaftaran dibuka
                        </span>
                        <h1 class="mt-5 font-serif text-3xl font-bold tracking-tight sm:text-4xl lg:text-5xl">Daftarkan calon pemain</h1>
                        <p class="mt-4 max-w-2xl text-base leading-7 text-slate-200 sm:text-lg">
                            Isi data calon siswa dan orang tua/wali. Tim {{ $tenant->name }} akan meninjau pendaftaran dan mengonfirmasinya lewat WhatsApp ke nomor yang Anda isi.
                        </p>
                    </div>

                    <div class="flex items-center gap-3 self-start rounded-3xl border border-white/15 bg-white/5 p-3 shadow-lg shadow-slate-950/15 md:self-center" aria-label="Liga TopSkor dan {{ $tenant->name }}">
                        <div class="grid size-16 shrink-0 place-items-center rounded-2xl bg-white p-2.5 sm:size-20">
                            <img src="{{ asset('images/landing/logo-lts.png') }}" alt="Liga TopSkor" class="max-h-full w-full object-contain">
                        </div>
                        <div class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-2xl border border-white/20 bg-white p-2 sm:size-20">
                            @if ($tenantLogoUrl)
                                <img src="{{ $tenantLogoUrl }}" alt="Logo {{ $tenant->name }}" class="size-full object-contain">
                            @else
                                <span class="font-extrabold tracking-wide text-[#293B91]" role="img" aria-label="Logo {{ $tenant->name }}">{{ mb_strtoupper(mb_substr($tenant->short_name ?: $tenant->name, 0, 2)) }}</span>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="mx-auto max-w-[1320px] px-4 py-8 sm:px-7 sm:py-12 lg:px-12">
            <div class="grid items-start gap-8 lg:grid-cols-3">
                <div class="lg:col-span-2">
                    @if ($errors->any())
                        <div role="alert" class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                            <p class="font-bold">Periksa kembali data pendaftaran Anda.</p>
                            <ul class="mt-2 list-inside list-disc space-y-1">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form method="POST" action="{{ $registrationFormAction }}" class="space-y-6">
                            @csrf

                            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm" aria-labelledby="student-details-heading">
                                <div class="border-b border-slate-100 px-5 py-5 sm:px-8">
                                    <div class="flex items-start gap-4">
                                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#293B91] text-sm font-extrabold text-white">01</span>
                                        <div>
                                            <h2 id="student-details-heading" class="text-lg font-extrabold text-slate-900 sm:text-xl">Data calon siswa</h2>
                                            <p class="mt-1 text-sm leading-6 text-slate-500">Isi sesuai dokumen identitas calon pemain.</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-8">
                                    <div class="sm:col-span-2">
                                        <label for="name" class="mb-2 block text-sm font-bold text-slate-800">Nama lengkap siswa <span class="text-red-600">*</span></label>
                                        <input id="name" name="name" value="{{ old('name') }}" autocomplete="name" required minlength="3" maxlength="150" class="min-h-12 w-full rounded-xl border {{ $errors->has('name') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" placeholder="Nama sesuai akta atau kartu keluarga" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                                        @error('name')<p id="name-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>

                                    <div>
                                        <label for="birth_date" class="mb-2 block text-sm font-bold text-slate-800">Tanggal lahir <span class="text-red-600">*</span></label>
                                        <input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date') }}" min="{{ now()->subYears(30)->addDay()->toDateString() }}" max="{{ now()->subDay()->toDateString() }}" required class="min-h-12 w-full rounded-xl border {{ $errors->has('birth_date') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" @error('birth_date') aria-invalid="true" aria-describedby="birth_date-error" @enderror>
                                        @error('birth_date')<p id="birth_date-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>

                                    <div>
                                        <label for="gender" class="mb-2 block text-sm font-bold text-slate-800">Jenis kelamin <span class="text-red-600">*</span></label>
                                        <select id="gender" name="gender" required class="min-h-12 w-full rounded-xl border {{ $errors->has('gender') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" @error('gender') aria-invalid="true" aria-describedby="gender-error" @enderror>
                                            <option value="">Pilih jenis kelamin</option>
                                            <option value="male" @selected(old('gender') === 'male')>Laki-laki</option>
                                            <option value="female" @selected(old('gender') === 'female')>Perempuan</option>
                                        </select>
                                        @error('gender')<p id="gender-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>

                                    <div>
                                        <label for="nisn" class="mb-2 block text-sm font-bold text-slate-800">NIS/NISN <span class="text-red-600">*</span></label>
                                        <input id="nisn" name="nisn" value="{{ old('nisn') }}" inputmode="numeric" required maxlength="32" pattern="[0-9]+([.\/\-][0-9]+)*" class="min-h-12 w-full rounded-xl border {{ $errors->has('nisn') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" placeholder="Contoh: 0098765432" @error('nisn') aria-invalid="true" aria-describedby="nisn-error" @else aria-describedby="nisn-hint" @enderror>
                                        @error('nisn')<p id="nisn-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@else<p id="nisn-hint" class="mt-1.5 text-sm text-slate-500">Nomor ini dipakai siswa untuk login.</p>@enderror
                                    </div>

                                    <div>
                                        <label for="origin_school" class="mb-2 block text-sm font-bold text-slate-800">Nama sekolah asal <span class="text-red-600">*</span></label>
                                        <input id="origin_school" name="origin_school" value="{{ old('origin_school') }}" required minlength="3" maxlength="150" class="min-h-12 w-full rounded-xl border {{ $errors->has('origin_school') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" placeholder="Contoh: SDN 01 Tangerang" @error('origin_school') aria-invalid="true" aria-describedby="origin_school-error" @enderror>
                                        @error('origin_school')<p id="origin_school-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label for="address" class="mb-2 block text-sm font-bold text-slate-800">Alamat domisili <span class="font-medium text-slate-500">(opsional)</span></label>
                                        <textarea id="address" name="address" rows="3" maxlength="2000" class="w-full rounded-xl border {{ $errors->has('address') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 py-3 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" placeholder="Alamat tempat tinggal siswa">{{ old('address') }}</textarea>
                                        @error('address')<p id="address-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>
                                </div>
                            </section>

                            <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm" aria-labelledby="guardian-details-heading">
                                <div class="border-b border-slate-100 px-5 py-5 sm:px-8">
                                    <div class="flex items-start gap-4">
                                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#293B91] text-sm font-extrabold text-white">02</span>
                                        <div>
                                            <h2 id="guardian-details-heading" class="text-lg font-extrabold text-slate-900 sm:text-xl">Kontak orang tua atau wali</h2>
                                            <p class="mt-1 text-sm leading-6 text-slate-500">Akademi mengonfirmasi pendaftaran lewat WhatsApp ke nomor wali.</p>
                                        </div>
                                    </div>
                                </div>
                                <div class="grid gap-5 p-5 sm:grid-cols-2 sm:p-8">
                                    <div>
                                        <label for="guardian_name" class="mb-2 block text-sm font-bold text-slate-800">Nama orang tua/wali <span class="text-red-600">*</span></label>
                                        <input id="guardian_name" name="guardian_name" value="{{ old('guardian_name') }}" autocomplete="name" required minlength="3" maxlength="150" class="min-h-12 w-full rounded-xl border {{ $errors->has('guardian_name') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" placeholder="Nama lengkap wali" @error('guardian_name') aria-invalid="true" aria-describedby="guardian_name-error" @enderror>
                                        @error('guardian_name')<p id="guardian_name-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>

                                    <div>
                                        <label for="guardian_relation" class="mb-2 block text-sm font-bold text-slate-800">Hubungan dengan siswa <span class="text-red-600">*</span></label>
                                        <select id="guardian_relation" name="guardian_relation" required class="min-h-12 w-full rounded-xl border {{ $errors->has('guardian_relation') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" @error('guardian_relation') aria-invalid="true" aria-describedby="guardian_relation-error" @enderror>
                                            <option value="">Pilih hubungan</option>
                                            <option value="father" @selected(old('guardian_relation') === 'father')>Ayah</option>
                                            <option value="mother" @selected(old('guardian_relation') === 'mother')>Ibu</option>
                                            <option value="guardian" @selected(old('guardian_relation') === 'guardian')>Wali</option>
                                            <option value="other" @selected(old('guardian_relation') === 'other')>Lainnya</option>
                                        </select>
                                        @error('guardian_relation')<p id="guardian_relation-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>

                                    <div>
                                        <label for="guardian_phone" class="mb-2 block text-sm font-bold text-slate-800">Nomor WhatsApp aktif <span class="text-red-600">*</span></label>
                                        <input id="guardian_phone" name="guardian_phone" type="tel" inputmode="tel" value="{{ old('guardian_phone') }}" autocomplete="tel" required minlength="9" maxlength="20" pattern="[0-9+\s().\-]{9,20}" title="Isi nomor WhatsApp dengan angka, contoh: 081234567890 atau +6281234567890" class="min-h-12 w-full rounded-xl border {{ $errors->has('guardian_phone') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" placeholder="Contoh: 081234567890" @error('guardian_phone') aria-invalid="true" aria-describedby="guardian_phone-error" @enderror>
                                        <p class="mt-1.5 text-xs leading-5 text-slate-500">Konfirmasi pendaftaran akan dikirim oleh pihak {{ $tenant->name }} melalui WhatsApp ke nomor ini. Pastikan nomor aktif.</p>
                                        @error('guardian_phone')<p id="guardian_phone-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>

                                    <div>
                                        <label for="email" class="mb-2 block text-sm font-bold text-slate-800">Email orang tua/wali <span class="font-medium text-slate-500">(opsional)</span></label>
                                        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" maxlength="150" class="min-h-12 w-full rounded-xl border {{ $errors->has('email') ? 'border-red-500' : 'border-slate-300' }} bg-white px-4 text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-[#293B91] focus:ring-4 focus:ring-[#293B91]/10" placeholder="nama@email.com" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                                        <p class="mt-1.5 text-xs leading-5 text-slate-500">Kami menggunakan email ini untuk menghubungi orang tua/wali bila diperlukan.</p>
                                        @error('email')<p id="email-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                    </div>
                                </div>
                                <div class="px-5 pb-5 sm:px-8 sm:pb-8">
                                    <label for="consent" class="flex cursor-pointer items-start gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-4">
                                        <input id="consent" name="consent" type="checkbox" value="1" @checked(old('consent')) required class="mt-1 size-4 shrink-0 rounded border-slate-300 text-[#293B91] focus:ring-[#293B91]">
                                        <span class="text-sm leading-6 text-slate-700">Saya adalah orang tua/wali dan menyetujui data siswa serta kontak yang saya kirim digunakan oleh {{ $tenant->name }} untuk meninjau dan menindaklanjuti pendaftaran ini. <span class="text-red-600">*</span></span>
                                    </label>
                                    @error('consent')<p id="consent-error" class="mt-1.5 text-sm text-red-700">{{ $message }}</p>@enderror
                                </div>
                            </section>

                            <div class="flex flex-col-reverse items-stretch justify-between gap-3 sm:flex-row sm:items-center">
                                <a href="{{ $tenantProfileUrl }}" class="inline-flex min-h-12 items-center justify-center rounded-xl border border-slate-300 bg-white px-5 font-bold text-slate-700 hover:bg-slate-100">Kembali ke profil</a>
                                <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-[#C91D2E] px-7 font-extrabold text-white shadow-lg shadow-red-900/15 transition hover:bg-[#a81524] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C91D2E]">
                                    Kirim pendaftaran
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
                                <p class="text-xs font-bold uppercase tracking-[0.14em] text-slate-500">Akademi tujuan</p>
                                <h2 class="mt-1 font-extrabold text-slate-900">{{ $tenant->name }}</h2>
                            </div>
                        </div>
                        <div class="mt-6 space-y-4 border-t border-slate-100 pt-5 text-sm leading-6 text-slate-600">
                            <p class="flex gap-3"><span class="font-black text-[#293B91]">1.</span><span>Isi data siswa dan kontak wali dengan benar.</span></p>
                            <p class="flex gap-3"><span class="font-black text-[#293B91]">2.</span><span>Admin akademi akan meninjau pendaftaran.</span></p>
                            <p class="flex gap-3"><span class="font-black text-[#293B91]">3.</span><span>Akademi akan mengonfirmasi lewat WhatsApp ke nomor orang tua/wali yang Anda isi pada formulir ini.</span></p>
                        </div>
                    </section>
                </aside>
            </div>
        </section>
    </main>

    <x-marketing.footer />
@endsection
