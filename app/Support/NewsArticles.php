<?php

namespace App\Support;

class NewsArticles
{
    /**
     * Retrieve all news articles with complete editorial metadata.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            [
                'id' => 1,
                'slug' => 'liga-topskor-national-championship-2026',
                'title' => 'Liga TopSkor National Championship 2026: Pendaftaran Resmi Dibuka',
                'category' => 'Turnamen & Liga',
                'category_badge' => 'bg-red-50 text-[#C91D2E] border-red-200/80',
                'category_theme' => 'red',
                'date' => '18 September 2026',
                'date_iso' => '2026-09-18',
                'read_time' => '4 menit baca',
                'image' => asset('images/landing/sec1.jpeg'),
                'image_caption' => 'Antusiasme pemain muda dalam sesi perebutan bola pada laga putaran regional Liga TopSkor.',
                'summary' => 'Sebanyak 32 tim akademi sepak bola terbaik bersiap memperebutkan gelar bergengsi putaran nasional di Jakarta dengan sistem pemantauan talent scouting resmi.',
                'author' => [
                    'name' => 'Tim Redaksi Liga TopSkor',
                    'role' => 'Liputan Khusus & Kompetisi Nasional',
                    'avatar' => asset('images/landing/logo-lts.png'),
                ],
                'stats' => [
                    ['label' => 'Total Tim Peserta', 'value' => '32 Tim'],
                    ['label' => 'Kelompok Umur', 'value' => 'KU-12 & KU-14'],
                    ['label' => 'Kota Tuan Rumah', 'value' => 'Jakarta (GBK)'],
                    ['label' => 'Sistem Seleksi', 'value' => 'Talent Scouting'],
                ],
                'key_takeaways' => [
                    'Pendaftaran putaran nasional resmi dibuka serentak untuk 32 tim akademi terbaik se-Indonesia hingga akhir Oktober 2026.',
                    'Dua kategori kelompok umur yang dipertandingkan adalah KU-12 dan KU-14 dengan verifikasi data digital biometrik dan akta online.',
                    'Didukung kehadiran tim talent scout berlisensi AFC dari klub Liga 1 serta staf kepelatihan Tim Nasional Indonesia Usia Muda.',
                    'Venue pertandingan dipusatkan di Kompleks Olahraga Gelora Bung Karno (Stadion Madya & Lapangan C Senayan), Jakarta.',
                ],
                'content_sections' => [
                    [
                        'id' => 'pembuka',
                        'heading' => 'Puncak Pembuktian Pembinaan Sepak Bola Usia Dini',
                        'paragraphs' => [
                            'Komite Pelaksana Liga TopSkor Indonesia secara resmi mengumumkan pembukaan pendaftaran untuk ajang paling bergengsi dalam kalender pembinaan sepak bola usia dini tanah air: Liga TopSkor National Championship 2026. Turnamen ini dirancang sebagai panggung pamungkas bagi sekolah sepak bola (SSB) dan akademi yang telah membuktikan kualitasnya di putaran kompetisi regional.',
                            'Sebanyak 32 tim terpilih dari berbagai zona di Indonesia—meliputi Jabodetabek, Jawa Barat, Jawa Tengah, DI Yogyakarta, Jawa Timur, hingga perwakilan Sumatera dan Kalimantan—akan saling berhadapan di Jakarta untuk memperebutkan supremasi tertinggi sepak bola usia dini nasional.',
                        ],
                    ],
                    [
                        'id' => 'regulasi-dan-ku',
                        'heading' => 'Standar Regulasi dan Verifikasi Digital Ketat',
                        'paragraphs' => [
                            'Untuk menjaga marwah sportivitas dan meminimalisir manipulasi usia yang kerap mencoreng sepak bola kelompok umur, Liga TopSkor 2026 menerapkan sistem verifikasi digital berlapis melalui LTS Portal. Setiap calon pemain wajib mengunggah dokumen kependudukan resmi, ijazah sekolah, serta kartu identitas pemain yang tervalidasi secara biometrik.',
                            'Turnamen ini mempertandingkan dua kelompok umur strategis, yakni KU-12 (format 9 vs 9) dan KU-14 (format standar 11 vs 11). Durasi pertandingan serta dimensi lapangan disesuaikan secara presisi dengan pedoman manual FIFA Grassroots guna mengoptimalkan sentuhan bola dan perkembangan taktik dasar setiap atlet muda.',
                        ],
                        'quote' => [
                            'text' => 'Liga TopSkor bukan sekadar turnamen mencari siapa yang juara, melainkan wadah membentuk karakter, disiplin, dan memberi panggung nyata bagi calon bintang masa depan Tim Nasional Indonesia.',
                            'author' => 'Direktur Kompetisi Liga TopSkor Indonesia',
                        ],
                    ],
                    [
                        'id' => 'talent-scouting',
                        'heading' => 'Pantauan Langsung Talent Scout Timnas & Liga 1',
                        'paragraphs' => [
                            'Salah satu daya tarik terbesar dari putaran nasional tahun ini adalah keterlibatan langsung pemandu bakat (*talent scout*) independen berlisensi AFC serta perwakilan akademi klub Liga 1. Seluruh rekaman pertandingan, statistik individu, serta rapor performa akan diarsipkan ke dalam database nasional Liga TopSkor.',
                            'Pemain-pemain terbaik yang terpilih dalam jajaran *Best XI* dan dinobatkan sebagai *Best Player* di masing-masing kelompok umur akan mendapatkan beasiswa pembinaan serta kesempatan mengikuti program pelatihan lanjutan di luar negeri.',
                        ],
                    ],
                    [
                        'id' => 'prosedur-pendaftaran',
                        'heading' => 'Jadwal Penting & Prosedur Pendaftaran Klub',
                        'paragraphs' => [
                            'Pendaftaran dibuka mulai tanggal 18 September 2026 dan akan ditutup otomatis begitu kuota 32 tim per kelompok umur terpenuhi atau paling lambat pada 25 Oktober 2026. Technical meeting dan pengundian grup (draw) dijadwalkan berlangsung pada awal November 2026 di Jakarta.',
                            'Bagi akademi sepak bola yang berminat, seluruh berkas pendaftaran dan registrasi nomor punggung dapat dilakukan secara mandiri melalui dasbor admin klub pada aplikasi resmi Liga TopSkor.',
                        ],
                    ],
                ],
                'tags' => ['Liga TopSkor', 'National Championship', 'Turnamen Sepak Bola', 'KU-12 & KU-14', 'Talent Scouting', 'Gelora Bung Karno'],
                'related_ids' => [2, 3],
            ],
            [
                'id' => 2,
                'slug' => 'pola-latihan-dan-nutrisi-optimal-grassroots',
                'title' => 'Pola Latihan & Nutrisi Optimal bagi Pemain Grassroots di Masa Pertumbuhan',
                'category' => 'Tips & Pelatihan',
                'category_badge' => 'bg-blue-50 text-[#293B91] border-blue-200/80',
                'category_theme' => 'blue',
                'date' => '16 September 2026',
                'date_iso' => '2026-09-16',
                'read_time' => '5 menit baca',
                'image' => asset('images/landing/sec2.jpeg'),
                'image_caption' => 'Pemain kelompok usia dini melakukan pemanasan dinamis dan pengondisian fisik dengan bimbingan pelatih berlisensi.',
                'summary' => 'Panduan komprehensif bagi pelatih dan orang tua dalam menjaga daya tahan fisik, fleksibilitas otot, serta pola makan seimbang atlet muda.',
                'author' => [
                    'name' => 'Coach Aditya Pratama & Tim Medis LTS',
                    'role' => 'Departemen Kepelatihan Fisik & Nutrisi',
                    'avatar' => asset('images/landing/sec5.jpeg'),
                ],
                'stats' => [
                    ['label' => 'Frekuensi Latihan', 'value' => '3-4x / Minggu'],
                    ['label' => 'Kebutuhan Tidur', 'value' => '8-10 Jam'],
                    ['label' => 'Fokus Utama', 'value' => 'Agility & Motorik'],
                    ['label' => 'Asupan Protein', 'value' => '1.2 - 1.6g / kgBB'],
                ],
                'key_takeaways' => [
                    'Metode latihan usia dini tidak boleh menyalin porsi latihan pemain dewasa; fokus harus berada pada kelincahan, kelenturan, dan rasa gembira.',
                    'Pencegahan cedera berulang (overuse injury) memerlukan jeda istirahat aktif minimal 1-2 hari dalam sepekan.',
                    'Nutrisi pra-latihan harus berbasis karbohidrat kompleks mudah cerna 2 jam sebelum latihan dimulai.',
                    'Protokol hidrasi berkala di lapangan sangat krusial untuk mencegah kram otot dan menjaga fokus kognitif anak di bawah terik matahari.',
                ],
                'content_sections' => [
                    [
                        'id' => 'pendekatan-grassroots',
                        'heading' => 'Memahami Golden Age Perkembangan Fisik Anak',
                        'paragraphs' => [
                            'Rentang usia 8 hingga 14 tahun kerap disebut oleh para pakar fisiologi olahraga sebagai *golden age* atau masa keemasan perkembangan motorik. Di fase inilah saraf motorik berkembang sangat pesat, memungkinkan anak menyerap keterampilan gerak kompleks dengan sangat cepat dan alami.',
                            'Namun demikian, kesalahan fatal yang sering dijumpai adalah membebani tubuh anak dengan menu latihan fisik berlebihan seperti angkat beban berat atau lari jarak jauh statis. Pelatih dan orang tua wajib memahami bahwa tulang dan ligamen anak masih dalam proses pemanjangan dan kalsifikasi, sehingga beban yang tidak tepat justru berisiko menimbulkan cedera permanen.',
                        ],
                    ],
                    [
                        'id' => 'pilar-latihan',
                        'heading' => 'Tiga Pilar Latihan Fisik yang Aman dan Efektif',
                        'paragraphs' => [
                            '1. Kelincahan & Koordinasi (Agility): Menggunakan rintangan mini (*agility ladder*, cone, dan gelang koordinasi) untuk melatih gerak kaki cepat (*quick feet*), perubahan arah mendadak, dan keseimbangan dinamis.',
                            '2. Ball Mastery Terintegrasi: Latihan fisik terbaik di level grassroots adalah latihan yang selalu menyertakan bola. Menggabungkan lari akselerasi dengan dribbling, kontrol bola lambung, serta penyelesaian akhir.',
                            '3. Fleksibilitas Dinamis & Peregangan: Mengawali sesi latihan dengan *dynamic stretching* untuk mempersiapkan sendi-sendi utama, serta diakhiri dengan *static stretching* dan pernapasan guna menurunkan kadar asam laktat.',
                        ],
                        'quote' => [
                            'text' => 'Sepak bola usia dini adalah tentang menciptakan kecintaan seumur hidup pada olahraga. Jangan rampas keceriaan mereka dengan drill fisik tanpa bola yang membosankan.',
                            'author' => 'Instruktur Kepelatihan Grassroots AFC',
                        ],
                    ],
                    [
                        'id' => 'piring-nutrisi',
                        'heading' => 'Pola Piring Makan Atlet Muda Seimbang',
                        'paragraphs' => [
                            'Kebutuhan kalori seorang atlet muda yang aktif berlatih sepak bola mencapai 2.200 hingga 2.800 kalori per hari tergantung intensitas latihan. Keseimbangan makronutrisi yang ideal mencakup 55-60% karbohidrat kompleks, 15-20% protein berkualitas tinggi, dan 20-25% lemak sehat.',
                            'Karbohidrat kompleks seperti nasi merah, kentang rebus, ubi, dan oatmeal menyediakan cadangan glikogen otot yang stabil. Protein berkualitas seperti dada ayam, ikan laut, telur, tahu-tempe, dan susu segar berperan penting dalam regenerasi serat otot mikro yang rusak saat bertanding.',
                        ],
                    ],
                    [
                        'id' => 'hidrasi-dan-recovery',
                        'heading' => 'Manajemen Hidrasi dan Kualitas Tidur',
                        'paragraphs' => [
                            'Dehidrasi ringan sebesar 2% dari berat badan terbukti menurunkan kecepatan lari hingga 10% dan memicu penurunan konsentrasi saat mengambil keputusan di lapangan. Orang tua disarankan memastikan anak meminum 400-500 ml air putih 2 jam sebelum latihan, serta 150-200 ml air dingin setiap jeda istirahat 15-20 menit.',
                            'Terakhir, hormon pertumbuhan (*Human Growth Hormone*) bekerja paling optimal saat fase tidur lelap (*deep sleep*). Pastikan anak mendapatkan waktu tidur berkualitas tanpa gawai minimal 8 hingga 10 jam setiap malam.',
                        ],
                    ],
                ],
                'tags' => ['Nutrisi Atlet', 'Grassroots Football', 'Tips Latihan', 'Pencegahan Cedera', 'Pola Makan Sehat', 'Kebugaran Anak'],
                'related_ids' => [1, 3],
            ],
            [
                'id' => 3,
                'slug' => 'modernisasi-akademi-rapor-digital-standar-baru',
                'title' => 'Modernisasi Akademi: Mengapa Rapor Digital Menjadi Standar Baru Pembinaan',
                'category' => 'Inovasi Digital',
                'category_badge' => 'bg-emerald-50 text-emerald-700 border-emerald-200/80',
                'category_theme' => 'emerald',
                'date' => '14 September 2026',
                'date_iso' => '2026-09-14',
                'read_time' => '3 menit baca',
                'image' => asset('images/landing/sec4.jpeg'),
                'image_caption' => 'Pelatih mengamati sesi latihan sembari mencatat metrik evaluasi keterampilan pemain di aplikasi portal.',
                'summary' => 'Evaluasi berkala berbasis data statistik mempermudah pelatih mendiagnosis kelebihan dan area perkembangan teknik setiap pemain sejak usia dini.',
                'author' => [
                    'name' => 'Divisi Riset & Teknologi LTS',
                    'role' => 'Pengembangan Sistem & Analisis Data',
                    'avatar' => asset('images/landing/logo-lts.png'),
                ],
                'stats' => [
                    ['label' => 'Peningkatan Akurasi', 'value' => '+85%'],
                    ['label' => 'Aksesibilitas Ortu', 'value' => 'Real-Time'],
                    ['label' => 'Metrik Evaluasi', 'value' => '24 Parameter'],
                    ['label' => 'SSB Terhubung', 'value' => '150+ Akademi'],
                ],
                'key_takeaways' => [
                    'Rapor digital menggantikan lembar evaluasi kertas manual yang mudah tercecer dan tidak memiliki arsip jangka panjang.',
                    'Transparansi penuh bagi wali murid untuk memantau presensi, grafik ketahanan fisik, dan catatan evaluasi pelatih secara berkala.',
                    'Membantu jajaran pelatih merancang materi latihan yang terpersonalisasi sesuai kelemahan teknik setiap individu pemain.',
                    'Portofolio digital menjadi paspor sepak bola resmi saat siswa mendaftar seleksi klub profesional atau beasiswa atletik.',
                ],
                'content_sections' => [
                    [
                        'id' => 'revolusi-data',
                        'heading' => 'Dari Catatan Kertas Menuju Sistem Berbasis Data',
                        'paragraphs' => [
                            'Selama puluhan tahun, evaluasi perkembangan siswa di sekolah sepak bola tradisional umumnya hanya dicatat pada lembaran kertas atau bahkan sekadar penilaian ingatan subjektif pelatih di pinggir lapangan. Ketika siswa berpindah klub atau pelatih berganti, seluruh rekam jejak pembinaan anak kerap hilang tanpa jejak.',
                            'Hadirnya platform rapor digital Liga TopSkor membawa revolusi signifikan dalam ekosistem sepak bola usia muda di Indonesia. Setiap siswa akademi kini memiliki profil digital permanen yang mendokumentasikan setiap tahapan evolusi teknik, kondisi fisik, dan menit bertanding mereka.',
                        ],
                    ],
                    [
                        'id' => 'parameter-evaluasi',
                        'heading' => 'Empat Pilar Parameter Evaluasi Modern',
                        'paragraphs' => [
                            'Sistem rapor digital LTS mencakup 24 parameter penilaian yang dikelompokkan ke dalam empat pilar utama:',
                            '1. Keterampilan Teknik Fundamental: Kemampuan passing kaki kanan/kiri, kontrol sentuhan pertama (*first touch*), dribbling di ruang sempit, serta teknik merebut bola bersih.',
                            '2. Intelegensi & Pemahaman Taktik: Pengenalan ruang (*spatial awareness*), transisi menyerang-bertahan, pemosisian badan, dan kecepatan mengambil keputusan.',
                            '3. Kapasitas Fisik Terukur: Tes kelincahan (*illinois test*), akselerasi sprint 20 meter, daya tahan aerobik, dan indeks massa tubuh (BMI).',
                            '4. Karakter & Sikap: Kedisiplinan kehadiran, kemampuan kepemimpinan (*leadership*), respek kepada rekan setim serta wasit, dan daya juang di bawah tekanan.',
                        ],
                        'quote' => [
                            'text' => 'Data tidak berbohong. Dengan rapor digital, pelatih tahu persis pemain mana yang membutuhkan bimbingan ekstra pada sentuhan pertama dan siapa yang siap diorbitkan ke kompetisi lebih tinggi.',
                            'author' => 'Kepala Akademi Sepak Bola Jakarta',
                        ],
                    ],
                    [
                        'id' => 'sinergi-wali-murid',
                        'heading' => 'Membangun Komunikasi Sehat dengan Orang Tua',
                        'paragraphs' => [
                            'Salah satu tantangan terbesar di sekolah sepak bola adalah ekspektasi berlebih dari orang tua yang sering kali tidak selaras dengan perkembangan aktual anak. Dengan adanya rapor digital, wali murid dapat mengakses grafik perkembangan secara mandiri lewat smartphone.',
                            'Catatan berkala dari pelatih memberikan pemahaman yang obyektif dan solutif. Orang tua dapat mengetahui aspek apa yang perlu didukung di rumah—mulai dari kedisiplinan istirahat hingga latihan dasar mandiri bersama keluarga.',
                        ],
                    ],
                    [
                        'id' => 'paspor-karier',
                        'heading' => 'Paspor Digital Menuju Level Elit',
                        'paragraphs' => [
                            'Ketika seorang siswa hendak mengikuti seleksi di akademi profesional, pemusatan latihan daerah (PPLP/SKO), atau seleksi tim nasional, data rapor digital LTS berfungsi sebagai sertifikat portofolio yang tervalidasi.',
                            'LTS memastikan setiap bakat sepak bola usia dini di tanah air memiliki kesempatan yang adil untuk terpantau dan berkembang secara optimal menuju panggung sepak bola profesional masa depan.',
                        ],
                    ],
                ],
                'tags' => ['Rapor Digital', 'Manajemen SSB', 'Teknologi Olahraga', 'Data Sepak Bola', 'Pembinaan Usia Dini', 'LTS Portal'],
                'related_ids' => [1, 2],
            ],
        ];
    }

    /**
     * Find an article by ID or slug.
     */
    public static function find(string | int $identifier): ?array
    {
        $articles = self::all();

        // Support string numeric or int ID
        if (is_numeric($identifier)) {
            $id = (int) $identifier;
            foreach ($articles as $article) {
                if ($article['id'] === $id) {
                    return $article;
                }
            }
        }

        // Support slug matching
        $slug = strtolower(trim((string) $identifier));
        foreach ($articles as $article) {
            if ($article['slug'] === $slug) {
                return $article;
            }
        }

        // Support slug prefix / partial alias
        if (str_contains($slug, 'championship') || str_contains($slug, 'pendaftaran') || str_contains($slug, 'turnamen')) {
            return $articles[0];
        }

        if (str_contains($slug, 'nutrisi') || str_contains($slug, 'pola-latihan') || str_contains($slug, 'grassroots')) {
            return $articles[1];
        }

        if (str_contains($slug, 'rapor') || str_contains($slug, 'modernisasi') || str_contains($slug, 'digital')) {
            return $articles[2];
        }

        return $articles[0] ?? null;
    }

    /**
     * Get related articles for a given article ID or slug.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function related(string | int $identifier, int $limit = 2): array
    {
        $current = self::find($identifier);
        $articles = self::all();

        if (! $current) {
            return array_slice($articles, 0, $limit);
        }

        $related = [];
        $currentId = $current['id'];

        // Prefer explicitly linked related_ids
        $targetIds = $current['related_ids'] ?? [];
        foreach ($targetIds as $tid) {
            foreach ($articles as $art) {
                if ($art['id'] === $tid) {
                    $related[] = $art;

                    break;
                }
            }
        }

        // Fallback if needed
        if (count($related) < $limit) {
            foreach ($articles as $art) {
                if ($art['id'] !== $currentId && ! in_array($art, $related, true)) {
                    $related[] = $art;
                    if (count($related) >= $limit) {
                        break;
                    }
                }
            }
        }

        return array_slice($related, 0, $limit);
    }
}
