# PRD — Liga Top Skor

**Snapshot source:** 24 Oktober 2026. Bagian Finance/BTN diperbarui terhadap route, model, service, dan migration terbaru; status database/deployment live tidak diverifikasi.
**Acuan:** route, resource Filament, service, model, migrasi, dan test. Dokumen ini menjelaskan perilaku yang ada; rencana lama bukan fitur aktif.

## 1. Produk dan kanal

Liga Top Skor adalah platform multi-tenant untuk pengelolaan akademi sepak bola (tenant SSB). Panel Platform mengelola tenant dan pengguna platform. Panel tenant berbasis Filament mengelola operasional Akademi. REST API v1 menyediakan autentikasi dan fungsi PWA untuk siswa, pelatih, serta pegawai. Admin dapat memperoleh token serta melewati middleware pada endpoint shared dan path Employee. Aksi Employee tetap memerlukan identitas Employee atau permission; endpoint Marketplace shared juga memerlukan buyer Student/Coach. Setiap data operasional terikat tenant; `platform_users` terpisah dari `users` tenant.

## 2. Pengguna dan akses

| Aktor | Identitas | Akses berjalan |
|---|---|---|
| Superadmin | `platform_users` | Panel Platform |
| Admin | `users` dengan role `admin` | Seluruh panel tenant; API shared dan path Employee tersedia sesuai pemeriksaan actor/permission |
| Pelatih | Employee + CoachProfile + role `pelatih` | Panel tenant sesuai permission dan scope, PWA Coach |
| Pegawai/official | Employee + role custom | Panel tenant sesuai permission, PWA Employee |
| Siswa | Student yang terhubung ke User + role `siswa` | PWA Student dan data miliknya |
| Wali | `student_guardians` | Data kontak; tidak memiliki login mandiri |

User bisa mempunyai beberapa role. Permission panel berasal dari gabungan role; akses record tetap dibatasi tenant, kepemilikan, dan assignment. `active_actor` diperlukan ketika satu akun mempunyai lebih dari satu konteks PWA. Login API menerima email, username, atau NISN siswa yang terhubung, serta password. Rincian ada di [Role & Channel Matrix](ROLE_CHANNEL_MATRIX.md).

## 3. Profil Akademi dan konten awal

Halaman Profil Akademi berisi identitas (nama, kode, pemilik, tanggal berdiri, nama singkat/julukan, deskripsi, logo), alamat utama, kontak admin, pengaturan umum/timezone, dan pengaturan absensi. Alamat utama tenant dipisahkan dari titik absensi. `tenant_locations` menyimpan titik absensi bernama dengan koordinat dan informasi Google Maps; UI mendukung sampai 10 slot. `attendance_settings` menyimpan radius, kewajiban selfie, jam mulai kerja, dan toleransi terlambat. Home Banner menyimpan gambar, deskripsi, urutan, dan status aktif.

## 4. Personel, siswa, dan tim

Employee adalah master pegawai; Coach merupakan Employee dengan `coach_profiles`. Admin dapat membuat/mengimpor akun pegawai dan pelatih, menghubungkan User, mengelola foto serta status. Siswa dapat dibuat/diimpor melalui panel tenant; alur pendaftaran berada pada `students` dengan `registration_status` dan `player_status` terpisah. Admin mereview dan menerima/menolak/menunggu pendaftaran, menghubungkan akun, mengelola data wali, dokumen, foto, dan ekspor. Route REST publik untuk pendaftaran tidak ada.

`age_classes` memetakan kelas umur; `squads` adalah tim reguler. `student_squad_memberships` menyimpan riwayat keanggotaan, sedangkan `coach_squad_assignments` menyimpan penugasan pelatih. Kenaikan tim memakai aturan progresi, preview/eksekusi manual, serta pekerjaan otomatis tahunan pada 1 Januari; riwayat tersimpan di `promotion_runs`. Periode latihan tidak lagi menyimpan `reference_year`; riwayat promosi tidak lagi memiliki FK ke periode latihan.

## 5. Latihan, kalender, dan absensi

Template jadwal mingguan menghasilkan `training_sessions` untuk Squad atau Tournament Team. Sesi aktual menyimpan tanggal, jam, pelatih, lokasi, status, materi/fokus, serta status buka/tutup absensi. Perubahan sesi dilakukan pada sesi; kalender `calendar_events` menyimpan libur/kegiatan. Event yang memengaruhi latihan membatalkan sesi terjadwal dalam rentang tanggal dan mencegah pembuatan sesi baru pada tanggal itu.

Pelatih melakukan check-in/out per sesi; pegawai non-pelatih melakukan absensi harian. GPS divalidasi terhadap titik absensi tenant; selfie mengikuti pengaturan tenant. Siswa mempunyai dua alur: memindai QR sesi atau check-in sesi dengan GPS dan selfie sesuai pengaturan. QR sesi adalah kode 5 digit yang disimpan pada `training_sessions.attendance_qr_code` dan dapat diunduh sebagai gambar. Entri siswa unik per siswa dan sesi, dengan status/source serta metadata lokasi/selfie bila memakai check-in lokasi. Absen mandiri siswa (QR maupun check-in) berstatus `hadir` bila dilakukan sebelum atau tepat pada menit jam mulai sesi dan `terlambat` bila lewat, tanpa toleransi. Selama absensi sesi dibuka, absen mandiri siswa menimpa status `alpa`/`izin`/`sakit` dari pelatih, dan pelatih boleh menimpanya lagi; keduanya dapat saling menimpa sampai absensi ditutup.

## 6. Izin dan kesehatan

Siswa mengajukan izin; pelatih dalam scope tim dapat meninjau, dan admin dapat memutuskan pengajuan berstatus `submitted` maupun `coach_approved`. Tidak ada auto-approve aktif: review pelatih justru mengosongkan `auto_approve_at`. Pegawai dan pelatih mengajukan izin pegawai; admin/aktor berizin menyetujui atau menolak. Jenis izin pegawai disimpan pada permintaan.

Siswa dapat melaporkan cedera berisi kategori, detail, dan foto. Status awal `pending`; pelatih yang menangani tim atau admin meninjau menjadi `approved` atau `rejected`. Penolakan memerlukan catatan; perubahan menghasilkan notifikasi. Model `health_partners` masih ada, tetapi `injury_referrals` tidak dibuat pada migrasi akhir; modul rujukan lama tidak boleh dianggap berjalan.

## 7. Raport, prestasi, turnamen

Raport menyimpan skor rata-rata dan file per siswa/periode; PWA menampilkan file/metadata raport setelah dibuat, sementara payload Student menyembunyikan kolom `average_score`. Prestasi memiliki tipe dan dapat diberi scope; file sertifikat/foto ditangani storage. Turnamen mempunyai tim, roster, pertandingan, serta sesi latihan melalui engine jadwal yang sama. Siswa melihat turnamen yang relevan dengan roster; pelatih melihat scope tugasnya.

## 8. Finance

Jenis tagihan one-time atau berulang, aturan tagihan, override biaya/jatuh tempo, dan beasiswa menjadi input pembuatan tagihan siswa. Siklus berulang mendukung periode kalender atau berbasis tanggal bergabung, sasaran penerima, dan aturan jatuh tempo; setiap tenant dapat memiliki maksimal dua jenis tagihan berulang. `finance_bills` menyimpan `period_key` untuk siklus dan `training_period_id` opsional untuk kaitan periode akademik; migration Oktober 2026 memperkenalkan kembali `period_key` setelah migration September menghapus versi sebelumnya. Nominal, diskon, invoice, periode, dan jatuh tempo disimpan pada tagihan.

Pembayaran manual/offline yang diajukan siswa memakai `POST /api/v1/pwa/student/bills/{bill}/payment-attempts` dengan `payment_method_id`; pembayaran BTN VA memakai endpoint terpisah `POST /api/v1/pwa/student/bills/{bill}/payment`, dan status lokal dibaca melalui `GET /api/v1/pwa/student/bills/{bill}/payment-status`. Pembayaran yang dikonfirmasi berada pada `finance_payments`. Keduanya tidak membuat pembayaran marketplace, yang tetap merupakan alur terpisah.

## 9. Marketplace internal

Kategori, produk, ukuran dasar, varian bernama, ukuran varian, SKU, banyak gambar, stok, favorit, keranjang server-side, QRIS, pesanan, dan item pesanan sudah tersedia. Student/Coach menggunakan endpoint PWA untuk melihat katalog, mencari/filter produk, mengelola favorit/keranjang, membuat dan melihat pesanan, serta membatalkan pesanan milik sendiri yang masih pending. Item pesanan menyimpan snapshot nama, harga, varian/ukuran. Stok dikurangi saat checkout dan dipulihkan saat pembatalan. Petugas panel dengan `marketplace.order.complete` menyelesaikan pesanan dan mencatat metode pembayaran/note. Tidak ada pengiriman atau payment gateway marketplace.

## 10. Komunikasi dan keamanan

Pengumuman bertarget menghasilkan notifikasi per user. Push token dan notifikasi pribadi mempunyai endpoint PWA. Konten tertentu disimpan dalam JSON bahasa Indonesia/Inggris. File foto/dokumen memakai object storage S3-compatible sesuai konfigurasi. API memakai Sanctum bearer token, reset password, ownership check, tenant scope, serta validasi actor. Registry nomor telepon memakai canonical identity dan klaim E.164 lintas jenis identity. Web tenant memakai Filament/session.

## 11. Batas implementasi saat ini

Tidak ada akun wali, API registrasi publik, assessment/scoring engine, face recognition, pengiriman marketplace, atau payment gateway marketplace. `injury_referrals` bukan tabel aktif. Detail endpoint aktual ada di [PWA Contract](../02-contract/PWA_API_CONTRACT_BY_ROLE_AND_MENU.md), permission pada [Web Matrix](../02-contract/WEB_MODULE_PERMISSION_MATRIX.md), dan struktur data pada [ERD](../01-architecture/ERD_LIGA-TOP-SKOR.md).

## 12. Alur produk yang terimplementasi

### 12.1 Pembuatan dan penerimaan siswa

| Tahap | Perilaku sistem |
|---|---|
| Pembuatan data | Admin membuat atau mengimpor Student. `RegisterStudent` membuat status `submitted` dan `pending` tanpa User; jalur pembuatan dengan akun juga tersedia pada panel. |
| Review | `ReviewStudentRegistration` memindahkan `submitted` ke `under_review` dan memproses keputusan accept/reject dengan transaksi dan penguncian row. |
| Diterima | `registration_status=accepted` dan `player_status=active`; akun siswa dapat dihubungkan, lalu siswa memakai PWA. |
| Ditolak | `registration_status=rejected` dan `player_status=pending`. |
| Operasional | Setelah diterima, admin mengelola keanggotaan Squad, wali, dokumen, foto, status aktif/inaktif/alumni, serta ekspor. |

Kolom `registration_status` juga mengenal `waitlisted`, tetapi jangan menganggap semua perpindahan status lama tersedia sebagai aksi khusus. Import siswa dapat menghasilkan siswa accepted/active secara langsung. NISN dipakai sebagai salah satu pengenal login jika Student sudah terhubung dengan User.

### 12.2 Tim dan kenaikan tahunan

Satu Student aktif berada dalam satu Squad melalui membership historis. Skema menyimpan jenis assignment head/assistant, tetapi migrasi akhir membatasi satu penugasan pelatih aktif per Squad; service saat ini menempatkan pelatih aktif sebagai head. Preview kenaikan membaca membership aktif dan progression rule; tujuan override harus berada dalam tenant yang sama, aktif, dan berada tepat satu tingkat umur di atas tim asal. Eksekusi manual menutup membership lama, membuat membership baru, dan mencatat jumlah serta ringkasan pada `promotion_runs`; kombinasi tenant+tanggal efektif tidak boleh dieksekusi dua kali.

Selain aksi manual, scheduler menjalankan `squads:promote-automatically` pada 1 Januari pukul 00:30. Pekerjaan itu memakai progression rule aktif, melewati siswa tanpa tujuan valid, dan tetap membuat ringkasan run. Periode latihan tidak menjadi sumber tahun promosi.

### 12.3 Jadwal, sesi, dan kalender

Template memuat hari pekan, jam, rentang aktif, owner Squad/Tournament Team, pelatih, lokasi, serta materi latihan. `TrainingSessionGenerator` membuat sesi aktual sepanjang rentang template yang beririsan dengan periode latihan (bila ada), melewati tanggal yang diblokir Kalender/hari Minggu, dan menghindari duplikat template+tanggal atau sesi custom owner+tanggal. Sesi menyimpan snapshot jam/pelatih/lokasi/materi; pengubahan template tidak retroaktif.

Sesi berstatus `scheduled`, `completed`, atau `cancelled`. Pelatih/aktor berizin dapat mengubah sesi, membuka/menutup absensi, melihat daftar kehadiran, dan menyelesaikannya sesuai policy. Job `AutoCompleteOpenedTrainingSessions` berjalan setiap menit dan menyelesaikan sesi scheduled yang absensinya dibuka pada hari yang sama setelah pukul 18:00 waktu tenant. Kalender berisi satu row per libur/kegiatan dengan rentang inklusif; libur selalu memblokir latihan, kegiatan memblokir bila `affects_training=true`.

**Ketidaksesuaian operasional saat ini:** scheduler memanggil `training-sessions:generate --days=14` setiap hari, sementara signature command `GenerateTrainingSessions` tidak memiliki opsi `--days`. Service pembangkitnya sendiri bekerja untuk seluruh rentang template. Jalur scheduler itu perlu diperbaiki sebelum diasumsikan berhasil harian.

### 12.4 Absensi

| Aktor | Unit absensi | Aturan utama |
|---|---|---|
| Employee non-Coach | Satu tanggal kerja | Check-in/out sendiri memakai GPS; lokasi dibandingkan dengan titik tenant. Status hadir/terlambat memakai `work_start_time` dan `late_tolerance_minutes`. |
| Coach | Satu sesi latihan | Check-in/out GPS/selfie sesuai pengaturan tenant dan scope sesi; pelatih yang check-in dapat membuka absensi siswa. |
| Student | Satu sesi latihan | Scan QR dengan `qr_code` lima digit yang persisten pada sesi, atau check-in lokasi melalui endpoint sesi dengan GPS/selfie; entri per siswa+sesi unik. |

Radius dan kewajiban selfie diatur pada Profil Akademi. Foto selfie adalah bukti unggahan, bukan pengenalan wajah biometrik. Status absensi siswa mencakup hadir, terlambat, izin, sakit, dan alpa; sumber akhir skema adalah `qr`, `manual`, atau `selfie`.

### 12.5 Izin dan laporan cedera

Siswa dan pegawai masing-masing hanya dapat mengirim **satu pengajuan izin per hari kalender tenant**, terlepas dari rentang tanggal izinnya. Pengajuan yang `rejected` tidak dihitung, sehingga dapat langsung diajukan ulang di hari yang sama. Student Leave dimulai `submitted`; pelatih yang menangani Squad aktif siswa dapat menyetujui menjadi `coach_approved` atau menolak. Admin dapat memutuskan `submitted` maupun `coach_approved` menjadi `approved`/`rejected`. Tidak ada pekerjaan auto-approve yang aktif meski kolom `auto_approve_at` masih ada.

Employee Leave mempunyai `leave_type`: `permission` (Izin), `sick` (Sakit), atau `annual_leave` (Cuti). Setelah `submitted`, admin/aktor berizin memutuskan `approved` atau `rejected`. Coach memakai identitas Employee untuk pengajuan izinnya.

Siswa mengirim laporan cedera dengan kategori, detail, dan gambar opsional; status awal `pending`. Pelatih yang ditugaskan pada Squad aktif siswa atau admin meninjau menjadi `approved`/`rejected`; catatan wajib saat menolak. Notifikasi dikirim pada submit dan review. `health_partners` tersedia sebagai data mitra, tetapi tabel rujukan cedera lama sudah dihapus.

### 12.6 Tagihan dan pembayaran

Tagihan menyimpan `original_amount`, `discount_amount`, dan `amount_due` agar riwayat tidak berubah ketika harga/rule berubah. `invoice_number` dibuat untuk tagihan. Student PWA menampilkan daftar/ringkasan, metode pembayaran tenant yang aktif, detail, riwayat pembayaran, dan kwitansi PDF. Untuk siklus berulang, command `finance:bills:generate-recurring` membuat tagihan per penerima dan periode, dengan pencegahan duplikasi berdasarkan periode/tagihan yang ada.

Pengajuan pembayaran manual/offline memerlukan `amount` dan `payment_method_id`. Sistem menolak tagihan lunas/batal, pengajuan pending kedua untuk tagihan sama, nominal melebihi sisa tagihan, serta metode yang tidak aktif atau beda tenant. Setelah petugas menyelesaikan attempt, `finance_payments` dibuat dan tagihan menjadi `partially_paid` atau `paid` sesuai total pembayaran. Nominal parsial didukung. Pembayaran BTN mempunyai lifecycle dan payment event tersendiri; Create VA saja belum berarti tagihan telah dibayar.

### 12.7 Marketplace

Katalog memuat kategori, produk bilingual, SKU, banyak gambar, ukuran dasar, varian bernama, ukuran per varian, stok per pilihan, dan status aktif. Varian dan ukuran yang sudah dipakai item pesanan tidak boleh dihapus sembarangan. Favorit serta keranjang berada di database user; `POST /pwa/marketplace/orders` menerima daftar `items` atau `use_cart=true`. Item yang dibeli dikeluarkan dari cart.

Checkout memvalidasi pilihan ukuran/varian dan stok, mengunci row, mengurangi stok pilihan yang tepat, membuat pesanan `pending` beserta snapshot item dalam satu transaksi. Buyer dapat membatalkan pesanan pending miliknya; stok dikembalikan. Petugas panel menyelesaikan pesanan pending menjadi `completed` dengan metode pembayaran dan catatan penjualan. Foto QRIS tenant tersedia untuk pembayaran manual; tidak ada gateway pembayaran marketplace.

### 12.8 Raport, prestasi, dan turnamen

`player_reports` menyimpan tepat satu raport per Student dan periode latihan dalam tenant (unique index). Record menyimpan `average_score` 0..100, file, tipe/ukuran file, serta pengunggah. Student PWA dapat melihat metadata dan mengunduh file miliknya; payload Student sengaja menghapus `average_score` dari responsnya.

`achievement_types` adalah katalog tenant. `player_achievements` menyimpan tipe individual/tim, judul, level, penyelenggara, lokasi, tanggal, peringkat, sertifikat, dan catatan. Student dapat null untuk prestasi tim yang terkait Squad. Turnamen menyimpan tim, roster siswa dengan nomor punggung/posisi, pertandingan, skor, dan hasil. Roster dibatasi unik per pasangan Tournament Team+Student; sesi latihan Tournament Team tetap memakai `training_sessions` bersama jadwal reguler.

### 12.9 Pengumuman, notifikasi, dan pengaturan tenant

Admin/petugas panel membuat dan menerbitkan pengumuman dengan judul/konten bilingual, lampiran opsional, waktu terbit/kedaluwarsa, serta target penerima. Notifikasi adalah row per user dengan status baca; PWA memiliki daftar, hitung belum dibaca, tandai satu/semua dibaca, dan hapus. Registrasi push token perangkat terpisah dari record notifikasi; penerimaan push tergantung konfigurasi layanan dan token aktif.

Identitas tenant mencakup alamat utama, kontak admin, logo, timezone, dan lokasi absensi. Akses panel Platform memakai `platform_users` dan mengelola tenant, sedangkan panel SSB memakai `users` tenant dengan role dan permission.

## 13. Batas akurasi dokumen

Dokumen ini memotret source code/migrasi yang tersedia, bukan data database production. PostgreSQL lokal tidak tersedia saat pembaruan ini, sehingga isi database dan hasil deployment belum diverifikasi. Ketidaksesuaian kode yang ditemukan dicatat di bagian terkait agar pembaca tidak mengira perilaku rencana lama sudah berjalan.
