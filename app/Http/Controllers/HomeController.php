<?php

namespace App\Http\Controllers;

use App\Contracts\AdministrativeRegionProvider;
use App\Enums\CmsPublicationStatus;
use App\Models\Banner;
use App\Models\EcosystemPartner;
use App\Models\FeaturedSsb;
use App\Models\NewsArticle;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TenantCmsProfile;
use App\Models\User;
use App\Services\TenantReviewService;
use App\Services\TenantSsbPageData;
use App\Support\TenantInitials;
use App\Support\TenantLogoStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HomeController extends Controller
{
    /**
     * Display the landing page with football images for the Image Stream Hero.
     */
    public function index(AdministrativeRegionProvider $regions): View
    {
        $images = [
            [
                'src' => asset('images/lts/as-1.webp'),
                'alt' => 'Sesi latihan sepak bola',
            ],
            [
                'src' => asset('images/lts/as-2.webp'),
                'alt' => 'Aktivitas pemain muda di lapangan',
            ],
            [
                'src' => asset('images/lts/as-3.webp'),
                'alt' => 'Fasilitas dan latihan SSB',
            ],
            [
                'src' => asset('images/lts/champion.webp'),
                'alt' => 'Prestasi tim sepak bola',
            ],
            [
                'src' => asset('images/lts/final.webp'),
                'alt' => 'Laga kompetisi sepak bola',
            ],
            [
                'src' => asset('images/lts/afc-u20.webp'),
                'alt' => 'Kompetisi turnamen bergengsi',
            ],
            [
                'src' => asset('images/lts/champion-1.webp'),
                'alt' => 'Selebrasi juara turnamen',
            ],
        ];

        ['studentCount' => $studentCount, 'academyCount' => $academyCount] = $this->landingCounts();

        $defaultCities = [
            'Jakarta Selatan',
            'Tangerang Selatan',
            'Jakarta Timur',
            'Kota Banjarmasin',
            'Kota Bandung',
            'Kota Surabaya',
            'Kota Depok',
            'Kota Tangerang',
            'Kota Bogor',
            'Kota Bekasi',
        ];

        $defaultSsbList = [
            [
                'id' => '1',
                'slug' => 'bina-banua',
                'external_url' => 'https://binnabanuafc.com/',
                'name' => 'Bina Banua FC',
                'regency_code' => '31.74',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'homebase' => 'Lapangan Blok S Jakarta Selatan',
                'ku' => 'U-8 s/d U-16',
                'head_coach' => 'Lisensi B AFC',
                'active_students' => '145 Siswa Aktif',
                'rating' => '4.9',
                'reviews_count' => '142 ulasan',
                'registration_available' => false,
                'trial_enabled' => false,
                'trial_duration_days' => null,
                'badge' => 'TERSEDIA',
                'updated_at' => 'Diperbarui 5 mnt lalu',
                'tagline' => 'Lebih dari Sekadar Pertandingan',
                'description' => 'Program pembinaan usia dini terpadu di Jakarta Selatan dengan monitoring kehadiran, kurikulum AFC berjenjang, dan pelaporan rapor digital berkala.',
                'features' => ['Rapor Digital', 'Pelatih Lisensi AFC', 'Jadwal Rutin'],
                'image' => asset('images/landing/sec3.webp'),
                'logo' => asset('images/landing/bb-logo.webp'),
                'verified' => true,
            ],
            [
                'id' => '2',
                'slug' => 'young-tigers',
                'name' => 'Young Tigers Football Club',
                'regency_code' => '36.74',
                'city' => 'Tangerang Selatan',
                'province' => 'Banten',
                'homebase' => 'Sport Center BSD City',
                'ku' => 'U-6 s/d U-15',
                'head_coach' => 'Lisensi C AFC',
                'active_students' => '165 Siswa Aktif',
                'rating' => '4.7',
                'reviews_count' => '75 ulasan',
                'registration_available' => false,
                'trial_enabled' => false,
                'trial_duration_days' => null,
                'badge' => 'TERSEDIA',
                'updated_at' => 'Diperbarui 5 mnt lalu',
                'tagline' => 'Young Tigers BSD',
                'description' => 'Akademi pembinaan sepak bola modern di Tangerang Selatan dengan kurikulum terpadu usia dini.',
                'features' => ['Rapor Berkala', 'Pelatih Khusus Kiper', 'SPP QRIS'],
                'image' => asset('images/landing/sec5.jpeg'),
                'logo' => asset('images/landing/fcb.webp'),
                'verified' => true,
            ],
            [
                'id' => '3',
                'slug' => 'bina-taruna',
                'name' => 'Bina Taruna Football Academy',
                'regency_code' => '31.75',
                'city' => 'Jakarta Timur',
                'province' => 'DKI Jakarta',
                'homebase' => 'Stadion Bea Cukai Rawamangun',
                'ku' => 'U-8 s/d U-18',
                'head_coach' => 'Lisensi B AFC',
                'active_students' => '290 Siswa Aktif',
                'rating' => '4.8',
                'reviews_count' => '130 ulasan',
                'registration_available' => false,
                'trial_enabled' => false,
                'trial_duration_days' => null,
                'badge' => 'TERSEDIA',
                'updated_at' => 'Diperbarui 5 mnt lalu',
                'tagline' => 'Tradisi Juara Jakarta Timur',
                'description' => 'Sekolah sepak bola legendaris di Jakarta Timur yang konsisten mencetak pemain berprestasi tingkat nasional.',
                'features' => ['Rapor Digital', 'Piala Menpora', 'Uji Tanding Rutin'],
                'image' => asset('images/landing/sec7.jpeg'),
                'logo' => asset('images/landing/pssi.png'),
                'verified' => true,
            ],
        ];

        $ssbList = $this->markFeatured($defaultSsbList, []);
        $cities = array_map(
            static fn (string $name): array => ['code' => '', 'name' => $name],
            $defaultCities,
        );

        try {
            $wilayahCities = $regions->allRegencies();

            if ($wilayahCities !== []) {
                $cities = $wilayahCities;
            }
        } catch (Throwable) {
            // fallback gracefully to default city list when wilayah table is unavailable
        }

        try {
            $databaseSsbList = Cache::remember('landing:database-ssb-list:v1', 60, fn (): array => $this->databaseSsbList());

            if ($databaseSsbList !== []) {
                $featuredTenantIds = FeaturedSsb::landingTenantIds();
                $ssbList = $featuredTenantIds === []
                    ? $this->markFeatured($this->withBinaBanuaFirst($databaseSsbList, $defaultSsbList[0]), [])
                    : $this->markFeatured($databaseSsbList, $featuredTenantIds);
            }
        } catch (Throwable) {
        }

        $ssbLimit = FeaturedSsb::LANDING_LIMIT;

        $banners = Banner::query()
            ->visible()
            ->whereHas('media', fn (Builder $query): Builder => $query->where('collection_name', 'image'))
            ->with('media')
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->limit(5)
            ->get();

        $newsArticles = NewsArticle::query()
            ->published()
            ->with(['category', 'media'])
            ->orderByDesc('published_at')
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();

        $ecosystemPartners = EcosystemPartner::query()
            ->visible()
            ->whereHas('media', fn (Builder $query): Builder => $query->where('collection_name', 'logo'))
            ->with('media')
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->get();

        return view('landing', compact('images', 'studentCount', 'academyCount', 'ssbList', 'ssbLimit', 'cities', 'banners', 'newsArticles', 'ecosystemPartners'));
    }

    /**
     * Display the detailed profile page for a specific football academy (SSB).
     */
    public function showSsb(TenantReviewService $reviewService, string $slug): View
    {
        $normalizedSlug = strtolower(trim($slug));

        $database = [
            'young-tigers' => [
                'slug' => 'young-tigers',
                'name' => 'Young Tigers Football Club',
                'short_name' => 'Young Tigers FC',
                'tagline' => 'Membentuk Karakter Juara Sejak Usia Dini',
                'badge' => 'TERSEDIA',
                'verified' => true,
                'city' => 'Tangerang Selatan',
                'province' => 'Banten',
                'full_address' => 'Sport Center BSD City, Jl. Lengkong Gudang Timur No. 1, Serpong, Tangerang Selatan, Banten 15310',
                'rating' => '4.7',
                'reviews_count' => '75 ulasan',
                'active_students' => '165 Siswa Aktif',
                'hero_stadium_image' => asset('images/lts/lapangan.jpeg'),
                'logo' => asset('images/landing/fcb.webp'),
                'google_maps_embed_url' => 'https://maps.google.com/maps?q=Sport+Center+BSD+City+Tangerang+Selatan&t=&z=15&ie=UTF8&iwloc=&output=embed',
                'google_maps_link' => 'https://maps.google.com/?q=Sport+Center+BSD+City+Tangerang+Selatan',
                'description' => 'Young Tigers Football Club adalah akademi pembinaan sepak bola usia dini terkemuka di Tangerang Selatan. Kami mengedepankan kurikulum berjenjang berstandar AFC dengan penekanan pada fundamental olah bola, sportivitas, mental bertanding, serta transparansi perkembangan anak melalui rapor digital berkala yang terhubung langsung ke gawai orang tua.',
                'vision' => 'Menjadi pusat pembinaan sepak bola usia dini terdepan yang menghasilkan atlet berkarakter, cerdas taktikal, dan berdaya saing di level nasional.',
                'missions' => [
                    'Menyelenggarakan latihan intensif berstandar AFC dengan rasio pelatih dan siswa yang proporsional.',
                    'Menanamkan nilai sportivitas, kedisiplinan, respek, dan persahabatan di dalam maupun di luar lapangan.',
                    'Memberikan jam terbang kompetisi resmi melalui Liga TopSkor, Piala Menpora, dan festival usia muda.',
                    'Menjamin transparansi pembinaan dengan evaluasi rapor berkala yang mudah diakses wali murid.',
                ],
                'curriculum' => 'Kurikulum AFC Grassroots & LTS Player Pathway (Fundamental Motorik, Taktik Dasar, dan Transisi Kompetisi)',
                'coaches' => [
                    [
                        'name' => 'Coach Aditya Pratama',
                        'role' => 'Pelatih Kepala (Head Coach)',
                        'license' => 'Lisensi C AFC',
                        'experience' => '8+ Tahun Pengalaman Pembinaan Usia Dini',
                        'photo' => asset('images/landing/sec5.jpeg'),
                    ],
                    [
                        'name' => 'Coach Hendra Wijaya',
                        'role' => 'Pelatih Kiper (GK Specialist)',
                        'license' => 'Lisensi Goalkeeper PSSI Level 1',
                        'experience' => 'Mantan Penjaga Gawang Liga Nasional',
                        'photo' => asset('images/landing/sec1.jpeg'),
                    ],
                    [
                        'name' => 'Coach Rizky Ramadhan',
                        'role' => 'Pelatih Fisik & Kelincahan',
                        'license' => 'S1 Kepelatihan Olahraga & Lisensi D PSSI',
                        'experience' => 'Fokus Biomekanika Anak & Pencegahan Cedera',
                        'photo' => asset('images/landing/sec4.jpeg'),
                    ],
                ],
                'facilities' => [
                    [
                        'name' => 'Lapangan Rumput Standar Nasional',
                        'desc' => 'Perawatan rumput rutin berkala dengan sistem drainase optimal untuk kenyamanan berlatih.',
                    ],
                    [
                        'name' => 'Ruang Ganti & Loker Bersih',
                        'desc' => 'Fasilitas ganti pakaian dan loker siswa yang aman, tertata, dan higienis.',
                    ],
                    [
                        'name' => 'Perlengkapan Latihan Lengkap',
                        'desc' => 'Cone, ladder agility, mannequin defender, rebounder, serta bola standar kompetisi.',
                    ],
                    [
                        'name' => 'Tribun Nyaman Wali Murid',
                        'desc' => 'Area duduk beratap dan kantin sehat bagi orang tua selama memantau jalannya sesi latihan.',
                    ],
                ],
                'registration' => [
                    'status' => 'Pendaftaran Dibuka (Gelombang 2)',
                    'quota_total' => 40,
                    'quota_filled' => 28,
                    'quota_available' => 'Sisa 12 Slot',
                    'quota_percentage' => 70,
                    'deadline_date' => '31 Oktober 2026',
                    'deadline_badge' => '14 Hari Lagi',
                    'age_groups' => 'U-6 s/d U-15 (Tahun Kelahiran 2011 - 2020)',
                ],
                'official_leagues' => [
                    [
                        'name' => 'Liga TopSkor U-12 & U-15',
                        'organizer' => 'Komite Liga TopSkor Nasional',
                        'status' => 'Peserta Tetap Divisi Utama',
                        'badge' => 'Liga Resmi',
                    ],
                    [
                        'name' => 'Piala Menpora Usia Muda',
                        'organizer' => 'Kementerian Pemuda dan Olahraga',
                        'status' => 'Partisipan Rutin Tahunan',
                        'badge' => 'Turnamen Nasional',
                    ],
                    [
                        'name' => 'Kejuaraan Askot PSSI Tangsel',
                        'organizer' => 'Asosiasi Kota PSSI Tangerang Selatan',
                        'status' => 'Juara Bertahan Kategori U-10',
                        'badge' => 'Kompetisi Wilayah',
                    ],
                ],
                'homebase_name' => 'Sport Center BSD City',
                'homebase_address' => 'Sport Center BSD City, Jl. Lengkong Gudang Timur No. 1, Serpong, Tangerang Selatan, Banten',
                'schedules' => [
                    [
                        'category' => 'Kelompok Usia U-6 & U-8 (Grassroots)',
                        'days' => 'Sabtu & Minggu',
                        'time' => '07.30 - 09.30 WIB',
                        'focus' => 'Pengenalan Bola, Koordinasi Gerak, & Fun Football Game',
                    ],
                    [
                        'category' => 'Kelompok Usia U-10 & U-12 (Development)',
                        'days' => 'Selasa, Kamis & Sabtu',
                        'time' => '15.45 - 17.45 WIB',
                        'focus' => 'Teknik Passing, Dribbling, Skema 7v7 / 9v9, & Taktik Dasar',
                    ],
                    [
                        'category' => 'Kelompok Usia U-13 & U-15 (Competitive)',
                        'days' => 'Rabu, Jumat & Minggu',
                        'time' => '15.45 - 17.45 WIB',
                        'focus' => 'Taktikal 11v11, Pengondisian Fisik Pertandingan, & Uji Tanding',
                    ],
                ],
                'pricing' => [
                    'registration_fee' => 'Rp 1.500.000',
                    'registration_period' => 'Biaya 1x di Awal Pendaftaran',
                    'registration_includes' => [
                        '2 Setel Jersey Latihan Resmi (Home Hijau/Putih & Away Biru/Navy)',
                        '1 Pasang Kaos Kaki Panjang & Deker Pelindung Tulang Kering (Shin Guard)',
                        '1 Buah Bola Sepak Standar Kompetisi Sesuai Ukuran Kelompok Usia',
                        '1 Buah Tas Ransel / Gymsack Perlengkapan Siswa Eksklusif',
                        'Asuransi Medis Kecelakaan Olahraga Selama Sesi Latihan Resmi',
                        'Akses Akun Aplikasi Rapor Digital Pemain (LTS Portal)',
                    ],
                    'monthly_tuition' => 'Rp 450.000',
                    'tuition_period' => 'per bulan (jatuh tempo tanggal 10)',
                    'tuition_includes' => [
                        '12 Sesi Latihan Terjadwal Sebulan (3x Pertemuan Setiap Minggu)',
                        'Bimbingan Pelatih Berlisensi Resmi AFC & Pelatih Kiper Khusus',
                        'Pemakaian Lapangan Rumput Standar Nasional & Fasilitas Pendukung',
                        'Konsumsi Air Mineral Dingin di Setiap Sesi Latihan',
                        'Evaluasi Rapor Fisik, Kehadiran, & Perkembangan Skill Bulanan',
                    ],
                    'payment_methods' => [
                        'QRIS Instant (BCA, Mandiri, BNI, GoPay, OVO, Dana)',
                        'Virtual Account Bank Otomatis via LTS Portal',
                        'Transfer Langsung Rekening Operasional Resmi Klub',
                    ],
                ],
                'gallery' => [
                    [
                        'id' => 1,
                        'title' => 'Sesi Drill Taktik Lapangan',
                        'category' => 'Latihan Rutin',
                        'src' => asset('images/lts/as-1.webp'),
                        'caption' => 'Pemain kelompok U-12 memperagakan kombinasi satu-dua sentuhan sebelum sesi simulasi tanding mini di Sport Center BSD City.',
                    ],
                    [
                        'id' => 2,
                        'title' => 'Pengasahan Ball Mastery Usia Dini',
                        'category' => 'Grassroots',
                        'src' => asset('images/lts/as-2.webp'),
                        'caption' => 'Latihan kelincahan, gerak tipu, dan kontrol bola pertama dengan bimbingan pelatih berlisensi AFC.',
                    ],
                    [
                        'id' => 3,
                        'title' => 'Simulasi Pertandingan Friendly Match',
                        'category' => 'Uji Tanding',
                        'src' => asset('images/lts/as-3.webp'),
                        'caption' => 'Uji coba berkala melawan tim tamu guna mengasah mental kompetisi dan implementasi strategi.',
                    ],
                    [
                        'id' => 4,
                        'title' => 'Selebrasi Juara Festival Sepak Bola',
                        'category' => 'Prestasi',
                        'src' => asset('images/lts/champion.webp'),
                        'caption' => 'Skuad U-12 Young Tigers FC berhasil mengangkat trofi kejuaraan festival regional Jabodetabek.',
                    ],
                    [
                        'id' => 5,
                        'title' => 'Laga Final Turnamen Usia Muda',
                        'category' => 'Turnamen',
                        'src' => asset('images/lts/final.webp'),
                        'caption' => 'Momen kebersamaan dan konsentrasi tinggi saat bertanding di partai puncak kompetisi resmi.',
                    ],
                    [
                        'id' => 6,
                        'title' => 'Evaluasi Rapor & Pendampingan Orang Tua',
                        'category' => 'Edukasi',
                        'src' => asset('images/landing/sec7.jpeg'),
                        'caption' => 'Pemberian evaluasi performa dan rapor berkala kepada wali murid untuk pemantauan terpadu.',
                    ],
                ],
                'documents' => [
                    [
                        'title' => 'Brosur Resmi Profil & Kurikulum Akademi 2026',
                        'type' => 'PDF',
                        'size' => '2.4 MB',
                        'desc' => 'Panduan lengkap profil klub, fasilitas, rekam jejak pelatih, dan kurikulum pembinaan terpadu.',
                        'filename' => 'Brosur-Young-Tigers-FC-2026.pdf',
                    ],
                    [
                        'title' => 'Formulir Pendaftaran Siswa Baru (Format Cetak Fisik)',
                        'type' => 'PDF',
                        'size' => '820 KB',
                        'desc' => 'Dapat diunduh dan diisi manual bagi orang tua yang ingin mendaftar langsung di sekretariat homebase.',
                        'filename' => 'Formulir-Pendaftaran-Young-Tigers.pdf',
                    ],
                    [
                        'title' => 'Buku Panduan, Tata Tertib & Komitmen Wali Murid',
                        'type' => 'PDF',
                        'size' => '1.1 MB',
                        'desc' => 'Peraturan kehadiran, ketentuan seragam, nilai sportivitas, dan etika pendampingan saat latihan.',
                        'filename' => 'Tata-Tertib-Akademi-Young-Tigers.pdf',
                    ],
                ],
            ],

            'bina-taruna' => [
                'slug' => 'bina-taruna',
                'name' => 'Bina Taruna Football Academy',
                'short_name' => 'Bina Taruna',
                'tagline' => 'Tradisi Juara Legendaris Jakarta Timur',
                'badge' => 'TERSEDIA',
                'verified' => true,
                'city' => 'Jakarta Timur',
                'province' => 'DKI Jakarta',
                'full_address' => 'Stadion Bea Cukai Rawamangun, Jl. Jend. A. Yani No. 5, Rawamangun, Pulo Gadung, Jakarta Timur, DKI Jakarta 13220',
                'rating' => '4.8',
                'reviews_count' => '130 ulasan',
                'active_students' => '290 Siswa Aktif',
                'hero_stadium_image' => asset('images/lts/lapangan-1.jpeg'),
                'logo' => asset('images/landing/pssi.png'),
                'google_maps_embed_url' => 'https://maps.google.com/maps?q=Stadion+Bea+Cukai+Rawamangun+Jakarta+Timur&t=&z=15&ie=UTF8&iwloc=&output=embed',
                'google_maps_link' => 'https://maps.google.com/?q=Stadion+Bea+Cukai+Rawamangun+Jakarta+Timur',
                'description' => 'Bina Taruna Football Academy adalah salah satu kawah candradimuka sepak bola tertua dan paling disegani di Jakarta Timur. Berbasis di Stadion Bea Cukai Rawamangun, akademi ini telah melahirkan sederet bintang tim nasional Indonesia dengan pembinaan disiplin tinggi, atmosfer kompetisi ketat, dan kurikulum komprehensif dari usia dini hingga jenjang remaja.',
                'vision' => 'Menjadi akademi rujukan nasional dalam melahirkan pesepak bola profesional berprestasi tinggi dan berintegritas untuk tim nasional Indonesia.',
                'missions' => [
                    'Menerapkan metode kepelatihan modern dengan filosofi sepak bola menyerang dan transisi dinamis.',
                    'Menjaga tradisi juara dengan mengikutsertakan siswa pada kompetisi kasta tertinggi usia muda di tanah air.',
                    'Membentuk mental juara, daya juang tak kenal lelah, dan etika sportivitas tinggi.',
                    'Menyediakan jenjang pembinaan berkesinambungan dari KU-8 hingga persiapan tim senior elit.',
                ],
                'curriculum' => 'Kurikulum Nasional Filanesia & AFC Elite Youth (Teknik Individu, Taktik Kolektif, & Pengondisian Mental Bertanding)',
                'coaches' => [
                    [
                        'name' => 'Coach Bambang Sulistyo',
                        'role' => 'Direktur Teknik & Pelatih Kepala',
                        'license' => 'Lisensi B AFC',
                        'experience' => '15+ Tahun Membina Juara Piala Suratin & Liga TopSkor',
                        'photo' => asset('images/landing/sec1.jpeg'),
                    ],
                    [
                        'name' => 'Coach Dedi Kusnandar',
                        'role' => 'Pelatih Kelompok Prestasi U-15',
                        'license' => 'Lisensi C AFC',
                        'experience' => 'Mantan Pemain Profesional Divisi Utama PSSI',
                        'photo' => asset('images/landing/sec2.jpeg'),
                    ],
                    [
                        'name' => 'Coach Fajar Hidayat',
                        'role' => 'Pelatih Fisik & Kondisioning Elit',
                        'license' => 'Lisensi Physical Fitness AFC Level 1',
                        'experience' => 'Spesialis VO2Max & Pemulihan Stamina Atlet Muda',
                        'photo' => asset('images/landing/sec4.jpeg'),
                    ],
                ],
                'facilities' => [
                    [
                        'name' => 'Stadion Bersejarah Bea Cukai Rawamangun',
                        'desc' => 'Stadion berstandar resmi dengan tribun penonton, lintasan lari, dan pencahayaan lampu malam.',
                    ],
                    [
                        'name' => 'Klinik Medis & Ruang Fisioterapi',
                        'desc' => 'Dukungan tim medis dan fisioterapi untuk penanganan pertama cedera latihan maupun laga.',
                    ],
                    [
                        'name' => 'Ruang Analisis Video & Taktik',
                        'desc' => 'Ruang kelas multimedia untuk evaluasi rekaman pertandingan dan pemahaman formasi.',
                    ],
                    [
                        'name' => 'Loker Pemain & Fasilitas Mandi Shower',
                        'desc' => 'Kenyamanan atlet setelah menjalani sesi latihan fisik dan uji tanding berat.',
                    ],
                ],
                'registration' => [
                    'status' => 'Pendaftaran Dibuka (Gelombang 1)',
                    'quota_total' => 60,
                    'quota_filled' => 48,
                    'quota_available' => 'Sisa 12 Slot',
                    'quota_percentage' => 80,
                    'deadline_date' => '25 Oktober 2026',
                    'deadline_badge' => '8 Hari Lagi',
                    'age_groups' => 'U-8 s/d U-18 (Tahun Kelahiran 2008 - 2018)',
                ],
                'official_leagues' => [
                    [
                        'name' => 'Liga TopSkor U-13, U-15 & U-17',
                        'organizer' => 'Komite Liga TopSkor Indonesia',
                        'status' => 'Klub Unggulan Papan Atas',
                        'badge' => 'Liga Resmi',
                    ],
                    [
                        'name' => 'Piala Soeratin PSSI DKI Jakarta',
                        'organizer' => 'Asprov PSSI DKI Jakarta',
                        'status' => 'Kolektor Gelar Juara Regional',
                        'badge' => 'PSSI Resmi',
                    ],
                    [
                        'name' => 'Piala Menpora Usia Muda',
                        'organizer' => 'Kementerian Pemuda dan Olahraga',
                        'status' => 'Finalis Kejuaraan Nasional',
                        'badge' => 'Kejuaraan Nasional',
                    ],
                ],
                'homebase_name' => 'Stadion Bea Cukai Rawamangun',
                'homebase_address' => 'Stadion Bea Cukai Rawamangun, Jl. Jend. A. Yani No. 5, Rawamangun, Jakarta Timur, DKI Jakarta',
                'schedules' => [
                    [
                        'category' => 'Kelompok Usia U-8 & U-10 (Grassroots)',
                        'days' => 'Selasa, Kamis & Sabtu',
                        'time' => '15.30 - 17.30 WIB',
                        'focus' => 'Kontrol Bola, Teknik Dribbling, Skema Game Cepat, & Kerja Sama Tim',
                    ],
                    [
                        'category' => 'Kelompok Usia U-12 & U-14 (Youth Development)',
                        'days' => 'Rabu, Jumat & Minggu',
                        'time' => '15.30 - 17.45 WIB',
                        'focus' => 'Taktik Formasi 9v9 & 11v11, Pressing, Set Piece, & Transisi Bertahan',
                    ],
                    [
                        'category' => 'Kelompok Usia U-15 s/d U-18 (Junior Elite)',
                        'days' => 'Senin, Rabu, Jumat & Minggu',
                        'time' => '16.00 - 18.00 WIB',
                        'focus' => 'Taktikal Tingkat Tinggi, Uji Tanding Kompetitif, & Pembentukan Fisik Atletik',
                    ],
                ],
                'pricing' => [
                    'registration_fee' => 'Rp 1.750.000',
                    'registration_period' => 'Biaya 1x di Awal Pendaftaran',
                    'registration_includes' => [
                        '2 Pasang Jersey Pertandingan Resmi (Kuning/Biru & Putih/Navy)',
                        '1 Buah Jaket / Rompi Resmi Bina Taruna FA',
                        '1 Pasang Kaos Kaki Tebal & Pelindung Tulang Kering Resmi',
                        '1 Buah Bola Standar Pertandingan Internasional (Size 4 / 5)',
                        'Asuransi Perlindungan Medis Siswa Selama Berlatih & Bertanding',
                        'Buku Panduan Kurikulum & Akun Rapor Digital Pemain LTS',
                    ],
                    'monthly_tuition' => 'Rp 500.000',
                    'tuition_period' => 'per bulan (jatuh tempo tanggal 10)',
                    'tuition_includes' => [
                        '12 - 16 Sesi Latihan Sebulan di Stadion Bea Cukai Rawamangun',
                        'Pelatih Berlisensi Minimal B AFC & Pelatih Kiper Nasional',
                        'Akses Fasilitas Stadion, Ruang Ganti, & Ruang Multimedia',
                        'Dukungan Tim Medis & Fisioterapi di Pinggir Lapangan',
                        'Rapor Statistik Performa Pemain Digital Berstandar LTS',
                    ],
                    'payment_methods' => [
                        'QRIS Instan Serba Bisa (Semua Dompet Digital & Mobile Banking)',
                        'Virtual Account Bank BCA, Mandiri, BNI, BRI Otomatis',
                        'Pembayaran Tunai di Sekretariat Stadion Bea Cukai',
                    ],
                ],
                'gallery' => [
                    [
                        'id' => 1,
                        'title' => 'Laga Sengit di Stadion Bea Cukai',
                        'category' => 'Pertandingan',
                        'src' => asset('images/lts/final.webp'),
                        'caption' => 'Aksi pemain Bina Taruna dalam laga lanjutan kejuaraan resmi usia muda di Stadion Bea Cukai Rawamangun.',
                    ],
                    [
                        'id' => 2,
                        'title' => 'Pemberian Arahan Taktikal oleh Pelatih Kepala',
                        'category' => 'Latihan',
                        'src' => asset('images/lts/as-1.webp'),
                        'caption' => 'Coach Bambang memberikan instruksi penempatan ruang dan formasi kompak kepada pemain.',
                    ],
                    [
                        'id' => 3,
                        'title' => 'Uji Ketahanan Fisik & Sprinting',
                        'category' => 'Fisik',
                        'src' => asset('images/lts/as-2.webp'),
                        'caption' => 'Pengujian kecepatan dan daya ledak otot tungkai guna kesiapan menghadapi jadwal kompetisi padat.',
                    ],
                    [
                        'id' => 4,
                        'title' => 'Selebrasi Juara Piala Soeratin DKI',
                        'category' => 'Prestasi',
                        'src' => asset('images/lts/champion-1.webp'),
                        'caption' => 'Kebanggaan skuad muda Bina Taruna saat berhasil menjuarai Piala Soeratin regional.',
                    ],
                    [
                        'id' => 5,
                        'title' => 'Sesi Latihan Khusus Penjaga Gawang',
                        'category' => 'Spesialisasi',
                        'src' => asset('images/lts/as-3.webp'),
                        'caption' => 'Drill refleks dan tangkapan bola atas di bawah asuhan pelatih kiper berpengalaman.',
                    ],
                    [
                        'id' => 6,
                        'title' => 'Pelepasan Pemain ke Ajang Bergengsi',
                        'category' => 'Kompetisi',
                        'src' => asset('images/lts/afc-u20.webp'),
                        'caption' => 'Pemberangkatan kontingen tim menuju turnamen sepak bola bergengsi tingkat nasional.',
                    ],
                ],
                'documents' => [
                    [
                        'title' => 'Buku Profil & Sejarah Bina Taruna Football Academy',
                        'type' => 'PDF',
                        'size' => '3.1 MB',
                        'desc' => 'Dokumentasi lengkap sejarah 25+ tahun, filosofi sepak bola, dan fasilitas binaan.',
                        'filename' => 'Profil-Bina-Taruna-Academy-2026.pdf',
                    ],
                    [
                        'title' => 'Formulir Registrasi Siswa Baru & Surat Izin Wali Murid',
                        'type' => 'PDF',
                        'size' => '910 KB',
                        'desc' => 'Formulir fisik pendaftaran calon siswa beserta surat persetujuan orang tua.',
                        'filename' => 'Formulir-Pendaftaran-Bina-Taruna.pdf',
                    ],
                    [
                        'title' => 'Kode Etik, Tata Tertib & Aturan Pertandingan',
                        'type' => 'PDF',
                        'size' => '1.2 MB',
                        'desc' => 'Peraturan resmi akademi terkait disiplin latihan, kehadiran, dan standar etika bertanding.',
                        'filename' => 'Tata-Tertib-Bina-Taruna.pdf',
                    ],
                ],
            ],

            'bina-banua' => [
                'slug' => 'bina-banua',
                'name' => 'Bina Banua FC',
                'short_name' => 'Bina Banua',
                'tagline' => 'Lebih dari Sekadar Pertandingan',
                'badge' => 'TERSEDIA',
                'verified' => true,
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'full_address' => 'Lapangan Blok S, Jl. Birah III No. 8, Kebayoran Baru, Jakarta Selatan, DKI Jakarta 12180',
                'rating' => '4.9',
                'reviews_count' => '142 ulasan',
                'active_students' => '145 Siswa Aktif',
                'hero_stadium_image' => asset('images/lts/background.webp'),
                'logo' => asset('images/landing/bb-logo.webp'),
                'google_maps_embed_url' => 'https://maps.google.com/maps?q=Lapangan+Blok+S+Jakarta+Selatan&t=&z=15&ie=UTF8&iwloc=&output=embed',
                'google_maps_link' => 'https://maps.google.com/?q=Lapangan+Blok+S+Jakarta+Selatan',
                'description' => 'Bina Banua FC adalah akademi sepak bola modern di jantung Jakarta Selatan yang memadukan pembinaan keterampilan teknis tingkat tinggi, pembentukan karakter sportif, dan integrasi pemantauan digital langsung ke orang tua.',
                'vision' => 'Mencetak pesepak bola usia dini yang berbakat, cerdas dalam mengambil keputusan, dan berkarakter unggul.',
                'missions' => [
                    'Menyelenggarakan latihan berkualitas tinggi dengan bimbingan pelatih berlisensi AFC.',
                    'Menanamkan kecintaan pada olahraga sepak bola dengan atmosfer positif dan bersahabat.',
                    'Memberikan akses pelaporan perkembangan anak secara transparan dan berkala.',
                ],
                'curriculum' => 'Kurikulum Holistik Usia Dini AFC & FIFA Grassroots (Fun, Skill & Character)',
                'coaches' => [
                    [
                        'name' => 'Coach Farhan Maulana',
                        'role' => 'Pelatih Kepala',
                        'license' => 'Lisensi B AFC',
                        'experience' => '10 Tahun Pembinaan Usia Muda',
                        'photo' => asset('images/landing/sec3-wide.webp'),
                    ],
                ],
                'facilities' => [
                    [
                        'name' => 'Lapangan Blok S Strategis',
                        'desc' => 'Lokasi mudah dijangkau di Kebayoran Baru dengan sarana lengkap.',
                    ],
                    [
                        'name' => 'Perlengkapan Latihan Lengkap',
                        'desc' => 'Standar internasional untuk melatih kelincahan dan koordinasi gerak.',
                    ],
                ],
                'registration' => [
                    'status' => 'Pendaftaran Dibuka',
                    'quota_total' => 50,
                    'quota_filled' => 41,
                    'quota_available' => 'Sisa 9 Slot',
                    'quota_percentage' => 82,
                    'deadline_date' => '28 Oktober 2026',
                    'deadline_badge' => '10 Hari Lagi',
                    'age_groups' => 'U-8 s/d U-16',
                ],
                'official_leagues' => [
                    [
                        'name' => 'Liga Askot PSSI Jakarta Selatan',
                        'organizer' => 'PSSI Askot Jaksel',
                        'status' => 'Peserta Aktif',
                        'badge' => 'Resmi PSSI',
                    ],
                ],
                'homebase_name' => 'Lapangan Blok S Jakarta Selatan',
                'homebase_address' => 'Lapangan Blok S, Jl. Birah III No. 8, Kebayoran Baru, Jakarta Selatan',
                'schedules' => [
                    [
                        'category' => 'U-8 s/d U-12',
                        'days' => 'Selasa & Kamis',
                        'time' => '15.30 - 17.30 WIB',
                        'focus' => 'Fundamental Teknik & Pemahaman Permainan',
                    ],
                    [
                        'category' => 'U-13 s/d U-16',
                        'days' => 'Sabtu & Minggu',
                        'time' => '07.30 - 09.30 WIB',
                        'focus' => 'Taktikal & Pertandingan Uji Coba',
                    ],
                ],
                'pricing' => [
                    'registration_fee' => 'Rp 1.600.000',
                    'registration_period' => 'Biaya 1x di Awal Pendaftaran',
                    'registration_includes' => [
                        '2 Setel Jersey Latihan Resmi',
                        '1 Buah Bola Standar Latihan',
                        'Tas Perlengkapan & Kaos Kaki',
                        'Asuransi Medis Latihan',
                        'Rapor Digital LTS',
                    ],
                    'monthly_tuition' => 'Rp 450.000',
                    'tuition_period' => 'per bulan',
                    'tuition_includes' => [
                        '12 Sesi Latihan Sebulan',
                        'Bimbingan Pelatih Berlisensi AFC',
                        'Sewa Lapangan & Fasilitas',
                        'Evaluasi Rapor Bulanan',
                    ],
                    'payment_methods' => [
                        'QRIS Instant Semua Bank',
                        'Virtual Account Otomatis',
                    ],
                ],
                'gallery' => [
                    [
                        'id' => 1,
                        'title' => 'Sesi Latihan Rutin',
                        'category' => 'Latihan',
                        'src' => asset('images/lts/as-1.webp'),
                        'caption' => 'Latihan rutin di Lapangan Blok S Jakarta Selatan.',
                    ],
                    [
                        'id' => 2,
                        'title' => 'Selebrasi Kemenangan',
                        'category' => 'Prestasi',
                        'src' => asset('images/lts/champion.webp'),
                        'caption' => 'Pemain merayakan kemenangan usai laga final kompetisi regional.',
                    ],
                ],
                'documents' => [
                    [
                        'title' => 'Brosur Resmi Bina Banua FC',
                        'type' => 'PDF',
                        'size' => '2.1 MB',
                        'desc' => 'Profil dan kurikulum pembinaan Bina Banua FC.',
                        'filename' => 'Brosur-Bina-Banua-FC.pdf',
                    ],
                ],
            ],
        ];

        try {
            $tenant = Tenant::query()
                ->where('status', 'active')
                ->where('slug', $normalizedSlug)
                ->with(['location', 'cmsProfile'])
                ->first();
        } catch (Throwable) {
            $tenant = null;
        }

        if ($tenant instanceof Tenant) {
            $profile = $tenant->cmsProfile;
            $publishedProfile = $profile?->status === CmsPublicationStatus::Published ? $profile : null;
            $ssb = app(TenantSsbPageData::class)->build($tenant, $publishedProfile);
            $registrationIsAvailable = $ssb['registration']['is_open'];

            if ($registrationIsAvailable) {
                $ssb['registration_url'] = route('ssb.registration.create', ['slug' => $tenant->slug]);
            }

            return view('ssb-detail', [
                'ssb' => $ssb,
                'cmsPreview' => false,
                'tenant' => $tenant,
                'hasReviewed' => $reviewService->hasReviewed($tenant, request()->ip()),
            ]);
        }

        // Slug aliases
        $aliases = [
            'young-tigers-football-club' => 'young-tigers',
            'young-tiger' => 'young-tigers',
            'bina-taruna-football-academy' => 'bina-taruna',
            'bina-taruna-fa' => 'bina-taruna',
            'bina-banua-fc' => 'bina-banua',
        ];

        if (isset($aliases[$normalizedSlug])) {
            $normalizedSlug = $aliases[$normalizedSlug];
        }

        abort_unless(isset($database[$normalizedSlug]), 404);

        $ssb = $database[$normalizedSlug];

        return view('ssb-detail', compact('ssb'));
    }

    public function previewSsb(string $slug, TenantSsbPageData $pageData): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant_id !== null, 403);

        $tenant = Tenant::query()
            ->where('slug', strtolower(trim($slug)))
            ->whereKey($user->tenant_id)
            ->with(['location', 'cmsProfile'])
            ->firstOrFail();

        abort_unless($user->hasRole('admin') || $user->hasPermission('tenant.profile.view') || $user->hasPermission('tenant.profile.update'), 403);

        $profile = $tenant->cmsProfile;
        abort_unless($profile instanceof TenantCmsProfile, 404);

        return view('ssb-detail', [
            'ssb' => $pageData->build($tenant, $profile),
            'cmsPreview' => true,
        ]);
    }

    /** @return array{studentCount: int, academyCount: int} */
    private function landingCounts(): array
    {
        return Cache::remember('landing:counts:v1', 300, function (): array {
            $studentCount = 2500;
            $academyCount = 150;

            try {
                $dbStudents = Student::count();
                if ($dbStudents > 0) {
                    $studentCount = max($dbStudents, 2500);
                }
                $dbAcademies = Tenant::count();
                if ($dbAcademies > 0) {
                    $academyCount = max($dbAcademies, 150);
                }
            } catch (Throwable) {
            }

            return ['studentCount' => $studentCount, 'academyCount' => $academyCount];
        });
    }

    /** @return list<array<string, mixed>> */
    private function databaseSsbList(): array
    {
        $tenants = Tenant::withLandingOnly()
            ->where('status', 'active')
            ->with('location')
            ->with(['cmsProfile', 'settings'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->withCount(['students as active_students_count' => fn (Builder $query): Builder => $query
                ->where('registration_status', 'accepted')
                ->where('player_status', 'active')])
            ->withCount(['students as public_registration_applicants_count' => fn (Builder $query): Builder => $query
                ->whereNotNull('registration_consent_at')
                ->whereIn('registration_status', ['submitted', 'under_review', 'accepted', 'waitlisted'])])
            ->orderByDesc('created_at')
            ->orderBy('name')
            ->get();

        $databaseSsbList = $tenants->map(function (Tenant $tenant): array {
            $location = $tenant->location;
            $profile = $tenant->cmsProfile;
            $registrationUrl = $profile?->status === CmsPublicationStatus::Published
                && $profile->isRegistrationWindowOpen($tenant)
                && ($profile->registration_quota === null
                    || $tenant->public_registration_applicants_count < $profile->registration_quota)
                ? route('ssb.registration.create', ['slug' => $tenant->slug])
                : null;
            $registrationAvailable = $registrationUrl !== null;
            $trialEnabled = $registrationAvailable
                && $profile?->status === CmsPublicationStatus::Published
                && $profile->trial_enabled
                && ($profile->trial_duration_days ?? 0) > 0;

            return [
                'id' => (string) $tenant->getKey(),
                'slug' => $tenant->slug,
                'portal_url' => route('ssb.detail', ['slug' => $tenant->slug]),
                'external_url' => filled($tenant->external_url) ? $tenant->external_url : null,
                'name' => $tenant->name,
                'regency_code' => filled($tenant->main_regency_code) ? trim((string) $tenant->main_regency_code) : null,
                'city' => filled($tenant->main_regency_code) && filled($tenant->main_city)
                    ? trim((string) $tenant->main_city)
                    : ($location?->city ?? $tenant->main_city ?? 'Indonesia'),
                'province' => filled($tenant->main_province_code) && filled($tenant->main_province)
                    ? trim((string) $tenant->main_province)
                    : ($location?->province ?? $tenant->main_province ?? 'Indonesia'),
                'homebase' => $location?->name ?? $location?->address ?? $tenant->main_address ?? $tenant->address ?? 'Informasi lokasi belum tersedia',
                'ku' => 'Kelompok usia pemain',
                'head_coach' => 'Informasi pelatih tersedia di profil',
                'active_students' => number_format($tenant->active_students_count, 0, ',', '.') . ' Siswa',
                'rating' => $tenant->reviews_avg_rating === null
                    ? '—'
                    : number_format((float) $tenant->reviews_avg_rating, 1, '.', ','),
                'reviews_count' => $tenant->reviews_count > 0
                    ? number_format((int) $tenant->reviews_count, 0, ',', '.') . ' ulasan'
                    : 'Belum ada ulasan',
                'badge' => 'TERSEDIA',
                'updated_at' => 'Akademi terdaftar di Liga TopSkor',
                'tagline' => $tenant->official_nickname ?: 'Pembinaan sepak bola usia dini',
                'description' => $tenant->description ?: 'Informasi akademi dan program latihan tersedia melalui profil SSB.',
                'registration_url' => $registrationUrl,
                'registration_available' => $registrationAvailable,
                'trial_enabled' => $trialEnabled,
                'trial_duration_days' => $trialEnabled ? $profile->trial_duration_days : null,
                'features' => ['Program Pembinaan', 'Jadwal Latihan', 'Profil Akademi'],
                'image' => asset('images/landing/sec3.webp'),
                'logo' => TenantLogoStorage::url($tenant->logo_path) ?: null,
                'initials' => TenantInitials::from($tenant->name),
                'verified' => true,
            ];
        })->all();

        return $databaseSsbList;
    }

    /**
     * Bina Banua leads the automatic list: the registered tenant when it exists, otherwise the built-in showcase card.
     *
     * @param  array<int, array<string, mixed>>  $databaseSsbList
     * @param  array<string, mixed>  $showcase
     * @return list<array<string, mixed>>
     */
    private function withBinaBanuaFirst(array $databaseSsbList, array $showcase): array
    {
        $isBinaBanua = fn (array $ssb): bool => $ssb['slug'] === 'bina-banua';
        $registered = array_values(array_filter($databaseSsbList, $isBinaBanua));
        $others = array_values(array_filter($databaseSsbList, fn (array $ssb): bool => ! $isBinaBanua($ssb)));

        return [$registered[0] ?? $showcase, ...$others];
    }

    /**
     * Flags the curated SSBs and puts them first in curation order; the rest keep their order.
     *
     * @param  array<int, array<string, mixed>>  $ssbList
     * @param  list<string>  $featuredTenantIds
     * @return list<array<string, mixed>>
     */
    private function markFeatured(array $ssbList, array $featuredTenantIds): array
    {
        $position = array_flip($featuredTenantIds);

        $marked = array_map(
            fn (array $ssb): array => [...$ssb, 'is_featured' => isset($position[(string) $ssb['id']])],
            array_values($ssbList),
        );

        usort($marked, fn (array $a, array $b): int => ($position[(string) $a['id']] ?? PHP_INT_MAX) <=> ($position[(string) $b['id']] ?? PHP_INT_MAX));

        return $marked;
    }
}
