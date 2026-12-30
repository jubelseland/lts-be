# Desain: Langganan SaaS untuk SSB

Tanggal: 2026-12-11. Status: menunggu persetujuan.

## 1. Tujuan

SSB membayar langganan ke Platform per bulan atau per tahun. Isi dashboard SSB mengikuti paket yang dibayar, dan dashboard terkunci bila langganan habis.

Berhasil bila:

- Platform bisa membuat paket, memberi trial, memverifikasi pembayaran, dan melihat tunggakan tanpa bantuan developer.
- SSB bisa memilih paket saat mendaftar, membayar, dan upgrade sendiri dari dashboard.

Gagal bila:

- SSB yang terkunci tidak bisa membayar.
- SSB yang sudah ada mendadak terkunci saat fitur dirilis.
- Uang SSB hangus saat upgrade.
- Ada data yang hilang karena penguncian atau pergantian paket.

Di luar cakupan: auto-debit, BTN VA (tidak disentuh), pengingat WhatsApp, kupon, batas jumlah siswa per paket, bayar langganan dari saldo dompet.

## 2. Batasan

- Fitur hanya aktif di mode SaaS Multi-Tenant (`DeploymentModePolicy::subscriptionBillingEnabled()`). Di mode Dedicated tidak ada paket, tagihan, maupun penguncian.
- Pembayaran memakai QRIS statis dengan unggah bukti dan verifikasi manual.
- Nominal disimpan sebagai bilangan bulat rupiah.
- Tidak menambah dependensi.

## 3. Pendekatan

Penyimpanan paket:

| Pendekatan | Untung rugi | Hasil |
|---|---|---|
| Paket ditulis tetap di kode | Cepat, tetapi ubah isi paket harus deploy | Ditolak |
| Paket di database, Platform mencentang modul | Fleksibel, sedikit lebih besar | Dipilih |
| Paket diatur lewat Peran & Izin | Tanpa konsep baru, tetapi merusak peran milik SSB | Ditolak |

Ganti paket di tengah masa aktif:

| Pendekatan | Untung rugi | Hasil |
|---|---|---|
| Invoice selisih prorata | Lazim, tetapi nominalnya tidak sama dengan harga paket | Ditolak |
| Platform memilih berlaku sekarang atau nanti | Fleksibel, tetapi dua aturan | Ditolak |
| Invoice baru seharga penuh, sisa paket lama jadi bonus hari | Satu aturan, tidak ada potongan harga atau refund | Dipilih |

## 4. Paket

Platform mengelola paket: nama, deskripsi, harga bulanan, harga tahunan, lama trial dalam hari (0 berarti tanpa trial), checklist modul, aktif, tampil di pendaftaran, urutan.

Modul yang selalu aktif dan tidak bisa dicentang: dashboard, profil akademi, pengguna, peran, Dompet Digital, halaman Paket.

Isi awal tiga paket (bisa diubah Platform):

| Modul yang bisa dicentang | Isi | Basic | Medium | Full |
|---|---|:-:|:-:|:-:|
| Siswa dan tim | siswa, kelompok usia, tim | ✓ | ✓ | ✓ |
| Personel | official, pelatih | ✓ | ✓ | ✓ |
| Latihan | jadwal, sesi, periode, kalender, absensi siswa | ✓ | ✓ | ✓ |
| Tagihan siswa | jenis tagihan, tagihan, pembayaran | ✓ | ✓ | ✓ |
| Kompetisi LTS | kompetisi tersedia, pendaftaran, tim kompetisi | ✓ | ✓ | ✓ |
| Pengumuman | pengumuman, notifikasi | ✓ | ✓ | ✓ |
| Absensi personel dan izin | absensi official dan pelatih, izin siswa dan personel | | ✓ | ✓ |
| Rapor dan prestasi | rapor, prestasi, kenaikan tahunan | | ✓ | ✓ |
| Keuangan lanjutan | aturan tagihan, override, beasiswa | | ✓ | ✓ |
| Konten publik | profil publik, galeri, banner | | ✓ | ✓ |
| Toko merchandise | produk, pesanan, QRIS marketplace | | | ✓ |
| Turnamen internal | turnamen, pertandingan | | | ✓ |
| Kesehatan | cedera, mitra, rujukan | | | ✓ |

Perubahan checklist langsung berlaku untuk semua SSB di paket itu. Perubahan harga berlaku di invoice berikutnya.

Akses ke modul butuh dua syarat: paket memuatnya dan peran pengguna mengizinkannya.

Catatan untuk developer:

- Peran `admin` melewati cek izin (`hasRole('admin') || hasPermission(...)`), jadi cek paket harus berdiri sendiri, tidak lewat izin.
- Kompetisi LTS dan turnamen internal sama-sama memakai izin `tournament.*`, jadi modul dipetakan ke resource dan halaman, bukan ke awalan kode izin.
- Cek paket juga berlaku untuk URL langsung, route export, dan API PWA, bukan hanya menu.

## 5. Siklus, trial, dan pendaftaran

- Bulanan: jumlah bulan diisi 1 sampai 11. Harga = harga bulanan × jumlah bulan, dibayar di muka.
- Tahunan: 12 bulan dengan harga tahunan.

Halaman `/gabung-ssb` mendapat bagian "04 Pilih paket": siklus, jumlah bulan, dan kartu paket yang berisi harga, lama trial, serta daftar modul.

Pilihan disimpan di pengajuan. Saat Admin LTS menyetujui, langganan dibuat dan trial dimulai dari tanggal persetujuan. Trial hanya sekali per SSB.

## 6. Invoice dan pembayaran

- Pengaturan "hari sebelum habis" berupa angka bebas (awal: 7). Pada hari itu invoice terbit dan peringatan muncul, baik untuk trial maupun langganan.
- Hanya ada satu invoice terbuka per SSB.
- Invoice menyimpan salinan nama paket, modul, harga, siklus, dan biaya MDR, sehingga perubahan paket tidak mengubah riwayat.
- SSB membayar lewat QRIS lalu mengunggah bukti. Platform menyetujui, atau menolak dengan alasan, lalu SSB bisa mengunggah ulang.
- SSB bisa melihat riwayat dan mengunduh invoice PDF.

Biaya MDR: konfigurasi memakai kebijakan biaya yang sudah ada (`PaymentFeePolicy`) dengan tujuan baru "langganan". Platform mengatur tarif MDR dan rasio penanggung: Platform, SSB, atau dibagi persentase. Nilai awal: ditanggung Platform. Bagian yang ditanggung SSB tampil sebagai baris terpisah di invoice.

QRIS: Platform bisa menyimpan banyak QRIS. Masing-masing dicentang dipakai untuk tagihan siswa, langganan, atau keduanya, dengan satu yang aktif per kegunaan. QRIS langganan tidak ikut mati saat metode QRIS untuk SSB dimatikan.

Masa aktif setelah disetujui:

- Perpanjangan yang dibayar sebelum terkunci menyambung dari akhir periode lama.
- Pembayaran setelah terkunci memulai periode baru dari tanggal disetujui.

## 7. Ganti paket

SSB membuka halaman Paket, melihat paket aktif, memilih paket yang lebih tinggi, dan membayar di halaman yang sama.

> Diperbarui 2026-12-30: upgrade kini bisa "Langsung ganti" (sisa hari paket lama dan sisa trial hangus, tanpa bonus hari) atau "Jadwalkan" ke periode berikutnya. Aturan bonus hari di bawah tidak berlaku lagi. Lihat `docs/superpowers/specs/2026-12-30-subscription-upgrade-now-or-scheduled-design.md`.

- Upgrade menerbitkan invoice baru seharga penuh paket baru. Paket baru aktif setelah pembayaran disetujui; sebelum itu paket lama tetap jalan.
- Sisa masa aktif lama diubah menjadi bonus hari di paket baru.
- Invoice perpanjangan yang belum dibayar dibatalkan dan diganti invoice upgrade. SSB bisa membatalkan upgrade yang belum dibayar, lalu invoice perpanjangan terbit lagi.
- Upgrade tidak bisa dibuat selagi ada bukti yang menunggu verifikasi.
- Turun paket berlaku di invoice berikutnya.
- Platform juga bisa mengganti paket SSB dengan aturan yang sama.

Contoh bonus hari: Basic Rp100.000 per 30 hari, tersisa 15 hari, naik ke Full Rp300.000 per 30 hari. Sisa nilai Rp50.000 setara 5 hari Full. SSB membayar Rp300.000 dan mendapat 35 hari.

Rumus, dihitung saat pembayaran disetujui:

- sisa nilai = nilai periode berjalan × sisa hari ÷ total hari periode
- bonus hari = sisa nilai ÷ (harga paket baru ÷ hari periode baru)

Nilai periode = harga yang dibayar (tanpa MDR) ditambah sisa nilai yang dibawa masuk, supaya upgrade berantai tetap benar.

## 8. Pengingat dan penguncian

SSB terkunci bila waktu sekarang melewati akhir masa aktif ditambah masa tenggang (pengaturan, awal 0 hari). Pengecualian: bukti yang diunggah sebelum habis dan masih menunggu verifikasi menahan penguncian. Bukti yang diunggah setelah terkunci tidak membuka kunci sampai disetujui.

Status dihitung langsung dari data, tidak menunggu proses terjadwal, sehingga persetujuan membuka kunci seketika.

| Bagian | Saat terkunci |
|---|---|
| Halaman Paket (invoice, bayar, riwayat) | Terbuka untuk admin SSB |
| Dompet dan penarikan saldo | Terbuka untuk admin SSB |
| Menu lain di dashboard | Terkunci. Staf lain diminta menghubungi admin |
| PWA pelatih dan official | Terkunci |
| PWA siswa | Hanya profil, notifikasi, serta melihat dan membayar tagihan |
| Halaman publik SSB | Tetap tampil |
| Daftar kompetisi baru | Terkunci |
| Pertandingan dan data kompetisi di LTS | Tidak terpengaruh |

## 9. Dashboard Platform

Grup menu "Langganan SaaS":

- Paket.
- Langganan SSB: paket, siklus, masa aktif, ganti paket, perpanjang trial atau masa aktif.
- Invoice dan verifikasi bukti.
- Pengaturan: hari sebelum habis, masa tenggang. MDR dan QRIS ada di menu pengaturan pembayaran yang sudah ada.
- Ringkasan: SSB aktif, trial, terkunci, pendapatan, tunggakan.

Setiap perubahan paket dan masa aktif dicatat beserta pelakunya.

## 10. Data

| Tabel | Isi utama |
|---|---|
| `subscription_plans` | nama, harga bulanan, harga tahunan, hari trial, modul, aktif, publik, urutan |
| `tenant_subscriptions` | satu per SSB: paket, siklus, jumlah bulan, awal dan akhir periode, nilai periode, akhir trial, paket berikutnya |
| `subscription_invoices` | nomor, jenis (perpanjangan atau upgrade), salinan paket, nominal, MDR, jatuh tempo, periode, bonus hari, status |
| `subscription_payment_proofs` | invoice, QRIS, berkas, status, alasan, peninjau |
| riwayat langganan | perubahan paket dan masa aktif |
| `platform_qris` | tambah kolom kegunaan |
| `tenant_applications` | tambah paket, siklus, jumlah bulan |

Penerbitan invoice dan notifikasi dijalankan perintah harian di `routes/console.php`. Bukti bayar disimpan dan diunduh dengan pola yang sama seperti bukti tagihan siswa.

## 11. Urutan pengerjaan

Tiap tahap disertai test Pest.

1. Paket, QRIS per kegunaan, langganan, pilihan paket di pendaftaran, trial.
2. Invoice, pembayaran, verifikasi, konfigurasi MDR.
3. Pengingat dan penguncian (web, API, kompetisi).
4. Pembatasan modul per paket, upgrade, dan turun paket.

## 12. Keputusan yang saya isi sendiri

Poin berikut belum Anda putuskan. Tolong periksa.

1. SSB lama dan SSB yang dibuat langsung oleh LTS tidak punya langganan: semua modul terbuka dan tidak terkunci sampai Platform memberi paket. Saat memberi paket, Platform memilih memberi masa aktif atau menerbitkan invoice.
2. Paket tanpa trial: SSB baru langsung mendapat invoice dan terkunci sampai dibayar.
3. SSB bisa menjadwalkan turun paket sendiri dari halaman Paket.
4. Naik atau turun paket ditentukan dari harga bulanan. Ganti siklus pada paket yang sama berlaku di invoice berikutnya.
5. Upgrade saat trial: sisa hari trial ditambahkan sebagai bonus hari.
6. Bonus hari dibulatkan ke atas.
7. Pengingat berupa banner dan notifikasi di dalam aplikasi, tanpa email.
8. Formulir pendaftaran siswa publik tetap menerima data selagi SSB terkunci.
9. Selagi terkunci, SSB tidak bisa mengurus roster kompetisi yang sedang berjalan dari dashboard-nya.
10. LTS yang masuk sebagai SSB terkunci melihat tampilan terkunci yang sama.

## 13. Diserahkan ke developer

Nama kelas, struktur resource Filament, cara memetakan modul ke resource dan route, tata letak halaman Paket, dan format nomor invoice.
