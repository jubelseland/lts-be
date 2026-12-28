<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Schemas;

use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Services\PublicStudentRegistrationQuota;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
use App\Support\RupiahFormatter;
use App\Support\TenantTimezone;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Support\RawJs;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Tabs and sections follow the order of the public SSB page, so admins fill it the way visitors read it. */
class TenantCmsProfileForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('Konten profil SSB')
                ->contained(false)
                ->columnSpanFull()
                ->persistTabInQueryString('profil-ssb')
                ->tabs([
                    Tab::make('1. Tentang akademi')
                        ->icon(Heroicon::OutlinedBuildingOffice2)
                        ->schema(self::aboutSections()),
                    Tab::make('2. Pendaftaran')
                        ->icon(Heroicon::OutlinedCalendarDays)
                        ->schema(self::registrationSections()),
                    Tab::make('3. Biaya akademi')
                        ->icon(Heroicon::OutlinedBanknotes)
                        ->schema(self::feeSections()),
                    Tab::make('4. Dokumen')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->schema(self::documentSections()),
                ]),
        ]);
    }

    /** @return array<int, Section> */
    private static function aboutSections(): array
    {
        return [
            Section::make('Foto utama')
                ->description('Foto pertama yang dilihat pengunjung: tampil di bagian atas halaman dan di lokasi latihan.')
                ->schema([
                    FileUpload::make('homebase_image_path')
                        ->label('Foto homebase / lapangan')
                        ->image()
                        ->disk('s3')
                        ->visibility('public')
                        ->previewable(false)
                        ->acceptedFileTypes(ImageStorage::acceptedMimeTypes())
                        ->maxSize(ImageStorage::MAX_SIZE_KB)
                        ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => ImageStorage::store($file, TenantCmsProfile::imageDirectory((string) auth()->user()->tenant_id)))
                        ->dehydrateStateUsing(fn (mixed $state): mixed => ImageStorage::guardPath($state, TenantCmsProfile::imageDirectory((string) auth()->user()->tenant_id)))
                        ->helperText('Disarankan foto mendatar. ' . ImageStorage::uploadHelperText()),
                ])
                ->columnSpanFull(),
            Section::make('Visi dan misi')
                ->schema([
                    Textarea::make('vision')
                        ->label('Visi akademi')
                        ->placeholder('Contoh: Membina pesepak bola muda yang berkarakter dan berprestasi.')
                        ->rows(3)
                        ->maxLength(2000)
                        ->live(onBlur: true)
                        ->columnSpanFull(),
                    self::textList('missions', 'Misi pembinaan', 'Misi', 'Tambah misi', 500, 10),
                ])
                ->columnSpanFull(),
            Section::make('Kurikulum')
                ->schema([
                    TextInput::make('curriculum')
                        ->label('Nama kurikulum')
                        ->placeholder('Contoh: Kurikulum Pembinaan Usia Dini')
                        ->maxLength(255)
                        ->required(fn (Get $get): bool => filled($get('curriculum_description')))
                        ->validationMessages(['required' => 'Isi nama kurikulum agar penjelasannya tampil.'])
                        ->live(onBlur: true),
                    Textarea::make('curriculum_description')
                        ->label('Penjelasan kurikulum')
                        ->rows(3)
                        ->maxLength(2000)
                        ->live(onBlur: true),
                ])
                ->columnSpanFull(),
            Section::make('Fasilitas')
                ->schema([
                    Repeater::make('facilities')
                        ->label('Fasilitas utama')
                        ->schema([
                            TextInput::make('name')->label('Nama fasilitas')->required()->maxLength(180)->live(onBlur: true),
                            Textarea::make('desc')->label('Keterangan')->rows(2)->maxLength(500)->live(onBlur: true),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->maxItems(12)
                        ->addActionLabel('Tambah fasilitas')
                        ->reorderable()
                        ->collapsible()
                        ->live()
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
        ];
    }

    /** @return array<int, Section> */
    private static function registrationSections(): array
    {
        return [
            Section::make('Buka atau tutup pendaftaran')
                ->description('Formulir pendaftaran hanya muncul bila profil sudah diterbitkan, tombol ini aktif, batas tanggal belum lewat, dan kuota masih ada.')
                ->schema([
                    Toggle::make('registration_open')->label('Pendaftaran sedang dibuka')->default(false)->live(),
                    TextInput::make('registration_label')
                        ->label('Label pendaftaran')
                        ->placeholder('Contoh: Pendaftaran Gelombang 2')
                        ->helperText('Judul status saat pendaftaran dibuka. Jika kosong: "Pendaftaran Dibuka".')
                        ->maxLength(120)
                        ->live(onBlur: true),
                    TextInput::make('registration_quota')
                        ->label('Kuota siswa')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(TenantCmsProfile::MAX_REGISTRATION_QUOTA)
                        ->helperText(fn (): string => 'Kosongkan bila tanpa batas. Pendaftar dari landing page saat ini: ' . self::applicantCount() . ' siswa.')
                        ->live(onBlur: true),
                    DatePicker::make('registration_deadline')
                        ->label('Batas pendaftaran')
                        ->native(false)
                        ->minDate(fn (Get $get): ?string => $get('registration_open') ? self::today() : null)
                        ->helperText('Kosongkan bila tanpa batas waktu.')
                        ->validationMessages(['after_or_equal' => 'Batas pendaftaran sudah lewat. Pilih hari ini atau setelahnya, atau matikan pendaftaran.'])
                        ->live(),
                    TextInput::make('registration_age_groups')
                        ->label('Kelompok usia')
                        ->placeholder('Contoh: U-6 sampai U-15')
                        ->helperText('Jika kosong, diambil dari tim yang memiliki siswa aktif.')
                        ->maxLength(180)
                        ->live(onBlur: true)
                        ->columnSpanFull(),
                    Textarea::make('registration_note')
                        ->label('Catatan pendaftaran')
                        ->placeholder('Contoh: Bawa fotokopi akta kelahiran saat latihan pertama.')
                        ->rows(3)
                        ->maxLength(1000)
                        ->live(onBlur: true)
                        ->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('Trial')
                ->description('Label trial tampil pada kartu SSB di landing page, hanya selama pendaftaran dibuka.')
                ->schema([
                    Toggle::make('trial_enabled')->label('Trial tersedia')->default(false)->live(),
                    TextInput::make('trial_duration_days')
                        ->label('Lama trial (hari)')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(TenantCmsProfile::MAX_TRIAL_DAYS)
                        ->required(fn (Get $get): bool => (bool) $get('trial_enabled'))
                        ->validationMessages(['required' => 'Isi lama trial, atau matikan trial.'])
                        ->visible(fn (Get $get): bool => (bool) $get('trial_enabled'))
                        ->live(onBlur: true),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('Ajakan di akhir halaman')
                ->description('Opsional. Jika kosong, halaman publik memakai kalimat bawaan.')
                ->schema([
                    TextInput::make('registration_cta_title')->label('Judul ajakan')->maxLength(180)->live(onBlur: true),
                    Textarea::make('registration_cta_description')->label('Deskripsi ajakan')->rows(3)->maxLength(1000)->live(onBlur: true),
                ])
                ->collapsible()
                ->columnSpanFull(),
        ];
    }

    /** @return array<int, Section> */
    private static function feeSections(): array
    {
        return [
            Section::make('Biaya pendaftaran')
                ->description('Dibayar di awal. Informasi publik ini terpisah dari tagihan di modul Keuangan.')
                ->schema([
                    TextInput::make('registration_fee_title')->label('Nama biaya')->placeholder('Uang Pangkal & Registrasi')->maxLength(180)->live(onBlur: true),
                    self::rupiahInput('registration_fee', 'Nominal'),
                    TextInput::make('registration_fee_period')->label('Kapan dibayar')->placeholder('Contoh: Satu kali saat pendaftaran')->maxLength(120)->live(onBlur: true),
                    Textarea::make('registration_fee_description')->label('Penjelasan')->rows(2)->maxLength(500)->live(onBlur: true)->columnSpanFull(),
                    self::textList('registration_includes', 'Yang didapat dari biaya ini', 'Keterangan', 'Tambah keterangan', 300, 15),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('Iuran bulanan')
                ->schema([
                    TextInput::make('monthly_tuition_title')->label('Nama iuran')->placeholder('Iuran SPP Bulanan')->maxLength(180)->live(onBlur: true),
                    self::rupiahInput('monthly_tuition', 'Nominal per bulan'),
                    TextInput::make('tuition_period')->label('Periode pembayaran')->placeholder('Contoh: Per bulan, jatuh tempo tanggal 10')->maxLength(120)->live(onBlur: true),
                    Textarea::make('monthly_tuition_description')->label('Penjelasan')->rows(2)->maxLength(500)->live(onBlur: true)->columnSpanFull(),
                    self::textList('tuition_includes', 'Yang didapat dari iuran ini', 'Keterangan', 'Tambah keterangan', 300, 15),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('Cara pembayaran')
                ->schema([
                    self::textList('payment_methods', 'Metode pembayaran yang diinformasikan', 'Metode', 'Tambah metode', 180, 10),
                ])
                ->columnSpanFull(),
        ];
    }

    /** @return array<int, Section> */
    private static function documentSections(): array
    {
        $directory = fn (): string => TenantCmsProfile::DOCUMENT_DIRECTORY . '/' . auth()->user()->tenant_id;

        return [
            Section::make('Dokumen yang bisa diunduh')
                ->description('Brosur, formulir, atau panduan. Semua berkas di sini dapat diunduh publik.')
                ->schema([
                    Repeater::make('documents')
                        ->label('Dokumen')
                        ->schema([
                            TextInput::make('title')->label('Nama dokumen')->placeholder('Contoh: Brosur Akademi 2027')->required()->maxLength(180)->live(onBlur: true),
                            Textarea::make('description')->label('Keterangan')->rows(2)->maxLength(500)->live(onBlur: true),
                            FileUpload::make('file_path')
                                ->label('Berkas')
                                ->required()
                                ->disk('s3')
                                ->visibility('private')
                                ->previewable(false)
                                ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                                ->maxSize(DocumentStorage::MAX_SIZE_KB)
                                ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, $directory()))
                                ->dehydrateStateUsing(fn (mixed $state): mixed => is_string($state) ? tap($state, fn (string $path) => DocumentStorage::assertManagedPath($path, $directory())) : $state)
                                ->helperText(DocumentStorage::uploadHelperText())
                                ->validationMessages(['required' => 'Unggah berkasnya, atau hapus baris dokumen ini.'])
                                ->columnSpanFull(),
                        ])
                        ->columns(2)
                        ->defaultItems(0)
                        ->maxItems(10)
                        ->addActionLabel('Tambah dokumen')
                        ->reorderable()
                        ->collapsible()
                        ->live()
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
        ];
    }

    private static function textList(string $name, string $label, string $itemLabel, string $addLabel, int $maxLength, int $maxItems): Repeater
    {
        return Repeater::make($name)
            ->label($label)
            ->schema([
                TextInput::make('text')->label($itemLabel)->required()->maxLength($maxLength)->live(onBlur: true),
            ])
            ->defaultItems(0)
            ->maxItems($maxItems)
            ->addActionLabel($addLabel)
            ->reorderable()
            ->collapsible()
            ->live()
            ->columnSpanFull();
    }

    private static function rupiahInput(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->prefix('Rp')
            ->placeholder('Contoh: 400.000')
            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
            ->stripCharacters('.')
            ->numeric()
            ->integer()
            ->minValue(0)
            ->maxValue(TenantCmsProfile::MAX_FEE)
            ->validationMessages([
                'max' => "{$label} maksimal " . RupiahFormatter::format(TenantCmsProfile::MAX_FEE) . '.',
            ])
            ->helperText('Titik ribuan muncul otomatis. Jika kosong tampil "Hubungi akademi".')
            ->live(onBlur: true);
    }

    private static function tenant(): ?Tenant
    {
        return auth()->user()?->tenant;
    }

    private static function today(): string
    {
        return TenantTimezone::todayForTenant(self::tenant())->toDateString();
    }

    private static function applicantCount(): int
    {
        $tenant = self::tenant();

        return $tenant === null ? 0 : app(PublicStudentRegistrationQuota::class)->summarize($tenant)['applicants'];
    }
}
