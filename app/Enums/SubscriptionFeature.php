<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Modules of the SSB dashboard and PWA that a subscription plan can switch on.
 * Profile, users, roles, the wallet and the plan page are always available.
 * Plan cards and the plan checklist list them in this order, so the strongest module of each tier
 * comes first.
 */
enum SubscriptionFeature: string implements HasDescription, HasLabel
{
    case Students = 'students';
    case Personnel = 'personnel';
    case Training = 'training';
    case StudentBilling = 'student_billing';
    case Competition = 'competition';
    case Announcement = 'announcement';
    case Achievement = 'achievement';
    case PublicContent = 'public_content';
    case PersonnelAttendance = 'personnel_attendance';
    case Marketplace = 'marketplace';
    case AdvancedFinance = 'advanced_finance';
    case Health = 'health';

    /**
     * Kept so existing data, routes and hidden screens still resolve, but no longer offered in a plan:
     * SSBs join tournaments LTS runs through Competition and cannot create their own.
     */
    case Tournament = 'tournament';

    /**
     * Modules Platform can put in a plan and that plan cards list.
     *
     * @return list<self>
     */
    public static function offered(): array
    {
        return array_values(array_filter(self::cases(), fn (self $feature): bool => $feature !== self::Tournament));
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Students => 'Siswa dan tim',
            self::Personnel => 'Personel',
            self::Training => 'Latihan',
            self::StudentBilling => 'Tagihan siswa',
            self::Competition => 'Kompetisi LTS',
            self::Announcement => 'Pengumuman',
            self::PersonnelAttendance => 'Absensi personel dan izin',
            self::Achievement => 'Rapor dan prestasi',
            self::AdvancedFinance => 'Keuangan lanjutan',
            self::PublicContent => 'Konten publik',
            self::Marketplace => 'Toko merchandise',
            self::Tournament => 'Turnamen internal',
            self::Health => 'Kesehatan',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Students => 'heroicon-o-user-group',
            self::Personnel => 'heroicon-o-identification',
            self::Training => 'heroicon-o-calendar-days',
            self::StudentBilling => 'heroicon-o-banknotes',
            self::Competition => 'heroicon-o-trophy',
            self::Announcement => 'heroicon-o-megaphone',
            self::PersonnelAttendance => 'heroicon-o-clock',
            self::Achievement => 'heroicon-o-academic-cap',
            self::AdvancedFinance => 'heroicon-o-calculator',
            self::PublicContent => 'heroicon-o-globe-alt',
            self::Marketplace => 'heroicon-o-shopping-bag',
            self::Tournament => 'heroicon-o-flag',
            self::Health => 'heroicon-o-heart',
        };
    }

    /**
     * What the module holds, listed on the plan cards. Name only what an SSB can really open, on the
     * dashboard or in the app.
     *
     * @return list<string>
     */
    public function getPoints(): array
    {
        return match ($this) {
            self::Students => ['Biodata siswa, wali, dan dokumen', 'Kelompok usia dan tim', 'Riwayat perpindahan tim', 'Impor dan ekspor data Excel'],
            self::Personnel => ['Data official dan pelatih', 'Penugasan pelatih per tim', 'Riwayat penugasan pelatih'],
            self::Training => ['Jadwal latihan, bisa dibuat massal', 'Kalender dan periode akademik', 'Absensi siswa dengan scan QR', 'Sesi latihan di aplikasi pelatih'],
            self::StudentBilling => ['Tagihan sekali bayar dan berkala', 'Pembayaran QRIS dari aplikasi siswa', 'Riwayat pembayaran', 'Kuitansi PDF'],
            self::Competition => ['Daftar kompetisi yang dibuka', 'Pendaftaran tim dan pemain', 'Biaya pendaftaran lewat QRIS', 'Riwayat pendaftaran'],
            self::Announcement => ['Pengumuman untuk anggota SSB', 'Tampil di aplikasi siswa dan pelatih'],
            self::PersonnelAttendance => ['Absensi masuk dan pulang official serta pelatih', 'Pengajuan izin siswa', 'Pengajuan izin official dan pelatih', 'Persetujuan izin'],
            self::Achievement => ['Rapor perkembangan siswa', 'Daftar dan jenis prestasi', 'Aturan kenaikan tim tahunan', 'Unduh rapor di aplikasi siswa'],
            self::AdvancedFinance => ['Program beasiswa', 'Daftar penerima beasiswa', 'Ekspor data penerima'],
            self::PublicContent => ['Profil SSB di website publik', 'Galeri foto', 'Banner beranda'],
            self::Marketplace => ['Produk dan kategori', 'Riwayat pesanan', 'QRIS toko sendiri'],
            self::Tournament => ['Info turnamen di aplikasi pelatih dan siswa', 'Daftar tim peserta', 'Jadwal pertandingan'],
            self::Health => ['Riwayat cedera siswa', 'Persetujuan laporan cedera oleh pelatih', 'Info cedera di aplikasi siswa'],
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Students => 'Data siswa, kelompok usia, dan tim',
            self::Personnel => 'Data official dan pelatih',
            self::Training => 'Jadwal, sesi, periode, kalender, dan absensi siswa',
            self::StudentBilling => 'Jenis tagihan, tagihan, dan pembayaran',
            self::Competition => 'Kompetisi tersedia, pendaftaran, dan tim kompetisi',
            self::Announcement => 'Pengumuman dan notifikasi',
            self::PersonnelAttendance => 'Absensi official dan pelatih serta izin siswa dan personel',
            self::Achievement => 'Rapor, prestasi, dan kenaikan tahunan',
            self::AdvancedFinance => 'Aturan tagihan, override, dan beasiswa',
            self::PublicContent => 'Profil publik, galeri, dan banner',
            self::Marketplace => 'Produk, pesanan, dan QRIS marketplace',
            self::Tournament => 'Turnamen dan pertandingan internal',
            self::Health => 'Cedera, mitra kesehatan, dan rujukan',
        };
    }
}
