<?php

namespace App\Support;

use Filament\Support\Icons\Heroicon;

class LtsPermissionPresenter
{
    /** @var array<string, array{title: string, description: string, icon: Heroicon}> */
    private const GROUPS = [
        'Dashboard' => ['title' => 'Dashboard', 'description' => 'Halaman ringkasan LTS.', 'icon' => Heroicon::OutlinedHome],
        'Clubs & Players' => ['title' => 'Klub & Pemain', 'description' => 'Data klub dan pemain.', 'icon' => Heroicon::OutlinedUserGroup],
        'Competitions' => ['title' => 'Kompetisi', 'description' => 'Kompetisi, kelompok usia, pendaftaran tim, dan roster.', 'icon' => Heroicon::OutlinedTrophy],
        'Matches & Statistics' => ['title' => 'Pertandingan & Statistik', 'description' => 'Jadwal, kejadian, hasil resmi, dan statistik.', 'icon' => Heroicon::OutlinedClipboardDocumentCheck],
        'Regions & Venues' => ['title' => 'Wilayah & Venue', 'description' => 'Wilayah LTS, zona, dan lokasi pertandingan.', 'icon' => Heroicon::OutlinedMapPin],
        'CMS' => ['title' => 'CMS', 'description' => 'Berita, halaman, banner, dan mitra ekosistem.', 'icon' => Heroicon::OutlinedMegaphone],
        'Competition Finance' => ['title' => 'Keuangan Kompetisi', 'description' => 'Pendaftaran, tagihan, dan pengeluaran kompetisi.', 'icon' => Heroicon::OutlinedBanknotes],
        'Users & Access' => ['title' => 'Pengguna & Akses', 'description' => 'Pengguna LTS dan peran akses.', 'icon' => Heroicon::OutlinedKey],
        'SSB Applications' => ['title' => 'Pengajuan SSB', 'description' => 'Peninjauan pengajuan SSB baru.', 'icon' => Heroicon::OutlinedClipboardDocumentList],
    ];

    /** @var array<string, string> */
    private const LABELS = [
        'dashboard.view' => 'Lihat dashboard',
        'clubs.view' => 'Lihat klub',
        'clubs.manage' => 'Kelola klub',
        'players.view' => 'Lihat pemain',
        'players.manage' => 'Kelola pemain',
        'players.verify' => 'Verifikasi pemain',
        'competitions.view' => 'Lihat kompetisi',
        'competitions.manage' => 'Kelola kompetisi',
        'age-groups.view' => 'Lihat kelompok usia',
        'age-groups.manage' => 'Kelola kelompok usia',
        'entries.view' => 'Lihat pendaftaran tim',
        'entries.manage' => 'Kelola pendaftaran tim',
        'rosters.view' => 'Lihat roster',
        'rosters.manage' => 'Kelola roster',
        'rosters.verify' => 'Verifikasi roster',
        'matches.view' => 'Lihat pertandingan',
        'matches.manage' => 'Kelola pertandingan',
        'match-events.manage' => 'Catat kejadian pertandingan',
        'results.manage' => 'Kelola hasil resmi',
        'statistics.view' => 'Lihat statistik dan klasemen',
        'statistics.rebuild' => 'Bangun ulang statistik',
        'regions.view' => 'Lihat wilayah dan zona',
        'regions.manage' => 'Kelola wilayah dan zona',
        'venues.view' => 'Lihat venue',
        'venues.manage' => 'Kelola venue',
        'cms.view' => 'Lihat CMS',
        'cms.news.manage' => 'Kelola berita',
        'cms.pages.manage' => 'Kelola halaman',
        'cms.banners.manage' => 'Kelola banner',
        'cms.ecosystem-partners.manage' => 'Kelola mitra ekosistem',
        'cms.featured-ssbs.manage' => 'Kelola SSB pilihan landing',
        'competition-finance.view' => 'Lihat keuangan kompetisi',
        'competition-finance.manage' => 'Kelola keuangan kompetisi',
        'lts-users.view' => 'Lihat pengguna LTS',
        'lts-users.manage' => 'Kelola pengguna LTS',
        'lts-roles.view' => 'Lihat peran LTS',
        'lts-roles.manage' => 'Kelola peran LTS',
        'tenant-applications.view' => 'Lihat pengajuan SSB',
        'tenant-applications.manage' => 'Tinjau pengajuan SSB',
    ];

    public static function groupTitle(string $group): string
    {
        return self::GROUPS[$group]['title'] ?? $group;
    }

    public static function groupDescription(string $group): ?string
    {
        return self::GROUPS[$group]['description'] ?? null;
    }

    public static function groupIcon(string $group): Heroicon
    {
        return self::GROUPS[$group]['icon'] ?? Heroicon::OutlinedShieldCheck;
    }

    public static function label(string $key, string $fallback): string
    {
        return self::LABELS[$key] ?? $fallback;
    }

    public static function description(string $key): ?string
    {
        return match (true) {
            str_ends_with($key, '.view') => 'Dapat membuka dan melihat data.',
            str_ends_with($key, '.manage') => 'Dapat mengubah data dan menjalankan tindakan.',
            str_ends_with($key, '.verify') => 'Dapat memeriksa dan memverifikasi data.',
            default => null,
        };
    }

    public static function isManagement(string $key): bool
    {
        return ! str_ends_with($key, '.view');
    }

    public static function position(string $key): int
    {
        $index = array_search($key, array_column(LtsPermissionCatalog::permissions(), 'key'), true);

        return $index === false ? PHP_INT_MAX : $index;
    }
}
