<?php

namespace Database\Seeders;

use App\Enums\CmsPublicationStatus;
use App\Models\Banner;
use App\Models\LtsUser;
use App\Models\NewsArticle;
use App\Models\NewsArticleView;
use App\Models\NewsCategory;
use App\Models\Page;
use App\Models\Sponsor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use RuntimeException;

class LtsCmsDemoContentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The LTS CMS demo seeder may only run in local or testing environments.');
        }

        $categories = $this->seedCategories();

        $author = LtsUser::query()->where('email', 'lts@gmail.com')->first();

        $this->seedArticles($categories, $author);
        $this->seedPages();
        $this->seedBanners();
        $this->seedSponsors();
    }

    /** @return array<string, NewsCategory> */
    private function seedCategories(): array
    {
        $categories = [];

        foreach ([
            'kompetisi-liga' => [
                'name' => 'Kompetisi & Liga',
                'description' => 'Kabar kompetisi usia muda, kalender pertandingan, dan aktivitas liga.',
            ],
            'pembinaan-akademi' => [
                'name' => 'Pembinaan Akademi',
                'description' => 'Cerita tentang latihan, kurikulum, dan perkembangan pemain muda.',
            ],
            'kisah-pemain' => [
                'name' => 'Kisah Pemain',
                'description' => 'Cerita inspiratif tentang proses belajar dan kerja sama di lapangan.',
            ],
            'kabar-lapangan' => [
                'name' => 'Kabar Lapangan',
                'description' => 'Informasi kegiatan dan suasana sepak bola akar rumput.',
            ],
        ] as $slug => $attributes) {
            $categories[$slug] = NewsCategory::query()->firstOrCreate(
                ['slug' => $slug],
                [...$attributes, 'is_active' => true],
            );
        }

        return $categories;
    }

    /** @param array<string, NewsCategory> $categories */
    private function seedArticles(array $categories, ?LtsUser $author): void
    {
        $articles = [
            [
                'slug' => 'pekan-pembuka-kompetisi-remaja',
                'title' => 'Pekan Pembuka Kompetisi Remaja Hadirkan Persaingan Sehat',
                'category' => 'kompetisi-liga',
                'excerpt' => 'Kompetisi memberi pemain muda ruang untuk menguji hasil latihan, belajar mengambil keputusan, dan tumbuh bersama tim.',
                'paragraphs' => [
                    'Hari pertandingan menjadi bagian penting dari perjalanan pemain muda. Di lapangan, mereka belajar menerapkan kebiasaan latihan, membaca permainan, dan tetap menghargai lawan.',
                    'Bagi pelatih dan keluarga, proses yang terlihat sepanjang pertandingan sama berharganya dengan hasil akhir. Keberanian meminta bola, disiplin menjaga posisi, dan sikap setelah kehilangan bola adalah kemajuan yang patut diperhatikan.',
                    'Artikel ini merupakan konten simulasi untuk pratinjau CMS, bukan laporan hasil pertandingan tertentu.',
                ],
                'author_display_name' => 'Tim Redaksi Liga TopSkor',
                'author_role' => 'Liputan Kompetisi & Pembinaan',
                'hero_caption' => 'Suasana kompetisi sepak bola usia muda dalam ilustrasi materi editorial Liga TopSkor.',
                'stats' => [
                    ['value' => 'Kerja sama', 'label' => 'Fokus permainan'],
                    ['value' => 'Fair play', 'label' => 'Nilai kompetisi'],
                    ['value' => 'Usia muda', 'label' => 'Tahap pembinaan'],
                ],
                'key_takeaways' => [
                    'Kompetisi memberi pemain kesempatan menerapkan kebiasaan yang mereka pelajari saat latihan.',
                    'Kemajuan pemain juga terlihat dari komunikasi, disiplin posisi, dan respons setelah kehilangan bola.',
                    'Materi ini merupakan simulasi editorial, bukan laporan pertandingan atau pengumuman resmi.',
                ],
                'sections' => [
                    ['heading' => 'Hari pertandingan sebagai ruang belajar', 'paragraphs' => ['Hari pertandingan menjadi bagian penting dari perjalanan pemain muda. Di lapangan, mereka belajar menerapkan kebiasaan latihan, membaca permainan, dan tetap menghargai lawan.']],
                    ['heading' => 'Proses yang terlihat di lapangan', 'paragraphs' => ['Bagi pelatih dan keluarga, proses yang terlihat sepanjang pertandingan sama berharganya dengan hasil akhir. Keberanian meminta bola, disiplin menjaga posisi, dan sikap setelah kehilangan bola adalah kemajuan yang patut diperhatikan.'], 'quote_text' => 'Perkembangan pemain terlihat dari keputusan kecil yang mereka ambil bersama tim.', 'quote_author' => 'Catatan redaksi'],
                    ['heading' => 'Catatan untuk pembaca', 'paragraphs' => ['Artikel ini merupakan konten simulasi untuk pratinjau CMS, bukan laporan hasil pertandingan tertentu.']],
                ],
                'tags' => ['Kompetisi Usia Muda', 'Sportivitas', 'Pembinaan', 'Liga TopSkor'],
                'status' => CmsPublicationStatus::Published,
                'published_at' => now()->subDays(5),
                'image' => 'match-hero.png',
                'alt_text' => 'Pemain akademi berebut bola dalam pertandingan sepak bola sore hari',
                'seo_title' => 'Pekan Pembuka Kompetisi Remaja | Liga TopSkor',
                'seo_description' => 'Cerita simulasi tentang semangat kompetisi dan pembinaan pemain muda di Liga TopSkor.',
            ],
            [
                'slug' => 'latihan-kecil-kebiasaan-besar',
                'title' => 'Latihan Kecil, Kebiasaan Besar: Fondasi Pemain Muda',
                'category' => 'pembinaan-akademi',
                'excerpt' => 'Perkembangan pemain dibangun dari rutinitas yang konsisten, umpan sederhana, komunikasi, dan keberanian mencoba lagi.',
                'paragraphs' => [
                    'Kemampuan bermain tidak tumbuh dalam satu sesi. Pemain muda berkembang melalui latihan yang terarah, pengulangan yang cukup, dan umpan balik yang mudah dipahami.',
                    'Latihan kelompok kecil membantu setiap pemain lebih sering menyentuh bola dan mengambil keputusan. Pelatih dapat memberi tantangan bertahap agar teknik, pemahaman ruang, dan rasa percaya diri berkembang bersama.',
                    'Konsistensi juga terlihat di luar lapangan: datang tepat waktu, menjaga perlengkapan, mendengarkan instruksi, dan mendukung teman satu tim.',
                    'Artikel ini adalah materi editorial contoh untuk pratinjau CMS.',
                ],
                'author_display_name' => 'Tim Pembinaan Liga TopSkor',
                'author_role' => 'Pengembangan Pemain Muda',
                'hero_caption' => 'Pelatih dan pemain berdiskusi sebagai bagian dari sesi latihan kelompok.',
                'stats' => [
                    ['value' => 'Konsisten', 'label' => 'Kunci latihan'],
                    ['value' => 'Kelompok kecil', 'label' => 'Format latihan'],
                    ['value' => 'Bertahap', 'label' => 'Proses belajar'],
                ],
                'key_takeaways' => [
                    'Latihan yang terarah dan umpan balik sederhana membantu pemain memahami tujuan setiap kegiatan.',
                    'Kelompok kecil memberi pemain lebih banyak kesempatan menyentuh bola dan mengambil keputusan.',
                    'Kebiasaan baik mencakup kedisiplinan, kesiapan, dan dukungan kepada rekan satu tim.',
                ],
                'sections' => [
                    ['heading' => 'Perkembangan dibangun dari rutinitas', 'paragraphs' => ['Kemampuan bermain tidak tumbuh dalam satu sesi. Pemain muda berkembang melalui latihan yang terarah, pengulangan yang cukup, dan umpan balik yang mudah dipahami.']],
                    ['heading' => 'Lebih banyak kesempatan mengambil keputusan', 'paragraphs' => ['Latihan kelompok kecil membantu setiap pemain lebih sering menyentuh bola dan mengambil keputusan. Pelatih dapat memberi tantangan bertahap agar teknik, pemahaman ruang, dan rasa percaya diri berkembang bersama.'], 'quote_text' => 'Latihan yang baik memberi setiap pemain kesempatan untuk mencoba, belajar, lalu mencoba kembali.', 'quote_author' => 'Tim Pembinaan Liga TopSkor'],
                    ['heading' => 'Kebiasaan baik di dalam dan luar lapangan', 'paragraphs' => ['Konsistensi juga terlihat di luar lapangan: datang tepat waktu, menjaga perlengkapan, mendengarkan instruksi, dan mendukung teman satu tim.', 'Artikel ini adalah materi editorial contoh untuk pratinjau CMS.']],
                ],
                'tags' => ['Latihan Sepak Bola', 'Pemain Muda', 'Kebiasaan Positif', 'Pembinaan Akademi'],
                'status' => CmsPublicationStatus::Published,
                'published_at' => now()->subDays(3),
                'image' => 'team-huddle.png',
                'alt_text' => 'Pelatih memberi arahan kepada pemain muda sebelum sesi latihan',
                'seo_title' => 'Kebiasaan Latihan Pemain Muda | Liga TopSkor',
                'seo_description' => 'Materi simulasi tentang rutinitas latihan dan pembinaan sepak bola usia muda.',
            ],
            [
                'slug' => 'kebersamaan-tim-mengubah-pertandingan',
                'title' => 'Kebersamaan Tim Mengubah Arah Pertandingan',
                'category' => 'kisah-pemain',
                'excerpt' => 'Sepak bola mengajarkan pemain untuk saling percaya, berkomunikasi, dan kembali bekerja sebagai tim setelah momen sulit.',
                'paragraphs' => [
                    'Dalam sebuah simulasi pertandingan, sebuah tim tertinggal lebih dulu dan mulai kehilangan ketenangan. Kapten mengajak teman-temannya kembali fokus pada hal sederhana: menjaga jarak antarpemain dan saling memberi pilihan umpan.',
                    'Perubahan sikap itu membuat permainan kembali teratur. Para pemain mulai bergerak untuk membantu, bukan menunggu bola datang. Mereka belajar bahwa respons setelah kesalahan sering kali menentukan kualitas sebuah tim.',
                    'Cerita ini bersifat ilustratif dan tidak merujuk pada klub atau pertandingan nyata.',
                ],
                'author_display_name' => 'Tim Redaksi Liga TopSkor',
                'author_role' => 'Cerita & Inspirasi Pemain',
                'hero_caption' => 'Momen kebersamaan tim sebelum kembali melanjutkan pertandingan.',
                'stats' => [
                    ['value' => 'Komunikasi', 'label' => 'Awal perubahan'],
                    ['value' => 'Saling bantu', 'label' => 'Kebiasaan tim'],
                    ['value' => 'Tetap tenang', 'label' => 'Respons pemain'],
                ],
                'key_takeaways' => [
                    'Komunikasi membantu pemain menjaga bentuk tim saat menghadapi situasi sulit.',
                    'Saling memberi pilihan umpan membuat pemain bergerak untuk membantu rekan.',
                    'Cerita ini bersifat ilustratif dan tidak mengacu pada klub atau pertandingan tertentu.',
                ],
                'sections' => [
                    ['heading' => 'Menata kembali permainan', 'paragraphs' => ['Dalam sebuah simulasi pertandingan, sebuah tim tertinggal lebih dulu dan mulai kehilangan ketenangan. Kapten mengajak teman-temannya kembali fokus pada hal sederhana: menjaga jarak antarpemain dan saling memberi pilihan umpan.']],
                    ['heading' => 'Saling membantu setelah momen sulit', 'paragraphs' => ['Perubahan sikap itu membuat permainan kembali teratur. Para pemain mulai bergerak untuk membantu, bukan menunggu bola datang. Mereka belajar bahwa respons setelah kesalahan sering kali menentukan kualitas sebuah tim.'], 'quote_text' => 'Kerja sama dimulai saat setiap pemain tetap berusaha membantu setelah terjadi kesalahan.', 'quote_author' => 'Catatan redaksi'],
                    ['heading' => 'Sebuah cerita ilustratif', 'paragraphs' => ['Cerita ini bersifat ilustratif dan tidak merujuk pada klub atau pertandingan nyata.']],
                ],
                'tags' => ['Kerja Sama Tim', 'Sepak Bola Usia Muda', 'Komunikasi', 'Sportivitas'],
                'status' => CmsPublicationStatus::Published,
                'published_at' => now()->subDay(),
                'image' => 'team-huddle.png',
                'alt_text' => 'Pemain muda berkumpul dan menyemangati rekan setim di pinggir lapangan',
                'seo_title' => 'Kerja Sama Tim dalam Sepak Bola Usia Muda',
                'seo_description' => 'Cerita ilustratif tentang komunikasi, ketenangan, dan kerja sama pemain muda.',
            ],
            [
                'slug' => 'orang-tua-mendukung-proses-pemain-muda',
                'title' => 'Dukungan Orang Tua Membantu Pemain Muda Menikmati Proses',
                'category' => 'pembinaan-akademi',
                'excerpt' => 'Dukungan keluarga yang positif membantu anak belajar dari latihan dan pertandingan tanpa terbebani hasil semata.',
                'paragraphs' => [
                    'Perjalanan pemain muda berlangsung dari banyak pengalaman kecil: hadir latihan, mencoba keterampilan baru, bekerja sama, dan bangkit setelah melakukan kesalahan.',
                    'Orang tua dapat mendukung proses dengan memberi ruang bagi anak untuk bercerita, menghargai usaha, serta berkomunikasi dengan pelatih secara terbuka.',
                    'Artikel ini merupakan materi simulasi editorial untuk pratinjau CMS Liga TopSkor.',
                ],
                'author_display_name' => 'Tim Pembinaan Liga TopSkor',
                'author_role' => 'Pendampingan Pemain Muda',
                'hero_caption' => 'Pelatih dan pemain berdiskusi sebagai ilustrasi dukungan dalam proses pembinaan.',
                'stats' => [
                    ['value' => 'Apresiasi usaha', 'label' => 'Dukungan positif'],
                    ['value' => 'Komunikasi', 'label' => 'Kerja sama keluarga dan pelatih'],
                ],
                'key_takeaways' => [
                    'Hargai usaha dan keberanian anak untuk terus belajar.',
                    'Beri anak kesempatan menyampaikan pengalaman dan perasaannya.',
                    'Jalin komunikasi yang terbuka dengan pelatih.',
                ],
                'sections' => [
                    ['heading' => 'Dukung proses belajar anak', 'paragraphs' => ['Perjalanan pemain muda berlangsung dari banyak pengalaman kecil: hadir latihan, mencoba keterampilan baru, bekerja sama, dan bangkit setelah melakukan kesalahan.']],
                    ['heading' => 'Bangun komunikasi yang positif', 'paragraphs' => ['Orang tua dapat mendukung proses dengan memberi ruang bagi anak untuk bercerita, menghargai usaha, serta berkomunikasi dengan pelatih secara terbuka.']],
                    ['heading' => 'Catatan redaksi', 'paragraphs' => ['Artikel ini merupakan materi simulasi editorial untuk pratinjau CMS Liga TopSkor.']],
                ],
                'tags' => ['Pemain Muda', 'Peran Orang Tua', 'Pembinaan Akademi'],
                'status' => CmsPublicationStatus::Published,
                'published_at' => now()->subHours(12),
                'image' => 'team-huddle.png',
                'alt_text' => 'Pelatih dan pemain muda berdiskusi di lapangan',
                'seo_title' => 'Dukungan Orang Tua untuk Pemain Muda | Liga TopSkor',
                'seo_description' => 'Materi simulasi tentang dukungan keluarga dalam perjalanan sepak bola pemain muda.',
            ],
            [
                'slug' => 'sportivitas-dimulai-dari-hal-sederhana',
                'title' => 'Sportivitas Dimulai dari Hal Sederhana di Lapangan',
                'category' => 'kabar-lapangan',
                'excerpt' => 'Menghormati lawan, mendengarkan wasit, dan membantu rekan adalah kebiasaan penting dalam sepak bola usia muda.',
                'paragraphs' => [
                    'Sepak bola memberi pemain kesempatan belajar menghormati aturan dan orang-orang di sekitarnya. Sikap tersebut tampak sebelum, selama, dan setelah pertandingan.',
                    'Memberi salam kepada lawan, menerima keputusan wasit, dan membantu pemain yang terjatuh merupakan contoh sederhana sportivitas yang bisa dipraktikkan setiap pekan.',
                    'Artikel ini adalah konten contoh dan tidak merujuk pada pertandingan tertentu.',
                ],
                'author_display_name' => 'Tim Redaksi Liga TopSkor',
                'author_role' => 'Kabar Lapangan',
                'hero_caption' => 'Pemain muda berlatih di lapangan sebagai ilustrasi nilai sportivitas.',
                'stats' => [
                    ['value' => 'Menghormati lawan', 'label' => 'Sikap sebelum bertanding'],
                    ['value' => 'Menerima keputusan', 'label' => 'Sikap selama pertandingan'],
                ],
                'key_takeaways' => [
                    'Sportivitas bisa dipraktikkan melalui kebiasaan sederhana.',
                    'Pemain belajar menghormati lawan, rekan, dan perangkat pertandingan.',
                ],
                'sections' => [
                    ['heading' => 'Belajar menghormati semua pihak', 'paragraphs' => ['Sepak bola memberi pemain kesempatan belajar menghormati aturan dan orang-orang di sekitarnya. Sikap tersebut tampak sebelum, selama, dan setelah pertandingan.']],
                    ['heading' => 'Kebiasaan kecil yang berarti', 'paragraphs' => ['Memberi salam kepada lawan, menerima keputusan wasit, dan membantu pemain yang terjatuh merupakan contoh sederhana sportivitas yang bisa dipraktikkan setiap pekan.']],
                    ['heading' => 'Catatan redaksi', 'paragraphs' => ['Artikel ini adalah konten contoh dan tidak merujuk pada pertandingan tertentu.']],
                ],
                'tags' => ['Sportivitas', 'Sepak Bola Usia Muda', 'Kabar Lapangan'],
                'status' => CmsPublicationStatus::Published,
                'published_at' => now()->subHours(6),
                'image' => 'match-hero.png',
                'alt_text' => 'Pemain muda mengikuti latihan sepak bola di lapangan',
                'seo_title' => 'Sportivitas Sepak Bola Usia Muda | Liga TopSkor',
                'seo_description' => 'Contoh kebiasaan sportivitas yang dapat ditanamkan dalam sepak bola usia muda.',
            ],
            [
                'slug' => 'mengenal-format-kompetisi-berjenjang',
                'title' => 'Mengenal Format Kompetisi Berjenjang',
                'category' => 'kompetisi-liga',
                'excerpt' => 'Draf panduan ringkas untuk membantu keluarga memahami tahapan kompetisi dan informasi yang perlu disiapkan.',
                'paragraphs' => [
                    'Kompetisi berjenjang membantu pemain mendapatkan tantangan yang sesuai dengan usia dan tahap perkembangannya.',
                    'Informasi kelompok umur, jadwal, regulasi, dan persyaratan administrasi pada setiap musim akan diumumkan melalui kanal resmi penyelenggara.',
                ],
                'author_display_name' => 'Tim Informasi Liga TopSkor',
                'author_role' => 'Panduan Kompetisi',
                'hero_caption' => 'Ilustrasi suasana pertandingan antarakademi untuk materi panduan kompetisi.',
                'stats' => [
                    ['value' => 'Kelompok umur', 'label' => 'Tahapan kompetisi'],
                    ['value' => 'Kanal resmi', 'label' => 'Sumber informasi'],
                ],
                'key_takeaways' => [
                    'Tantangan kompetisi perlu disesuaikan dengan usia dan tahap perkembangan pemain.',
                    'Jadwal dan regulasi mengikuti informasi resmi yang berlaku pada musim berjalan.',
                ],
                'sections' => [
                    ['heading' => 'Kompetisi sesuai tahap perkembangan', 'paragraphs' => ['Kompetisi berjenjang membantu pemain mendapatkan tantangan yang sesuai dengan usia dan tahap perkembangannya.']],
                    ['heading' => 'Periksa informasi resmi sebelum mendaftar', 'paragraphs' => ['Informasi kelompok umur, jadwal, regulasi, dan persyaratan administrasi pada setiap musim akan diumumkan melalui kanal resmi penyelenggara.']],
                ],
                'tags' => ['Panduan Kompetisi', 'Kelompok Umur', 'Informasi Liga'],
                'status' => CmsPublicationStatus::Draft,
                'published_at' => null,
                'image' => 'match-hero.png',
                'alt_text' => 'Suasana pertandingan sepak bola antarakademi',
                'seo_title' => null,
                'seo_description' => null,
            ],
            [
                'slug' => 'catatan-di-balik-sesi-latihan',
                'title' => 'Catatan di Balik Sesi Latihan',
                'category' => 'kabar-lapangan',
                'excerpt' => 'Arsip konten contoh yang menggambarkan persiapan sederhana sebelum pemain memasuki lapangan.',
                'paragraphs' => [
                    'Pemeriksaan perlengkapan, pemanasan, dan percakapan singkat sebelum latihan membantu pemain datang dengan fokus.',
                    'Konten arsip ini disediakan sebagai contoh variasi status publikasi di dashboard CMS.',
                ],
                'author_display_name' => 'Tim Redaksi Liga TopSkor',
                'author_role' => 'Catatan Lapangan',
                'hero_caption' => 'Pemain dan pelatih mempersiapkan sesi latihan dalam ilustrasi konten arsip.',
                'stats' => [
                    ['value' => 'Perlengkapan', 'label' => 'Pemeriksaan awal'],
                    ['value' => 'Pemanasan', 'label' => 'Persiapan fisik'],
                ],
                'key_takeaways' => [
                    'Pemeriksaan perlengkapan dan pemanasan membantu pemain memulai sesi dengan lebih siap.',
                    'Konten ini berstatus arsip dan hanya menjadi contoh data CMS.',
                ],
                'sections' => [
                    ['heading' => 'Persiapan sebelum memasuki lapangan', 'paragraphs' => ['Pemeriksaan perlengkapan, pemanasan, dan percakapan singkat sebelum latihan membantu pemain datang dengan fokus.']],
                    ['heading' => 'Contoh konten arsip', 'paragraphs' => ['Konten arsip ini disediakan sebagai contoh variasi status publikasi di dashboard CMS.']],
                ],
                'tags' => ['Persiapan Latihan', 'Kabar Lapangan', 'Arsip CMS'],
                'status' => CmsPublicationStatus::Archived,
                'published_at' => now()->subMonths(2),
                'image' => 'team-huddle.png',
                'alt_text' => 'Pemain dan pelatih bersiap memulai sesi latihan sepak bola',
                'seo_title' => null,
                'seo_description' => null,
            ],
        ];

        foreach ($articles as $articleData) {
            $article = NewsArticle::query()->updateOrCreate(
                ['slug' => $articleData['slug']],
                [
                    'news_category_id' => $categories[$articleData['category']]->getKey(),
                    'author_id' => $author?->getKey(),
                    'author_display_name' => $articleData['author_display_name'] ?? null,
                    'author_role' => $articleData['author_role'] ?? null,
                    'title' => $articleData['title'],
                    'excerpt' => $articleData['excerpt'],
                    'content' => $this->richContent(...$articleData['paragraphs']),
                    'content_sections' => collect($articleData['sections'] ?? [])->map(fn (array $section): array => [
                        'heading' => $section['heading'],
                        'body' => $this->richContent(...$section['paragraphs']),
                        'quote_text' => $section['quote_text'] ?? null,
                        'quote_author' => $section['quote_author'] ?? null,
                    ])->all(),
                    'stats' => $articleData['stats'] ?? [],
                    'key_takeaways' => $articleData['key_takeaways'] ?? [],
                    'tags' => $articleData['tags'] ?? [],
                    'status' => $articleData['status'],
                    'published_at' => $articleData['published_at'],
                    'hero_alt_text' => $articleData['alt_text'],
                    'hero_caption' => $articleData['hero_caption'] ?? null,
                    'seo_title' => $articleData['seo_title'],
                    'seo_description' => $articleData['seo_description'],
                ],
            );

            $this->attachMediaIfMissing($article, 'hero', $articleData['image']);
            $this->seedArticleViews($article);
        }
    }

    private function seedArticleViews(NewsArticle $article): void
    {
        if ($article->status !== CmsPublicationStatus::Published) {
            return;
        }

        [$recentViews, $olderViews] = match ($article->slug) {
            'pekan-pembuka-kompetisi-remaja' => [32, 70],
            'latihan-kecil-kebiasaan-besar' => [54, 42],
            'kebersamaan-tim-mengubah-pertandingan' => [93, 51],
            'orang-tua-mendukung-proses-pemain-muda' => [30, 15],
            'sportivitas-dimulai-dari-hal-sederhana' => [41, 10],
            default => [0, 0],
        };

        $publishedAt = $article->published_at;
        $publicationAgeMinutes = max(1, (int) now()->diffInMinutes($publishedAt));
        $publicationAgeHours = (int) now()->diffInHours($publishedAt);
        $recentWindowMinutes = max(1, min(23 * 60, $publicationAgeMinutes));
        $olderWindowHours = min(167, $publicationAgeHours);

        if ($olderWindowHours < 25) {
            $olderViews = 0;
        }

        for ($index = 1; $index <= $recentViews + $olderViews; $index++) {
            $isRecent = $index <= $recentViews;
            $sequence = $isRecent ? $index : $index - $recentViews;
            $visitorHash = hash('sha256', $article->slug . ':demo-reader:' . $index);
            $viewedAt = $isRecent
                ? now()->subMinutes(1 + (($sequence * 29) % $recentWindowMinutes))
                : now()->subHours(25 + (($sequence * 37) % ($olderWindowHours - 24)));

            NewsArticleView::query()->updateOrCreate(
                [
                    'news_article_id' => $article->getKey(),
                    'visitor_hash' => $visitorHash,
                ],
                ['viewed_at' => $viewedAt],
            );
        }
    }

    private function seedPages(): void
    {
        $pages = [
            [
                'slug' => 'tentang-liga-top-skor',
                'title' => 'Tentang Liga TopSkor',
                'excerpt' => 'Panggung pembinaan yang mendorong pemain muda belajar, bertanding, dan berkembang.',
                'paragraphs' => [
                    'Liga TopSkor menghadirkan ruang kompetisi bagi pemain muda untuk mengembangkan kemampuan sepak bola sekaligus membangun karakter.',
                    'Setiap kegiatan pembinaan mendorong pemain untuk menghargai proses, bekerja sama, dan menjaga sportivitas. Pelatih, keluarga, klub, dan penyelenggara berperan bersama dalam menciptakan lingkungan yang positif.',
                    'Informasi program dan kalender kompetisi dapat berubah mengikuti pengumuman resmi pada setiap musim.',
                ],
                'status' => CmsPublicationStatus::Published,
                'published_at' => now()->subMonth(),
                'seo_title' => 'Tentang Liga TopSkor',
                'seo_description' => 'Kenali pendekatan Liga TopSkor dalam kompetisi dan pembinaan sepak bola usia muda.',
            ],
            [
                'slug' => 'format-kompetisi-usia-muda',
                'title' => 'Format Kompetisi Usia Muda',
                'excerpt' => 'Gambaran umum tentang tahapan kompetisi, prinsip permainan, dan informasi musim.',
                'paragraphs' => [
                    'Kompetisi disusun agar pemain memperoleh pengalaman bertanding yang sesuai dengan tahap perkembangannya.',
                    'Kelompok umur, format pertandingan, jadwal, dan regulasi mengikuti ketentuan resmi yang diumumkan untuk musim berjalan. Klub dan keluarga diharapkan memeriksa informasi terbaru sebelum mengikuti kegiatan.',
                    'Halaman ini merupakan konten contoh untuk pratinjau CMS. Lengkapi rincian resmi sebelum halaman digunakan sebagai sumber informasi publik.',
                ],
                'status' => CmsPublicationStatus::Published,
                'published_at' => now()->subWeeks(2),
                'seo_title' => 'Format Kompetisi Usia Muda | Liga TopSkor',
                'seo_description' => 'Gambaran umum format kompetisi dan prinsip pembinaan pemain muda.',
            ],
            [
                'slug' => 'informasi-kontak',
                'title' => 'Informasi Kontak',
                'excerpt' => 'Draf halaman untuk informasi layanan klub dan penyelenggara.',
                'paragraphs' => [
                    'Untuk pertanyaan tentang pendaftaran, jadwal, atau kerja sama, silakan hubungi kanal resmi Liga TopSkor yang akan dicantumkan di sini.',
                    'Halaman ini masih berupa draf. Perbarui alamat surel dan nomor layanan resmi sebelum menerbitkannya.',
                ],
                'status' => CmsPublicationStatus::Draft,
                'published_at' => null,
                'seo_title' => null,
                'seo_description' => null,
            ],
        ];

        foreach ($pages as $pageData) {
            Page::query()->firstOrCreate(
                ['slug' => $pageData['slug']],
                [
                    'title' => $pageData['title'],
                    'excerpt' => $pageData['excerpt'],
                    'content' => $this->richContent(...$pageData['paragraphs']),
                    'status' => $pageData['status'],
                    'published_at' => $pageData['published_at'],
                    'seo_title' => $pageData['seo_title'],
                    'seo_description' => $pageData['seo_description'],
                ],
            );
        }
    }

    private function seedBanners(): void
    {
        $banners = [
            [
                'title' => 'Panggung untuk Generasi Berikutnya',
                'subtitle' => 'Setiap latihan adalah langkah. Setiap pertandingan adalah kesempatan untuk berkembang.',
                'alt_text' => 'Pemain muda beradu bola di lapangan saat matahari terbenam',
                'cta_label' => 'Baca berita',
                'cta_url' => '/news',
                'is_active' => true,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonths(3),
                'sort_order' => 1,
                'image' => 'match-hero.png',
            ],
            [
                'title' => 'Bertumbuh Bersama di Lapangan',
                'subtitle' => 'Sepak bola usia muda tentang proses, keberanian, dan kerja sama.',
                'alt_text' => 'Pelatih dan pemain muda berdiskusi sebelum pertandingan',
                'cta_label' => 'Tentang Liga',
                'cta_url' => '/tentang-liga-top-skor',
                'is_active' => true,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonths(3),
                'sort_order' => 2,
                'image' => 'team-huddle.png',
            ],
            [
                'title' => 'Informasi Musim Kompetisi',
                'subtitle' => 'Jadwal dan ketentuan resmi akan diperbarui melalui kanal Liga TopSkor.',
                'alt_text' => 'Pemain akademi mengikuti sesi latihan di lapangan',
                'cta_label' => 'Lihat informasi',
                'cta_url' => '/format-kompetisi-usia-muda',
                'is_active' => false,
                'starts_at' => now()->addDays(7),
                'ends_at' => now()->addMonths(4),
                'sort_order' => 3,
                'image' => 'match-hero.png',
            ],
        ];

        foreach ($banners as $bannerData) {
            $banner = Banner::query()->firstOrCreate(
                ['title' => $bannerData['title']],
                [
                    'subtitle' => $bannerData['subtitle'],
                    'alt_text' => $bannerData['alt_text'],
                    'cta_label' => $bannerData['cta_label'],
                    'cta_url' => $bannerData['cta_url'],
                    'is_active' => $bannerData['is_active'],
                    'starts_at' => $bannerData['starts_at'],
                    'ends_at' => $bannerData['ends_at'],
                    'sort_order' => $bannerData['sort_order'],
                ],
            );

            $this->attachMediaIfMissing($banner, 'image', $bannerData['image']);
        }
    }

    private function seedSponsors(): void
    {
        $sponsors = [
            [
                'name' => 'Nusa Sportwear',
                'description' => 'Mitra fiktif perlengkapan latihan dan pertandingan untuk kebutuhan konten demo.',
                'alt_text' => 'Logo Nusa Sportwear, contoh mitra perlengkapan olahraga',
                'sort_order' => 1,
                'show_in_ecosystem_strip' => false,
                'show_in_sponsors_section' => true,
                'logo' => 'nusa-sportwear.png',
            ],
            [
                'name' => 'Garuda Muda Digital',
                'description' => 'Mitra fiktif layanan digital yang mendukung pengalaman kompetisi usia muda.',
                'alt_text' => 'Logo Garuda Muda Digital, contoh mitra teknologi olahraga',
                'sort_order' => 2,
                'show_in_ecosystem_strip' => false,
                'show_in_sponsors_section' => true,
                'logo' => 'garuda-muda-digital.png',
            ],
            [
                'name' => 'Lapangan Hijau',
                'description' => 'Mitra fiktif fasilitas olahraga untuk keperluan pratinjau CMS.',
                'alt_text' => 'Logo Lapangan Hijau, contoh mitra fasilitas olahraga',
                'sort_order' => 3,
                'show_in_ecosystem_strip' => false,
                'show_in_sponsors_section' => true,
                'logo' => 'lapangan-hijau.png',
            ],
            [
                'name' => 'PSSI',
                'description' => 'Identitas visual pada strip ekosistem landing page.',
                'alt_text' => 'Logo PSSI',
                'sort_order' => 1,
                'show_in_ecosystem_strip' => true,
                'show_in_sponsors_section' => false,
                'logo' => 'pssi.png',
            ],
            [
                'name' => 'BRI Liga 1',
                'description' => 'Identitas visual pada strip ekosistem landing page.',
                'alt_text' => 'Logo BRI Liga 1',
                'sort_order' => 2,
                'show_in_ecosystem_strip' => true,
                'show_in_sponsors_section' => false,
                'logo' => 'bri-liga.svg',
            ],
            [
                'name' => 'Kemenpora',
                'description' => 'Identitas visual pada strip ekosistem landing page.',
                'alt_text' => 'Logo Kemenpora',
                'sort_order' => 3,
                'show_in_ecosystem_strip' => true,
                'show_in_sponsors_section' => false,
                'logo' => 'kemenpora.png',
            ],
            [
                'name' => 'Bina Banua',
                'description' => 'Identitas visual pada strip ekosistem landing page.',
                'alt_text' => 'Logo Bina Banua',
                'sort_order' => 4,
                'show_in_ecosystem_strip' => true,
                'show_in_sponsors_section' => false,
                'logo' => 'bb-logo.png',
            ],
        ];

        foreach ($sponsors as $sponsorData) {
            $sponsor = Sponsor::query()->firstOrCreate(
                ['name' => $sponsorData['name']],
                [
                    'website_url' => null,
                    'description' => $sponsorData['description'],
                    'alt_text' => $sponsorData['alt_text'],
                    'is_active' => true,
                    'show_in_ecosystem_strip' => $sponsorData['show_in_ecosystem_strip'],
                    'show_in_sponsors_section' => $sponsorData['show_in_sponsors_section'],
                    'starts_at' => now()->subMonth(),
                    'ends_at' => now()->addYear(),
                    'sort_order' => $sponsorData['sort_order'],
                ],
            );

            $this->attachMediaIfMissing($sponsor, 'logo', $sponsorData['logo']);
        }
    }

    /** @param list<string> $paragraphs
     * @return array<string, mixed>
     */
    private function richContent(string ...$paragraphs): array
    {
        return [
            'type' => 'doc',
            'content' => array_map(
                static fn (string $paragraph): array => [
                    'type' => 'paragraph',
                    'content' => [['type' => 'text', 'text' => $paragraph]],
                ],
                $paragraphs,
            ),
        ];
    }

    private function attachMediaIfMissing(NewsArticle | Banner | Sponsor $record, string $collection, string $fileName): void
    {
        $existingMedia = $record->getFirstMedia($collection);

        if ($existingMedia !== null) {
            $legacyDemoLogos = [
                'nusa-sportwear.svg',
                'garuda-muda-digital.svg',
                'lapangan-hijau.svg',
            ];

            if (! $record instanceof Sponsor || ! in_array($existingMedia->file_name, $legacyDemoLogos, true)) {
                return;
            }

            $existingMedia->delete();
        }

        $demoMediaPath = database_path('seeders/cms_demo_media/' . $fileName);
        $landingMediaPath = public_path('images/landing/' . $fileName);
        $path = File::exists($demoMediaPath) ? $demoMediaPath : $landingMediaPath;

        if (! File::exists($path)) {
            throw new RuntimeException("The LTS CMS demo media asset [{$fileName}] is missing.");
        }

        $record->addMedia($path)
            ->preservingOriginal()
            ->usingFileName($fileName)
            ->toMediaCollection($collection);
    }
}
