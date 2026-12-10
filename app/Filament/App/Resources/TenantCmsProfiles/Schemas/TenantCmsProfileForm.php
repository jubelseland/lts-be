<?php

namespace App\Filament\App\Resources\TenantCmsProfiles\Schemas;

use App\Models\TenantCmsProfile;
use App\Support\DocumentStorage;
use App\Support\ImageStorage;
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
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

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
                    Tab::make('Tentang akademi')
                        ->icon(Heroicon::OutlinedBuildingOffice2)
                        ->schema([
                            Section::make('Visi dan misi')
                                ->description('Tampil di bagian Tentang Akademi pada halaman publik.')
                                ->schema([
                                    Textarea::make('vision')->label('Visi akademi')->rows(3)->maxLength(2000)->live(onBlur: true)->columnSpanFull(),
                                    Repeater::make('missions')->label('Misi pembinaan')->schema([
                                        TextInput::make('text')->label('Misi')->required()->maxLength(500)->live(onBlur: true),
                                    ])->defaultItems(0)->addActionLabel('Tambah misi')->reorderable()->collapsible()->live()->columnSpanFull(),
                                ])->columns(1)->columnSpanFull(),
                            Section::make('Kurikulum dan fasilitas')
                                ->schema([
                                    TextInput::make('curriculum')->label('Nama kurikulum')->maxLength(255)->live(onBlur: true)->columnSpanFull(),
                                    Textarea::make('curriculum_description')->label('Penjelasan kurikulum')->rows(3)->maxLength(2000)->live(onBlur: true)->columnSpanFull(),
                                    Repeater::make('facilities')->label('Fasilitas utama')->schema([
                                        TextInput::make('name')->label('Nama fasilitas')->required()->maxLength(180)->live(onBlur: true),
                                        Textarea::make('desc')->label('Keterangan')->rows(2)->maxLength(500)->live(onBlur: true),
                                    ])->columns(2)->defaultItems(0)->addActionLabel('Tambah fasilitas')->reorderable()->collapsible()->live()->columnSpanFull(),
                                ])->columns(2)->columnSpanFull(),
                        ]),
                    Tab::make('Pendaftaran')
                        ->icon(Heroicon::OutlinedCalendarDays)
                        ->schema([
                            Section::make('Informasi penerimaan siswa')
                                ->description('Toggle membuka atau menutup formulir pendaftaran. Batas tanggal menutup formulir otomatis setelah tanggal lewat. Pendaftar melalui landing page memakai kuota yang ditetapkan.')
                                ->schema([
                                    Toggle::make('registration_open')->label('Pendaftaran sedang dibuka')->default(false)->live(),
                                    TextInput::make('registration_label')->label('Label pendaftaran')->placeholder('Contoh: Pendaftaran Gelombang 2')->maxLength(120)->live(onBlur: true),
                                    TextInput::make('registration_quota')->label('Kuota siswa')->numeric()->minValue(1)->maxValue(100000)->live(onBlur: true)->helperText('Jumlah slot awal. Setiap pendaftar dari landing page mengurangi sisa kuota.'),
                                    DatePicker::make('registration_deadline')->label('Batas pendaftaran')->native(false)->live(),
                                    TextInput::make('registration_age_groups')->label('Kelompok usia')->placeholder('Contoh: U-6 sampai U-15')->maxLength(180)->live(onBlur: true)->columnSpanFull(),
                                    Textarea::make('registration_note')->label('Catatan pendaftaran')->rows(3)->maxLength(1000)->live(onBlur: true)->columnSpanFull(),
                                    TextInput::make('registration_cta_title')->label('Judul ajakan pendaftaran')->maxLength(180)->live(onBlur: true)->columnSpanFull(),
                                    Textarea::make('registration_cta_description')->label('Deskripsi ajakan pendaftaran')->rows(3)->maxLength(1000)->live(onBlur: true)->columnSpanFull(),
                                ])->columns(2)->columnSpanFull(),
                            Section::make('Informasi trial')
                                ->description('Informasi trial tampil pada kartu SSB di landing page. Pengaturan ini tidak membuat formulir trial terpisah.')
                                ->schema([
                                    Toggle::make('trial_enabled')
                                        ->label('Trial tersedia')
                                        ->default(false)
                                        ->live(),
                                    TextInput::make('trial_duration_days')
                                        ->label('Lama trial (hari)')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(1)
                                        ->maxValue(90)
                                        ->visible(fn (Get $get): bool => (bool) $get('trial_enabled'))
                                        ->live(onBlur: true)
                                        ->helperText('Contoh: isi 7 untuk menampilkan trial selama 7 hari.'),
                                ])
                                ->columns(2)
                                ->columnSpanFull(),
                        ]),
                    Tab::make('Biaya akademi')
                        ->icon(Heroicon::OutlinedBanknotes)
                        ->schema([
                            Section::make('Biaya yang ditampilkan ke publik')
                                ->description('Informasi biaya ini dikelola terpisah dari jenis tagihan, tagihan siswa, dan transaksi pembayaran di modul Keuangan.')
                                ->schema([
                                    TextInput::make('registration_fee')->label('Uang pangkal / registrasi (rupiah)')->numeric()->minValue(0)->prefix('Rp')->live(onBlur: true),
                                    TextInput::make('registration_fee_title')->label('Judul biaya awal')->maxLength(180)->live(onBlur: true),
                                    Textarea::make('registration_fee_description')->label('Deskripsi biaya awal')->rows(2)->maxLength(500)->live(onBlur: true)->columnSpanFull(),
                                    TextInput::make('registration_fee_period')->label('Periode biaya awal')->placeholder('Contoh: Dibayar satu kali saat pendaftaran')->maxLength(120)->live(onBlur: true),
                                    Repeater::make('registration_includes')->label('Yang termasuk biaya awal')->schema([
                                        TextInput::make('text')->label('Keterangan')->required()->maxLength(300)->live(onBlur: true),
                                    ])->defaultItems(0)->addActionLabel('Tambah keterangan')->reorderable()->collapsible()->live()->columnSpanFull(),
                                    TextInput::make('monthly_tuition')->label('Iuran bulanan / SPP (rupiah)')->numeric()->minValue(0)->prefix('Rp')->live(onBlur: true),
                                    TextInput::make('monthly_tuition_title')->label('Judul iuran bulanan')->maxLength(180)->live(onBlur: true),
                                    Textarea::make('monthly_tuition_description')->label('Deskripsi iuran bulanan')->rows(2)->maxLength(500)->live(onBlur: true)->columnSpanFull(),
                                    TextInput::make('tuition_period')->label('Periode iuran')->placeholder('Contoh: Per bulan, jatuh tempo tanggal 10')->maxLength(120)->live(onBlur: true),
                                    Repeater::make('tuition_includes')->label('Yang termasuk iuran bulanan')->schema([
                                        TextInput::make('text')->label('Keterangan')->required()->maxLength(300)->live(onBlur: true),
                                    ])->defaultItems(0)->addActionLabel('Tambah keterangan')->reorderable()->collapsible()->live()->columnSpanFull(),
                                    Repeater::make('payment_methods')->label('Metode pembayaran yang diinformasikan')->schema([
                                        TextInput::make('text')->label('Keterangan')->required()->maxLength(180)->live(onBlur: true),
                                    ])->defaultItems(0)->addActionLabel('Tambah metode')->reorderable()->collapsible()->live()->columnSpanFull(),
                                ])->columns(2)->columnSpanFull(),
                        ]),
                    Tab::make('Foto dan dokumen')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->schema([
                            Section::make('Foto lokasi latihan')
                                ->description('Gambar diunggah ke S3 dan otomatis dikonversi ke WebP.')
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
                                        ->helperText(ImageStorage::uploadHelperText() . ' Preview gambar dapat dilihat setelah unggah selesai.'),
                                ])->columnSpanFull(),
                            Section::make('Dokumen pendaftaran')
                                ->description('Brosur, formulir, panduan, atau dokumen lain yang boleh diunduh publik.')
                                ->schema([
                                    Repeater::make('documents')->label('Dokumen')->schema([
                                        TextInput::make('title')->label('Nama dokumen')->required()->maxLength(180)->live(onBlur: true),
                                        Textarea::make('description')->label('Keterangan')->rows(2)->maxLength(500)->live(onBlur: true),
                                        FileUpload::make('file_path')
                                            ->label('Berkas')
                                            ->disk('s3')
                                            ->visibility('private')
                                            ->previewable(false)
                                            ->acceptedFileTypes(DocumentStorage::acceptedMimeTypes())
                                            ->maxSize(DocumentStorage::MAX_SIZE_KB)
                                            ->saveUploadedFileUsing(fn (TemporaryUploadedFile $file): string => DocumentStorage::store($file, TenantCmsProfile::DOCUMENT_DIRECTORY . '/' . auth()->user()->tenant_id))
                                            ->dehydrateStateUsing(fn (mixed $state): mixed => is_string($state) ? tap($state, fn (string $path) => DocumentStorage::assertManagedPath($path, TenantCmsProfile::DOCUMENT_DIRECTORY . '/' . auth()->user()->tenant_id)) : $state)
                                            ->helperText(DocumentStorage::uploadHelperText())
                                            ->columnSpanFull(),
                                    ])->columns(2)->defaultItems(0)->addActionLabel('Tambah dokumen')->reorderable()->collapsible()->live()->columnSpanFull(),
                                ])->columnSpanFull(),
                        ]),
                ]),
        ]);
    }
}
