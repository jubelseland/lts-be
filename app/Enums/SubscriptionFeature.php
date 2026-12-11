<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Modules of the SSB dashboard and PWA that a subscription plan can switch on.
 * Profile, users, roles, the wallet and the plan page are always available.
 */
enum SubscriptionFeature: string implements HasDescription, HasLabel
{
    case Students = 'students';
    case Personnel = 'personnel';
    case Training = 'training';
    case StudentBilling = 'student_billing';
    case Competition = 'competition';
    case Announcement = 'announcement';
    case PersonnelAttendance = 'personnel_attendance';
    case Achievement = 'achievement';
    case AdvancedFinance = 'advanced_finance';
    case PublicContent = 'public_content';
    case Marketplace = 'marketplace';
    case Tournament = 'tournament';
    case Health = 'health';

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
