# UAT Liga Top Skor — Backend & Dashboard (lts-be)

| Item | Isi |
|---|---|
| Aplikasi | lts-be (Laravel + Filament): dashboard Platform, LTS, SSB, dan halaman publik |
| Lingkungan uji | Staging `https://dev-liga-topskor.jubelse.com` |
| Branch / versi | `dev` (isi hash commit yang diuji: `________`) |
| Dokumen pasangan | `lts-fe/docs/uat/UAT-LTS-FE.md` (aplikasi PWA siswa & pelatih) |
| Penguji (QA) | `________` |
| Periode uji | `____ s.d. ____` |

---

## 1. Tujuan dan ruang lingkup

Dokumen ini memandu QA menguji seluruh alur bisnis lts-be secara berurutan, dari menyiapkan platform sampai kompetisi selesai dan juara tampil di publik. Setiap tahap menyiapkan data untuk tahap berikutnya, jadi **jalankan berurutan dari Tahap 0**.

**Termasuk:**

- Dashboard Platform (`/platform`): pengelola aplikasi, langganan, QRIS, dompet, penarikan.
- Dashboard LTS (`/lts`): penyelenggara liga, SSB, klub, pemain, kompetisi, pertandingan, CMS.
- Dashboard SSB (`/app`): akademi sepak bola, siswa, pelatih, latihan, keuangan, toko, konten, kompetisi.
- Halaman publik: beranda, gabung SSB, profil SSB, kompetisi, pertandingan, berita.

**Tidak termasuk:**

- Pembayaran BTN Virtual Account (integrasi ditunda).
- Pembayaran tunai atau transfer manual untuk tagihan siswa (sengaja dimatikan, semua lewat QRIS + bukti).
- Tampilan PWA siswa dan pelatih: diuji di dokumen `UAT-LTS-FE.md`. Dokumen ini hanya menyiapkan datanya.

---

## 2. Cara menjalankan UAT

1. Jalankan tahap sesuai urutan. Jangan lompat tahap kecuali prasyaratnya sudah ada.
2. Isi kolom **Status** di setiap kasus dengan salah satu nilai berikut:
   - `PASS`: hasil sesuai harapan.
   - `FAIL`: hasil tidak sesuai. Wajib buat laporan bug.
   - `BLOCKED`: tidak bisa diuji karena kasus sebelumnya gagal atau data belum ada.
   - `N/A`: tidak berlaku di lingkungan ini.
3. Simpan bukti (tangkapan layar atau rekaman) untuk setiap `FAIL` dan untuk kasus yang ditandai ⭐ (kasus kritis).
4. Gunakan browser Chrome versi terbaru di desktop (1440 px). Kasus responsif diuji di Tahap 13.
5. Catat ID data yang dibuat (nama SSB, nama kompetisi, nomor tagihan) di **Lampiran A** supaya tahap berikutnya bisa memakainya.

### Format laporan bug

| Kolom | Isi |
|---|---|
| ID kasus | Contoh `BE-KMP-07` |
| Judul | Ringkas, contoh: "Skor adu penalti seri tetap bisa disahkan" |
| Langkah | Langkah persis sampai bug muncul |
| Hasil aktual / harapan | Apa yang terjadi dan apa yang seharusnya |
| Severity | `Critical` (data salah, uang salah, tidak bisa lanjut), `Major` (fitur utama gagal, ada jalan lain), `Minor` (tampilan atau teks), `Trivial` |
| Bukti | Tangkapan layar, URL, jam kejadian |

---

## 3. Akun uji dan data awal

Minta tim developer menyiapkan akun berikut. **Jangan menulis kata sandi di dokumen ini.** Kata sandi dibagikan lewat kanal yang aman.

| Kode | Peran | Login di | Dipakai untuk |
|---|---|---|---|
| `PLT` | Superadmin Platform | `/app/login` → otomatis ke `/platform` | Tahap 1, 3, 7, 12 |
| `LTS-SA` | Super Admin LTS | `/app/login` → `/lts` | Tahap 2, 8–11 |
| `LTS-CA` | Competition Admin | `/app/login` → `/lts` | Uji hak akses (Tahap 12) |
| `LTS-MO` | Match Operator | `/app/login` → `/lts` | Tahap 10, uji hak akses |
| `LTS-CO` | Content Admin | `/app/login` → `/lts` | Tahap 11, uji hak akses |
| `LTS-FI` | Finance Admin | `/app/login` → `/lts` | Tahap 9, uji hak akses |
| `SSB-A` | Admin SSB A (dibuat di Tahap 2) | `/app/login` → `/app` | Tahap 3–7, 9 |
| `SSB-B` | Admin SSB B (SSB kedua) | `/app/login` → `/app` | Lawan tanding, uji isolasi data |
| `EMAIL` | Kotak masuk email yang bisa dibuka QA | — | Kode verifikasi, lupa sandi, email akun SSB |

> **Catatan email:** email dikirim lewat layanan dengan kuota sekitar 100 email per hari. Hemat percobaan kirim ulang kode, dan laporkan ke developer kalau email tidak masuk setelah 5 menit.

> **Data contoh di staging:** staging sudah berisi beberapa kompetisi contoh berawalan `skenario-` (4 format siap dipakai dan 4 contoh yang sudah selesai). Boleh dipakai untuk eksplorasi, tetapi Tahap 8–10 sebaiknya memakai kompetisi baru supaya alurnya diuji dari awal.

---

## Tahap 0 — Smoke test dan login

**Prasyarat:** akun `PLT`, `LTS-SA`, dan satu admin SSB yang sudah ada.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-SMK-01 | Aplikasi hidup | Buka `/up` | Respons HTTP 200 | |
| BE-SMK-02 | Beranda publik | Buka `/` | Beranda tampil tanpa error, gambar dan menu termuat | |
| BE-AUTH-01 ⭐ | Login Platform | Buka `/app/login`, login sebagai `PLT` | Masuk ke `/platform` | |
| BE-AUTH-02 ⭐ | Login LTS | Login sebagai `LTS-SA` di `/app/login` | Masuk ke `/lts` | |
| BE-AUTH-03 ⭐ | Login SSB | Login sebagai admin SSB di `/app/login` | Masuk ke `/app` | |
| BE-AUTH-04 | Sandi salah | Login dengan sandi salah | Muncul pesan gagal, tetap di halaman login | |
| BE-AUTH-05 | Akun nonaktif | Nonaktifkan satu akun uji, lalu coba login | Login ditolak | |
| BE-AUTH-06 | Halaman login lama | Buka `/lts/login` dan `/platform/login` | Tidak ada halaman login terpisah; diarahkan ke `/app/login` | |
| BE-AUTH-07 | Akses tanpa login | Dalam keadaan logout, buka `/lts`, `/platform`, `/app` | Semua diarahkan ke `/app/login` | |
| BE-AUTH-08 | Kembali ke halaman tujuan | Logout, buka URL halaman LTS tertentu, lalu login sebagai `LTS-SA` | Setelah login, langsung terbuka halaman LTS yang tadi diminta | |
| BE-AUTH-09 ⭐ | Lupa kata sandi | Di halaman login klik lupa sandi, masukkan email `EMAIL`, buka email, isi kode 6 digit, buat sandi baru | Kode diisi di 6 kotak, paste kode mengisi semua kotak; sandi baru bisa dipakai login | |
| BE-AUTH-10 | Kirim ulang kode | Di layar kode, tunggu hitung mundur, klik Kirim ulang | Tombol aktif setelah hitung mundur habis (±60 detik); email kode baru masuk | |
| BE-AUTH-11 | Ganti email | Di layar kode klik Ganti | Kembali ke isian email, email sebelumnya masih terisi | |
| BE-AUTH-12 | Kode salah | Isi kode yang salah | Muncul pesan kode tidak valid, sandi tidak berubah | |
| BE-AUTH-13 | Logout | Logout dari setiap panel | Kembali ke `/app/login` | |
| BE-AUTH-14 | Tombol Dashboard di publik | Login, lalu buka `/` | Header publik menampilkan tombol Dashboard menuju panel yang aktif; saat logout tampil tombol Masuk | |

---

## Tahap 1 — Konfigurasi Platform

**Login:** `PLT`. Tahap ini menyiapkan paket langganan, QRIS, dan biaya yang dipakai di tahap berikutnya.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-PLT-01 | Dashboard Platform | Buka Dashboard | Statistik, grafik, dan antrean tindakan tampil tanpa error | |
| BE-PLT-02 ⭐ | Buat paket langganan | Langganan SaaS → Paket → buat paket baru: nama, lama siklus (bulan), harga, centang modul yang termasuk | Paket tersimpan dan tampil di daftar | |
| BE-PLT-03 | Ubah modul paket | Ubah checklist modul pada paket | Perubahan tersimpan; SSB berpaket itu hanya melihat modul yang dicentang (dicek di Tahap 3) | |
| BE-PLT-04 | Pengaturan trial | Langganan SaaS → Pengaturan Langganan: atur lama trial dan hari pengingat sebelum habis | Tersimpan | |
| BE-PLT-05 ⭐ | QRIS Platform | Pengaturan Pembayaran → QRIS Platform → tambah QRIS (gambar QRIS, penggunaan) | QRIS tersimpan dan aktif | |
| BE-PLT-06 | Metode pembayaran | Pengaturan Pembayaran → Metode Pembayaran | Daftar metode tampil; bisa diubah atau dihapus sesuai aturan | |
| BE-PLT-07 ⭐ | Konfigurasi biaya | Pengaturan Pembayaran → Konfigurasi Biaya Pembayaran dan Penarikan: atur tarif MDR QRIS, admin fee platform (nominal atau persen), pembagian penanggung biaya (misal 40:60) | Tersimpan. Simulasi biaya menghitung sesuai angka. Biaya kompetisi default 0 | |
| BE-PLT-08 | Jam penarikan otomatis | Di halaman konfigurasi yang sama atur jam pengajuan penarikan otomatis | Hanya bisa kelipatan 15 menit; tersimpan | |
| BE-PLT-09 | Pengguna Platform | Platform Users: tambah pengguna platform baru | Pengguna baru bisa login dan masuk `/platform` | |
| BE-PLT-10 | Mode operasional | Operasional Platform → Mode Operasional, Preflight mode, Riwayat perubahan mode | Halaman tampil. **Jangan ubah mode di staging tanpa izin developer.** | |
| BE-PLT-11 | Log aplikasi | Operasional Platform → Log Aplikasi → Muat ulang | Log tampil dan bisa difilter | |

---

## Tahap 2 — Pendaftaran SSB baru (publik → LTS/Platform)

**Prasyarat:** paket dari BE-PLT-02. **Login:** belum login (publik), lalu `LTS-SA`.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-GAB-01 | Halaman gabung SSB | Buka `/gabung-ssb` | Paket tampil lebih dulu; formulir muncul setelah memilih paket | |
| BE-GAB-02 | Cek slug | Isi alamat SSB (slug) yang sudah dipakai, lalu slug baru | Slug terpakai ditolak dengan pesan jelas; slug baru dinyatakan tersedia | |
| BE-GAB-03 | Wilayah berjenjang | Pilih provinsi → kota/kabupaten → kecamatan | Pilihan di bawahnya menyesuaikan pilihan di atasnya | |
| BE-GAB-04 ⭐ | Verifikasi email | Isi email `EMAIL` → kirim kode → isi 6 digit dari email | Kode bisa di-paste; begitu 6 digit lengkap langsung diperiksa; status "Terverifikasi" | |
| BE-GAB-05 | Kode salah | Isi kode salah | Kotak berwarna merah, kode dikosongkan, bisa coba lagi | |
| BE-GAB-06 | Kirim tanpa verifikasi | Coba kirim formulir tanpa verifikasi email | Ditolak dengan pesan wajib verifikasi | |
| BE-GAB-07 ⭐ | Kirim pendaftaran | Lengkapi data, kirim | Diarahkan ke `/gabung-ssb/terkirim` dengan konfirmasi | |
| BE-GAB-08 ⭐ | Muncul di LTS | Login `LTS-SA` → Kelola SSB → Pendaftaran SSB | Pendaftaran baru tampil dengan data sesuai isian | |
| BE-GAB-09 | Tolak pendaftaran | Buat satu pendaftaran lagi, lalu Tolak dengan alasan | Status ditolak; email berisi alasan penolakan masuk ke pendaftar | |
| BE-GAB-10 ⭐ | Setujui pendaftaran | Setujui pendaftaran BE-GAB-07, isi kata sandi awal | SSB tercipta di Daftar SSB; email berisi email login, sandi awal, dan tautan login terkirim | |
| BE-GAB-11 ⭐ | Login SSB baru | Login dengan data dari email | Masuk ke `/app` sebagai admin SSB-A. Catat sebagai akun `SSB-A` | |
| BE-GAB-12 | Ulangi untuk SSB-B | Daftarkan dan setujui SSB kedua | Akun `SSB-B` siap | |
| BE-GAB-13 | Kelola SSB di LTS | Kelola SSB → Daftar SSB → lihat detail SSB-A, tab admin SSB | Detail dan admin SSB tampil; ringkasan statistik SSB benar | |
| BE-GAB-14 | Masuk sebagai SSB (impersonasi) | Dari Daftar SSB di LTS, pilih SSB-A lalu masuk sebagai SSB | Terbuka panel `/app` milik SSB-A dengan penanda sedang mewakili; tombol keluar mengembalikan ke panel LTS | |

---

## Tahap 3 — Langganan SSB

**Prasyarat:** SSB-A dalam masa trial. **Login:** `SSB-A`, lalu `PLT`.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-SUB-01 | Status trial | Login `SSB-A` → Akun & Akses → Paket | Semua paket tampil sebagai kartu; paket aktif ditandai; info masa trial benar | |
| BE-SUB-02 | Modul sesuai paket | Bandingkan menu sidebar dengan modul paket | Hanya modul dalam paket yang bisa dibuka | |
| BE-SUB-03 ⭐ | Bayar langganan | Klik Bayar tagihan / upgrade → tampil QRIS → unggah bukti → kirim | Tagihan langganan dibuat saat bukti dikirim; status menunggu verifikasi | |
| BE-SUB-04 ⭐ | Verifikasi di Platform | Login `PLT` → Langganan SaaS → Invoice & Verifikasi → lihat bukti → Setujui | Status lunas; langganan SSB-A aktif dengan periode baru | |
| BE-SUB-05 | Tolak bukti | Kirim bukti lain, lalu Tolak di Platform | SSB melihat status ditolak dan bisa kirim ulang | |
| BE-SUB-06 | Unduh invoice | Di panel SSB buka invoice langganan | Invoice tampil atau terunduh | |
| BE-SUB-07 | Langganan SSB di Platform | Langganan SaaS → Langganan SSB: lihat SSB-A; coba Perpanjang dan Ganti paket | Perubahan tersimpan dan tercermin di panel SSB | |
| BE-SUB-08 ⭐ | SSB terkunci | Minta developer membuat satu SSB uji berstatus terkunci (atau habiskan masa tenggang) | Menu sidebar tampil bergembok dan tidak bisa diklik; membuka URL menu lain dialihkan ke halaman Paket. Yang tetap terbuka: Paket (untuk membayar), notifikasi, dan khusus admin SSB: Dompet Digital serta Rekening Pencairan | |
| BE-SUB-09 | Biaya MDR mengikuti konfigurasi | Ubah MDR di Platform, lalu lihat tagihan langganan yang belum dibayar | Tagihan belum dibayar memakai MDR terbaru; tagihan lunas atau sedang diverifikasi tidak berubah | |

---

## Tahap 4 — Data master SSB

**Login:** `SSB-A`. Data di tahap ini dipakai oleh PWA (dokumen FE) dan kompetisi.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-SSB-01 | Profil akademi | Data Master → Profil Akademi & Pengaturan: isi logo, alamat, kontak, zona waktu | Tersimpan; logo tampil di panel | |
| BE-SSB-02 | Kelompok usia | Siswa → Kelompok Usia: buat minimal U10 dan U12 | Tersimpan | |
| BE-SSB-03 | Data tim | Siswa → Data Tim: buat tim per kelompok usia | Tim tersimpan | |
| BE-SSB-04 ⭐ | Data official & pelatih | Personel → Data Official & Pelatih: tambah 1 pelatih dan 1 official, buat akun loginnya | Tersimpan; pelatih tampil di List Pelatih | |
| BE-SSB-05 | Tugaskan pelatih ke tim | Data Tim → detail tim → tambah penugasan pelatih | Pelatih tampil di tim; riwayat penugasan tercatat | |
| BE-SSB-06 ⭐ | Tambah siswa | Siswa → Data Siswa → tambah minimal 15 siswa (untuk satu tim kompetisi), lengkapi wali dan dokumen | Tersimpan; kode siswa terbentuk; akun siswa untuk PWA tersedia | |
| BE-SSB-07 | Masukkan siswa ke tim | Data Tim → anggota siswa → tambahkan siswa | Siswa tampil sebagai anggota tim; riwayat keanggotaan tercatat | |
| BE-SSB-08 | Impor siswa | Unduh template impor siswa → isi 3 baris (1 baris sengaja salah) → impor | 2 baris masuk; laporan error menjelaskan baris yang salah dan bisa diunduh | |
| BE-SSB-09 | Ekspor siswa | Ekspor Data Siswa | File Excel terunduh, isinya sesuai tabel | |
| BE-SSB-10 | Pengguna & peran | Akun & Akses → Data Pengguna dan Peran & Izin: buat peran kustom dengan izin terbatas, berikan ke official | Official hanya melihat menu sesuai izinnya | |
| BE-SSB-11 | Peran sistem dilindungi | Coba hapus peran `admin`, `pelatih`, atau `siswa` | Tidak bisa dihapus | |
| BE-SSB-12 ⭐ | Isolasi data SSB | Login `SSB-B` dan cari siswa atau tim milik SSB-A | Data SSB-A tidak terlihat sama sekali | |

---

## Tahap 5 — Latihan, absensi, izin, dan kesehatan

**Login:** `SSB-A`. Sesi yang dibuat di sini dipakai PWA untuk absensi siswa dan pelatih.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-LAT-01 | Periode akademik | Latihan → Periode Akademik: buat periode aktif | Tersimpan | |
| BE-LAT-02 ⭐ | Buat jadwal | Latihan → Buat Jadwal: jadwal latihan mingguan untuk tim, dengan pelatih dan lokasi | Sesi latihan terbentuk di Manajemen Jadwal | |
| BE-LAT-03 | Jadwal massal | Buat jadwal massal untuk beberapa tim | Sesi terbentuk untuk semua tim yang dipilih | |
| BE-LAT-04 | Kalender | Latihan → Kalender: tambah acara | Acara tampil di kalender | |
| BE-LAT-05 ⭐ | Sesi hari ini | Pastikan ada sesi latihan **hari ini** untuk tim siswa uji dan pelatih uji | Sesi tampil di Manajemen Jadwal (prasyarat absensi di PWA); tombol "Tampilkan QR" menampilkan QR absensi sesi | |
| BE-LAT-06 | Absensi siswa dari panel | Siswa → Absensi Siswa: ubah status hadir satu siswa | Tersimpan; bisa diekspor | |
| BE-LAT-07 | Absensi pelatih/official | Personel → Absensi Coach dan Absensi Official & Pelatih | Data absensi dari PWA tampil (dicek ulang setelah uji FE) | |
| BE-LAT-08 | Izin siswa | Siswa → Izin Siswa: lihat dan proses izin dari PWA | Bisa disetujui atau ditolak; status terlihat di PWA | |
| BE-LAT-09 | Izin official & pelatih | Personel → Daftar Izin Official & Pelatih | Izin dari PWA tampil dan bisa diproses | |
| BE-LAT-10 | Cedera | Siswa → Riwayat Cidera: catat cedera, buat rujukan ke Mitra Kesehatan | Cedera dan rujukan tersimpan; ekspor berjalan | |
| BE-LAT-11 | Kenaikan tahunan | Latihan → Kenaikan Tahunan: jalankan simulasi kenaikan kelompok usia | Pratinjau jelas sebelum dijalankan; hasil sesuai aturan progresi tim | |

---

## Tahap 6 — Keuangan siswa (tagihan → QRIS → dompet → penarikan)

**Login:** `SSB-A`, lalu `PLT`. Pembayaran oleh siswa dilakukan di PWA (dokumen FE). Kasus bertanda **[FE]** dijalankan bersama penguji PWA.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-KEU-01 | Jenis tagihan | Keuangan → Jenis Tagihan: buat "SPP Bulanan" dan "Seragam" | Tersimpan | |
| BE-KEU-02 | Aturan tagihan | Keuangan → Aturan Tagihan: SPP bulanan untuk satu tim | Aturan tersimpan; tagihan berulang terbentuk sesuai aturan | |
| BE-KEU-03 | Beasiswa | Keuangan → Data Beasiswa, berikan ke satu siswa | Tagihan siswa itu berkurang sesuai beasiswa; muncul di Penerima Beasiswa | |
| BE-KEU-04 | Override tagihan | Keuangan → Override Tagihan Siswa untuk satu siswa | Nominal tagihan siswa itu mengikuti override | |
| BE-KEU-05 ⭐ | Tagihan manual | Keuangan → Tagihan Siswa: buat tagihan untuk siswa uji PWA | Tagihan berstatus belum lunas; tampil di PWA siswa | |
| BE-KEU-06 ⭐ [FE] | Siswa kirim bukti QRIS | Siswa membayar lewat QRIS dan mengunggah bukti di PWA | Di panel SSB, Riwayat Pembayaran menampilkan percobaan bayar menunggu verifikasi. Admin SSB **hanya bisa melihat** bukti, tidak bisa menyetujui | |
| BE-KEU-07 ⭐ | Verifikasi Platform | Login `PLT` → Dompet & Transaksi → Tagihan Siswa → lihat bukti → Setujui | Tagihan lunas (atau berkurang jika bayar sebagian); saldo Dompet SSB-A bertambah sebesar nilai bersih setelah biaya | |
| BE-KEU-08 | Tolak bukti | Kirim bukti lain dari PWA, lalu Tolak di Platform | Tagihan tetap belum lunas; siswa melihat status ditolak di PWA | |
| BE-KEU-09 | Bayar sebagian | Siswa membayar sebagian tagihan, Platform menyetujui | Sisa tagihan benar; sisa cicilan hanya bisa dibayar lewat QRIS | |
| BE-KEU-10 ⭐ | Kwitansi | Buka tagihan lunas → unduh kwitansi PDF | Nomor kwitansi berformat `KW/YYYY/MM/NNN`, nomor tagihan `INV/...` tercetak sebagai referensi | |
| BE-KEU-11 | Kwitansi tidak berubah | Ganti logo SSB, lalu buka kwitansi lama | Kwitansi lama tetap memakai tampilan saat terbit | |
| BE-KEU-12 | Dompet SSB | Dompet Digital → Dompet Digital | Setiap pembayaran yang disetujui tercatat satu kali di buku besar | |
| BE-KEU-13 | Rekening pencairan | Dompet Digital → Rekening Pencairan: isi rekening bank | Tersimpan | |
| BE-KEU-14 | Penarikan otomatis | Aktifkan penarikan otomatis untuk SSB-A (Platform), tunggu jadwal pengajuan | Pengajuan penarikan dibuat otomatis; saldo tertahan. Tombol "Tarik Saldo" tidak tampil di panel SSB | |
| BE-KEU-15 ⭐ | Proses penarikan | Login `PLT` → Dompet & Transaksi → Penarikan Dana SSB → tandai ditransfer dengan bukti | Status ditransfer; SSB bisa melihat bukti transfer | |
| BE-KEU-16 | Tolak penarikan | Tolak satu penarikan | Saldo SSB kembali (entri pembalik tercatat) | |
| BE-KEU-17 | Rekonsiliasi | Dompet & Transaksi → Rekonsiliasi Dompet → ekspor | Angka saldo, masuk, dan keluar cocok dengan buku besar; Excel terunduh | |
| BE-KEU-18 | Ekspor keuangan | Ekspor Tagihan Siswa, Riwayat Pembayaran | File terunduh dan sesuai filter | |

---

## Tahap 7 — Toko merchandise, rapor, dan konten SSB

**Login:** `SSB-A`.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-TOK-01 ⭐ | Kategori dan ukuran | Toko Merchandise → Kategori Produk: buat kategori Jersey, Sepatu, Bola, Aksesori, Merchandise | Pilihan ukuran mengikuti kategori: Jersey XS–XXXL + All Size; Sepatu EU 28–46 tanpa All Size; Bola 3/4/5; Aksesori S–XL + All Size; Merchandise hanya All Size | |
| BE-TOK-02 ⭐ | Produk dan varian | Data Produk: buat produk Jersey dengan varian ukuran dan stok, plus produk Merchandise All Size | Tersimpan; "Stok dasar" tidak tampil untuk produk yang hanya punya varian | |
| BE-TOK-03 | QRIS marketplace | Toko Merchandise → QRIS Marketplace | QRIS tersimpan dan dipakai di checkout PWA | |
| BE-TOK-04 [FE] | Pesanan dari PWA | Siswa memesan dan mengirim bukti bayar di PWA | Pesanan tampil di Riwayat Pesanan dengan item, ukuran, dan bukti | |
| BE-TOK-05 | Proses pesanan | Ubah status pesanan sampai selesai | Status tersinkron ke PWA; stok berkurang | |
| BE-TOK-06 | Ekspor | Ekspor produk dan pesanan | File terunduh | |
| BE-RAP-01 | Jenis prestasi | Rapor & Prestasi → Jenis Prestasi | Tersimpan | |
| BE-RAP-02 [FE] | Rapor siswa | Rapor & Prestasi → Daftar Rapor: buat rapor untuk siswa uji | Rapor tampil di PWA siswa | |
| BE-RAP-03 | Prestasi | Daftar Prestasi: tambah prestasi siswa | Tersimpan; ekspor berjalan | |
| BE-KON-01 [FE] | Pengumuman | Manajemen Konten → Data Pengumuman: buat pengumuman untuk siswa dan pelatih | Tampil di beranda PWA | |
| BE-KON-02 [FE] | Notifikasi | Manajemen Konten → Notifikasi: kirim notifikasi | Masuk ke kotak notifikasi PWA (dan push jika diizinkan) | |
| BE-KON-03 [FE] | Banner beranda | Banner Beranda: tambah banner | Tampil di beranda PWA | |
| BE-KON-04 ⭐ | Profil SSB publik | Profil SSB Publik + Galeri: isi profil, foto, program | `/ssb/{slug}` menampilkan profil, galeri, dan kontak | |
| BE-KON-05 | Pratinjau profil | Buka pratinjau profil SSB sebelum terbit | Pratinjau hanya bisa dibuka saat login | |
| BE-KON-06 | Ulasan publik | Di `/ssb/{slug}` kirim ulasan | Tersimpan; kirim lebih dari 5 kali dalam 1 menit ditolak | |
| BE-KON-07 ⭐ | Pendaftaran siswa publik | Di `/ssb/{slug}/pendaftaran` isi formulir calon siswa | Halaman selesai menampilkan nomor referensi; calon siswa tampil di Data Siswa SSB-A | |

---

## Tahap 8 — Master data LTS dan pemain

**Login:** `LTS-SA`.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-LTS-01 | Dashboard LTS | Buka Dashboard | Statistik, grafik aktivitas, dan wawasan tampil | |
| BE-LTS-02 | Wilayah dan zona | Wilayah LTS → Wilayah LTS dan Zona LTS: buat wilayah dan zona | Tersimpan; zona bisa dipilih di kompetisi | |
| BE-LTS-03 | Venue | Wilayah LTS → Venue: tambah 2 venue dengan alamat | Tersimpan; bisa dipilih saat menjadwalkan pertandingan | |
| BE-LTS-04 | Kelompok usia kompetisi | Master Data Kompetisi → Kelompok Usia: U10, U12 dengan batas tanggal lahir | Tersimpan | |
| BE-LTS-05 | Klub | Klub & Pemain → Klub: lihat klub dari SSB, tambah official klub | Tersimpan | |
| BE-LTS-06 | Pemain dan dokumen | Klub & Pemain → Pemain: buka pemain, tambah dokumen, unduh dokumen | Dokumen hanya bisa diunduh oleh akun LTS yang berwenang | |
| BE-LTS-07 | Keanggotaan pemain | Di detail pemain: koreksi tanggal atau akhiri keanggotaan | Riwayat keanggotaan berubah sesuai aksi | |
| BE-LTS-08 ⭐ | Transfer pemain | Transfer Pemain: ajukan transfer pemain dari SSB-A ke SSB-B → Setujui | Pemain pindah klub; riwayat tercatat. Satu pemain tidak bisa punya dua transfer menunggu | |
| BE-LTS-09 | Tolak/batal transfer | Ajukan transfer lain → Tolak, dan satu lagi → Batalkan | Status sesuai; pemain tetap di klub asal | |

---

## Tahap 9 — Kompetisi: pembuatan dan pendaftaran tim

**Login:** `LTS-SA`, `SSB-A`, `SSB-B`. Ulangi Tahap 9–10 untuk **keempat format** (lihat tabel di bawah). Satu kompetisi boleh berisi beberapa kategori dengan format berbeda.

| Format | Nama di sistem | Halaman pengelolaan | Minimal tim |
|---|---|---|---|
| F1 | Liga saja | Grup & Jadwal → Klasemen | 4 |
| F2 | Liga lalu playoff | Grup & Jadwal → tutup fase → Bagan Knockout | 6 |
| F3 | Knockout langsung | Bagan Knockout | 4 (uji juga 5 tim untuk bye) |
| F4 | Fase grup lalu knockout | Grup & Jadwal → tutup fase → Bagan Knockout | 8 |

> Untuk mendapat jumlah tim yang cukup, minta developer menyiapkan beberapa SSB uji tambahan, atau gunakan SSB demo di staging.

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-KMP-01 | Template kompetisi | Master Data Kompetisi → Template Kompetisi | Template tersedia dan bisa dipakai | |
| BE-KMP-02 ⭐ | Buat kompetisi | Master Data Kompetisi → Kompetisi → buat: nama, musim, zona, tanggal, biaya pendaftaran | Kompetisi tersimpan berstatus Draf | |
| BE-KMP-03 ⭐ | Kategori dan format | Tambah kategori per kelompok usia; isi bagian "Format pertandingan" | Pertanyaan tampil berurutan dan menyesuaikan format: CUP (cara turnamen berjalan, grup, jumlah lolos, babak knockout, juara 3, batas tim); Liga (cara menentukan juara, berapa kali bertemu, playoff, batas tim). Tidak ada kata "template" | |
| BE-KMP-04 | Poin dan pemecah seri | Buka "Pengaturan lanjutan: poin & pemecah seri" untuk format liga/grup | Bisa diatur; urutan pemecah seri tersimpan | |
| BE-KMP-05 | QRIS kompetisi | Keuangan Kompetisi → QRIS: tambah QRIS milik LTS | Tersimpan; tampil di modal pembayaran SSB | |
| BE-KMP-06 ⭐ | Buka pendaftaran | Ubah status kompetisi ke Pendaftaran | Kompetisi tampil di Kompetisi Tersedia pada panel SSB | |
| BE-KMP-07 ⭐ | SSB buat tim kompetisi | Login `SSB-A` → Kompetisi → Tim Kompetisi → buat tim per kelompok usia → Kelola Pemain → tambah pemain | Hanya siswa yang sesuai batas usia yang bisa ditambahkan; status kesiapan tim tampil | |
| BE-KMP-08 ⭐ | SSB daftar kompetisi | Kompetisi Tersedia → Daftar: pilih kategori, tim, unggah foto bukti bayar ke QRIS LTS | Pendaftaran terkirim; tampil di Riwayat Pendaftaran dengan status tagihan | |
| BE-KMP-09 | Satu tim per kategori | Coba daftarkan tim kedua SSB-A di kategori yang sama | Ditolak dengan pesan jelas | |
| BE-KMP-10 | Kirim bukti belakangan | Daftar tanpa bukti, lalu Riwayat Pendaftaran → Kirim bukti pembayaran | Bukti terkirim, bisa dilihat lewat "Lihat bukti" | |
| BE-KMP-11 ⭐ | LTS verifikasi pembayaran | Login `LTS-SA` (atau `LTS-FI`) → Keuangan Kompetisi → Pendaftaran & Tagihan → lihat bukti → Verifikasi | Pembayaran terverifikasi; tagihan lunas | |
| BE-KMP-12 | Tolak bukti | Tolak bukti pendaftaran lain | SSB melihat status ditolak dan bisa kirim ulang | |
| BE-KMP-13 ⭐ | Setujui pendaftaran | Tinjau → Setujui pendaftaran (satu per satu atau massal) | Status Disetujui; tim masuk ke kategori | |
| BE-KMP-14 | Tolak, tarik, diskualifikasi | Uji aksi Tolak, Tarik, dan Diskualifikasi pada pendaftaran berbeda | Status berubah sesuai aksi; tim tidak ikut jadwal | |
| BE-KMP-15 ⭐ | Verifikasi roster | Master Data Kompetisi → Roster Kompetisi → cek kelayakan → Verifikasi pemain | Hanya pemain terverifikasi yang bisa masuk susunan pemain dan adu penalti | |
| BE-KMP-16 | Tolak pemain | Tolak satu pemain roster dengan alasan | Pemain tidak bisa dipilih di pertandingan | |
| BE-KMP-17 | Tagihan dan pengeluaran | Tagihan Pendaftaran dan Pengeluaran: buat tagihan manual, catat pengeluaran | Tersimpan; ringkasan keuangan kompetisi benar | |
| BE-KMP-18 | Pembayaran kompetisi di Platform | Login `PLT` → Dompet & Transaksi → Pembayaran Kompetisi | Pembayaran kompetisi tampil dan bukti bisa dilihat; tidak ada potongan fee platform (default 0) | |
| BE-KMP-19 | Mulai kompetisi | Ubah status kompetisi ke Berjalan | Status Berjalan. CUP bergrup tidak bisa Berjalan sebelum grup dibuat (tombol menjelaskan alasannya) | |

---

## Tahap 10 — Kompetisi: jadwal, pertandingan, hasil, dan juara

**Login:** `LTS-SA` atau `LTS-MO`. Prasyarat: Tahap 9 selesai untuk format yang diuji.

### 10A. Grup, jadwal, dan bagan

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-JDW-01 ⭐ | Buat grup (F1/F2/F4) | Kompetisi → Grup & Jadwal → pilih kategori → Buat grup | Tim terbagi ke grup sesuai pengaturan; bisa dihapus dan dibuat ulang selama belum ada pertandingan | |
| BE-JDW-02 ⭐ | Buat jadwal liga/grup | Buat jadwal | Setiap tim bertemu sesuai pengaturan (1× atau kandang-tandang) | |
| BE-JDW-03 ⭐ | Bagan knockout (F3) | Kompetisi → Bagan Knockout → Buat bagan | Bagan draf terbentuk. Jika jumlah tim bukan 4/8/16, bye otomatis diberikan ke unggulan teratas | |
| BE-JDW-04 | Tukar posisi bagan draf | Ubah draf bagan, tukar dua tim | Posisi tertukar; tidak ada bentrok tim satu grup di babak 1 (F4) bila memungkinkan | |
| BE-JDW-05 ⭐ | Kunci bagan | Kunci bagan | Pratinjau menjelaskan bahwa bagan akan tampil di publik; setelah dikunci, bagan tampil di `/competitions/{slug}/bracket` | |
| BE-JDW-06 | Tidak ada slot tebakan | Lihat bagan publik sebelum lawan pasti | Tidak ada label tebakan seperti "Juara Grup A"; pertandingan knockout tidak bisa dijadwalkan sebelum kedua tim pasti | |
| BE-JDW-07 | Jadwalkan pertandingan | Match Monitor → jadwalkan: tanggal, jam, venue | Status Terjadwal; tampil di `/matches` publik | |
| BE-JDW-08 | Tunda, jadwal ulang, batal | Uji Tunda, Jadwal ulang, dan Batalkan | Status berubah sesuai aksi; publik ikut berubah | |

### 10B. Operasional pertandingan (Match Monitor)

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-MTC-01 ⭐ | Susunan pemain | Buka operasional pertandingan → susunan pemain: tambah starter dan cadangan, atau Isi otomatis | Hanya pemain roster terverifikasi yang bisa dipilih | |
| BE-MTC-02 ⭐ | Mulai pertandingan | Mulai pertandingan | Status Live; halaman publik `/matches/{id}/live` menampilkan Live | |
| BE-MTC-03 ⭐ | Catat gol | Tambah kejadian Gol: tim (nama tim, bukan kandang/tandang), pemain, menit | Skor bertambah; pratinjau dan halaman publik ikut berubah | |
| BE-MTC-04 ⭐ | Gol penalti | Tambah kejadian "Gol penalti" | Skor bertambah; tampil dengan akhiran "(P)" di pratinjau dan publik; dihitung di top skor | |
| BE-MTC-05 | Gol bunuh diri | Tambah gol bunuh diri | Skor bertambah untuk tim lawan; tampil "(b.d.)" | |
| BE-MTC-06 | Kartu dan pergantian | Kartu kuning, kuning kedua, merah, pergantian pemain | Pemain kartu merah tidak bisa dipilih lagi; pemain keluar tidak bisa mencetak gol | |
| BE-MTC-07 ⭐ | Tambahan waktu | Isi menit 30, lalu 45, lalu 90 | Isian "Tambahan waktu (+ menit)" **hanya muncul di menit 45 dan 90**, boleh 1–15; nilai 16 ditolak | |
| BE-MTC-08 ⭐ | Extra time | Nyalakan "Ada extra time (2 × 15 menit)", pilih "Extra time babak 1", menit 15 | Tambahan waktu muncul di menit 15 extra time, boleh 1–10; nilai 11 ditolak | |
| BE-MTC-09 | Ganti menit menghapus tambahan | Isi menit 45 + 3, lalu ganti menit ke 60 | Tambahan waktu otomatis dikosongkan | |
| BE-MTC-10 | Ubah/hapus kejadian | Ubah dan hapus satu kejadian | Skor dan pratinjau menyesuaikan | |
| BE-MTC-11 ⭐ | Akhiri pertandingan | Akhiri pertandingan | Status Menunggu Hasil | |

### 10C. Hasil, adu penalti, klasemen

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-HSL-01 ⭐ | Sahkan hasil | Isi hasil (foto bukti, catatan) → Simpan draf → Sahkan | Status Selesai; skor resmi tampil di publik | |
| BE-HSL-02 ⭐ | Adu penalti per tendangan (knockout seri) | Pada laga knockout yang seri, nyalakan adu penalti → pilih "Tim yang menendang pertama" → tambah tendangan satu per satu (penendang + Masuk/Gagal) | Giliran tim bergantian otomatis ("Tendangan ke-N · Nama tim"); pilihan penendang hanya pemain tim yang sedang giliran; pemain kartu merah tidak muncul | |
| BE-HSL-03 ⭐ | Adu penalti masih seri | Simpan adu penalti dengan skor sama | Ditolak dengan pesan "Skor adu penalti masih seri…" | |
| BE-HSL-04 | Urutan adu penalti di publik | Sahkan hasil adu penalti | Halaman pertandingan publik menampilkan "Urutan adu penalti" per ronde (penendang, ✓/✕) | |
| BE-HSL-05 | Buka kembali hasil | Buka kembali hasil yang sudah sah → ubah → sahkan lagi | Skor, klasemen, dan statistik dihitung ulang | |
| BE-HSL-06 ⭐ | Klasemen | Kompetisi → Klasemen | Poin, selisih gol, dan urutan sesuai hasil dan pemecah seri | |
| BE-HSL-07 | Putuskan urutan seri | Buat dua tim seri sempurna → Putuskan urutan | Urutan manual tersimpan; publik menampilkan lencana "Diundi" | |
| BE-HSL-08 | Statistik pemain | Kompetisi → Statistik Pemain → Bangun ulang statistik | Top skor (termasuk gol penalti), kartu sesuai kejadian | |

### 10D. Tutup fase dan juara

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-JUA-01 ⭐ | Tutup fase (F2/F4) | Setelah semua laga grup/liga selesai → Tutup fase | Pratinjau menampilkan tim yang lolos (unggulan, lolos langsung, peringkat 3 terbaik untuk F4) sebelum dikonfirmasi | |
| BE-JUA-02 | Seri di garis lolos | Buat kondisi seri tepat di garis lolos | Tutup fase diblokir sampai admin memutuskan urutan | |
| BE-JUA-03 | Buka kembali fase | Buka kembali fase sebelum bagan dikunci | Fase terbuka; tombol menjelaskan alasan jika tidak bisa | |
| BE-JUA-04 ⭐ | Bagan fase kedua | Buat bagan berunggulan dari tim lolos → kunci | Bagan knockout baru dibuat dan tampil setelah fase pertama ditutup | |
| BE-JUA-05 | Perebutan juara 3 | Kategori dengan minimal 4 tim dan juara 3 aktif | Babak "Perebutan Juara 3" terbentuk; final dan juara 3 satu laga | |
| BE-JUA-06 ⭐ | Juara ditetapkan | Selesaikan final (dan juara 3) / selesaikan liga | Juara 1, 2, 3 tampil di halaman kompetisi publik | |
| BE-JUA-07 ⭐ | Gelar di SSB | Login SSB pemenang → Kompetisi → Juara Kompetisi | Gelar tampil sebagai kartu (kompetisi, tim, kelompok usia, tanggal); jumlah per peringkat di podium benar | |
| BE-JUA-08 | Notifikasi gelar | Buka notifikasi gelar di panel SSB | Halaman Juara Kompetisi terbuka, kartu terkait tampil paling depan dengan tanda "Gelar baru" | |
| BE-JUA-09 | Gelar dicabut saat dibuka ulang | Buka kembali hasil kelompok usia yang sudah selesai | Gelar hilang dari halaman Juara Kompetisi | |
| BE-JUA-10 | Selesaikan kompetisi | Ubah status kompetisi ke Selesai | Status Selesai; tampil di publik sebagai kompetisi selesai | |
| BE-FRD-01 | Laga persahabatan | Kompetisi → Laga Persahabatan → buat laga, jalankan sampai hasil sah | Laga tercatat; tidak memengaruhi klasemen kompetisi | |

---

## Tahap 11 — CMS LTS dan halaman publik

**Login:** `LTS-CO`, lalu publik (tanpa login).

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-CMS-01 | Kategori berita | CMS → Kategori Berita | Tersimpan | |
| BE-CMS-02 ⭐ | Berita | CMS → Berita: tulis berita dengan gambar di isi, simpan draf, pratinjau, terbitkan | Pratinjau hanya untuk akun LTS; setelah terbit tampil di `/news` dan `/news/{slug}` | |
| BE-CMS-03 | Berita draf tidak publik | Buka URL berita draf tanpa login | Tidak bisa diakses (404) | |
| BE-CMS-04 | Halaman statis | CMS → Halaman: buat dan terbitkan | Tampil di `/{slug}`; pratinjau hanya untuk akun LTS | |
| BE-CMS-05 | Banner, sponsor, SSB pilihan | CMS → Banner, Sponsor, SSB Pilihan Landing | Tampil di beranda sesuai urutan dan masa tayang | |
| BE-PUB-01 ⭐ | Daftar kompetisi | Buka `/competitions` | Kompetisi Pendaftaran/Berjalan/Selesai tampil; draf tidak tampil | |
| BE-PUB-02 ⭐ | Detail kompetisi per format | Buka kompetisi F1–F4: tab Pertandingan, Hasil, Klasemen, Bagan, Top Skor, Tim | Liga menampilkan Klasemen; CUP menampilkan Bagan; format gabungan menampilkan keduanya | |
| BE-PUB-03 | Pertandingan | Buka `/matches` dan detail pertandingan | Jadwal, skor, kejadian (menit, `45′+2`, `(P)`, `(b.d.)`) tampil benar | |
| BE-PUB-04 ⭐ | Live | Buka `/matches/{id}/live` saat pertandingan Live, lalu catat gol dari LTS | Skor dan kejadian di halaman publik ikut berubah tanpa memuat ulang manual | |
| BE-PUB-05 | Berita lama | Buka `/berita/{slug}` | Dialihkan ke `/news/{slug}` | |
| BE-PUB-06 | SEO | Buka `/sitemap.xml` dan `/robots.txt` | Keduanya tampil; sitemap berisi halaman publik | |
| BE-PUB-07 | Halaman tidak ada | Buka `/halaman-tidak-ada` | Halaman 404 yang rapi | |

---

## Tahap 12 — Hak akses dan keamanan

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-SEC-01 ⭐ | Match Operator | Login `LTS-MO` | Bisa membuka Match Monitor, hasil, statistik; tidak bisa membuka keuangan, CMS, pengguna | |
| BE-SEC-02 | Content Admin | Login `LTS-CO` | Hanya CMS | |
| BE-SEC-03 | Finance Admin | Login `LTS-FI` | Hanya keuangan kompetisi (dan tampilan yang diperlukan) | |
| BE-SEC-04 | Competition Admin | Login `LTS-CA` | Kompetisi, klub, pemain, wilayah, venue; tidak bisa mengelola peran LTS | |
| BE-SEC-05 | Peran LTS kustom | Pengguna & Akses → Peran LTS: buat peran kustom, berikan ke pengguna baru | Menu mengikuti izin yang dicentang | |
| BE-SEC-06 ⭐ | Akses URL langsung | Dengan `LTS-MO`, ketik langsung URL halaman keuangan | Ditolak (403) | |
| BE-SEC-07 ⭐ | Lintas panel | Dengan akun SSB, buka `/lts` dan `/platform` | Ditolak atau diarahkan ke login | |
| BE-SEC-08 ⭐ | Dokumen privat | Tanpa login, buka URL unduh dokumen pemain, bukti bayar, bukti hasil pertandingan | Ditolak; file tidak terunduh | |
| BE-SEC-09 | Bukti antar SSB | Dengan `SSB-B`, buka URL bukti pembayaran milik SSB-A | Ditolak | |
| BE-SEC-10 | Siswa di dashboard | Login akun siswa di `/app/login` | Tidak bisa masuk dashboard SSB (siswa hanya memakai PWA). Akun pelatih boleh masuk dengan menu terbatas sesuai izin perannya | |
| BE-SEC-11 | Impersonasi tercatat | Masuk sebagai SSB dari Platform, ubah satu data, keluar | Aksi tercatat atas nama operator; tombol keluar mengembalikan ke Platform | |

---

## Tahap 13 — Tampilan, responsif, dan aksesibilitas

| ID | Skenario | Langkah | Hasil yang diharapkan | Status |
|---|---|---|---|---|
| BE-UI-01 | Publik di HP | Buka beranda, kompetisi, pertandingan, berita, profil SSB pada lebar 375 px | Tidak ada konten terpotong atau scroll horizontal | |
| BE-UI-02 | Publik di tablet | Ulangi pada 768 px | Tata letak rapi | |
| BE-UI-03 | Dashboard di HP | Buka form pertandingan dan tabel di panel LTS/SSB pada 375 px | Form bisa diisi, tabel bisa digeser | |
| BE-UI-04 | Navigasi keyboard | Gunakan Tab di halaman login, form, dan dialog | Fokus terlihat dan urut; dialog bisa ditutup dengan Esc | |
| BE-UI-05 | Teks dan istilah | Periksa istilah di form pertandingan | Memakai "extra time", "Gol penalti", nama tim (bukan kandang/tandang) | |

---

## 4. Ringkasan hasil

| Tahap | Jumlah kasus | PASS | FAIL | BLOCKED | N/A |
|---|---|---|---|---|---|
| 0 Smoke & login | 16 | | | | |
| 1 Konfigurasi Platform | 11 | | | | |
| 2 Pendaftaran SSB | 14 | | | | |
| 3 Langganan | 9 | | | | |
| 4 Data master SSB | 12 | | | | |
| 5 Latihan & absensi | 11 | | | | |
| 6 Keuangan siswa | 18 | | | | |
| 7 Toko, rapor, konten | 16 | | | | |
| 8 Master LTS & pemain | 9 | | | | |
| 9 Kompetisi: pendaftaran | 19 | | | | |
| 10 Kompetisi: jalannya | 38 | | | | |
| 11 CMS & publik | 12 | | | | |
| 12 Hak akses | 11 | | | | |
| 13 Tampilan | 5 | | | | |
| **Total** | **201** | | | | |

**Kriteria lulus UAT:** semua kasus ⭐ `PASS`, tidak ada bug `Critical` atau `Major` yang terbuka, dan bug `Minor` sudah dicatat dengan rencana perbaikan.

## 5. Persetujuan

| Peran | Nama | Keputusan (Lulus / Lulus bersyarat / Tidak lulus) | Tanggal | Tanda tangan |
|---|---|---|---|---|
| QA | | | | |
| Product owner | | | | |
| Developer | | | | |

---

## Lampiran A — Catatan data uji

| Data | Nilai | Dibuat di kasus |
|---|---|---|
| Paket langganan | | BE-PLT-02 |
| SSB-A (nama, slug) | | BE-GAB-10 |
| SSB-B (nama, slug) | | BE-GAB-12 |
| Siswa uji PWA (username/NISN) | | BE-SSB-06 |
| Pelatih uji PWA | | BE-SSB-04 |
| Nomor tagihan siswa | | BE-KEU-05 |
| Kompetisi F1 / F2 / F3 / F4 | | BE-KMP-02 |
| Pertandingan dengan adu penalti | | BE-HSL-02 |
