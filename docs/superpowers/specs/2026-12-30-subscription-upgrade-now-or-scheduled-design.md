# Desain: Upgrade paket langsung atau dijadwalkan

Tanggal: 2026-12-30. Status: menunggu persetujuan.

Menggantikan keputusan 2026-12-11 "tidak ada dua mode ganti paket" di [desain langganan SaaS](2026-12-11-saas-subscription-design.md). Aturan lain di dokumen itu tetap berlaku.

## 1. Tujuan

SSB yang upgrade paket bisa memilih kapan paket baru berlaku: sekarang, dengan membayar penuh, atau setelah periode berjalan habis, tanpa kehilangan hari yang sudah dibayar. Aturannya harus sederhana dan sama, baik upgrade dilakukan admin SSB maupun admin Platform.

Berhasil bila:

- Admin SSB bisa upgrade langsung dan memakai modul paket baru begitu pembayaran di-ACC.
- Admin SSB yang tidak mau kehilangan sisa hari bisa menjadwalkan upgrade ke periode berikutnya.
- Sebelum membayar upgrade langsung, SSB tahu berapa hari yang akan hangus.

Gagal bila:

- SSB kehilangan sisa hari tanpa diberi tahu sebelum membayar.
- Upgrade dari Platform mengikuti aturan yang berbeda dari upgrade oleh SSB.

## 2. Aturan

Upgrade dan downgrade tetap ditentukan oleh harga per bulan (`SubscriptionPlan::isPricierThan`), termasuk saat yang diganti hanya siklusnya.

**Upgrade, dua pilihan:**

- **Langsung ganti.** SSB membayar penuh harga paket baru (QRIS + unggah bukti, seperti alur upgrade sekarang). Selama menunggu ACC, paket lama tetap berjalan. Setelah di-ACC, paket baru aktif. Periodenya mulai pada tanggal ACC dan berakhir setelah siklus paket baru selesai. Sisa hari paket lama hangus, termasuk sisa trial dan hari gratis sebelum periode berbayar. Tidak ada hari bonus.
- **Jadwalkan.** Tidak ada pembayaran sekarang. Paket baru disimpan sebagai perubahan terjadwal (`next_plan_id`, `next_month_count`), ditagih di tagihan perpanjangan berikutnya, dan berlaku setelah periode berjalan habis. Sisa hari tidak hilang.

**Downgrade:** hanya bisa dijadwalkan, seperti sekarang.

**Tetap seperti sekarang:**

- "Batalkan upgrade" untuk tagihan upgrade yang belum dibayar.
- "Batalkan jadwal" untuk perubahan terjadwal.
- Upgrade langsung menghapus perubahan terjadwal yang ada.
- Tagihan lama yang mencatat `bonus_days` tetap menampilkannya di kwitansi.

## 3. Tampilan

**Dashboard SSB, menu Paket.** Kartu paket tetap satu tombol. Untuk upgrade, modal dibuka dengan pilihan **Langsung ganti** / **Jadwalkan**:

- Langsung ganti: ringkasan pembayaran, QRIS, unggah bukti, dan peringatan seperti "Sisa 12 hari paket Basic (berlaku sampai 11 Jan 2027) akan hangus saat pembayaran disetujui. Paket Pro berlaku 30 hari sejak disetujui." Tombol: "Kirim bukti pembayaran".
- Jadwalkan: keterangan kapan paket baru berlaku dan harganya di tagihan berikutnya. Tombol: "Jadwalkan".

Downgrade tetap memakai modal "Jadwalkan" yang sekarang.

**Dashboard Platform, Langganan SSB, "Ganti paket".** Untuk upgrade, form mendapat pilihan yang sama. "Langsung ganti" menerbitkan tagihan upgrade yang dibayar SSB; paket baru aktif setelah di-ACC. Keterangan modal diperbarui sesuai aturan baru.

## 4. Cara membangun

Dipilih: satu tombol, pilihan di dalam modal.

Pilihan lain yang dipertimbangkan:

- Dua tombol terpisah di kartu ("Upgrade sekarang" dan "Jadwalkan upgrade"). Ditolak: kartu jadi ramai dan tidak seragam dengan kartu downgrade.
- Pengaturan Platform "sisa hari hangus atau jadi bonus". Ditolak: user sudah memutuskan hangus, dan kode hari bonus harus tetap dirawat.

Garis besar:

- `SubscriptionService::changePlan` menerima pilihan mode. Untuk upgrade, mode langsung memakai jalur tagihan upgrade yang ada, dan mode jadwal memakai jalur `next_plan_id` yang dipakai downgrade. Untuk downgrade, mode langsung diabaikan dan perubahan tetap dijadwalkan (keputusan Claude: hasilnya sama dengan "hanya dijadwalkan", tanpa merusak pemanggil lama seperti "Batalkan perubahan").
- Saat tagihan upgrade di-ACC (`SubscriptionPaymentService`), periode dihitung dari tanggal ACC tanpa hari bonus, dan `bonus_days` diisi 0.
- `upgradeBonusDays`, `estimatedBonusDays`, dan perhitungan bonus di `SubscriptionCalculator` dihapus bila tidak dipakai tempat lain. Kolom `bonus_days` tetap ada.

## 5. Diserahkan ke pembangun

- Pilihan yang terpilih saat modal dibuka, serta label dan teks peringatan persisnya.
- Cara menghitung "sisa X hari" di peringatan. Mengikuti `unusedPeriod` sudah cukup, ditambah sisa trial atau hari gratis.
- Test: upgrade langsung tanpa bonus (termasuk dari trial), upgrade terjadwal ditagih di perpanjangan dan berlaku setelah periode habis, downgrade menolak mode langsung, dan pilihan yang sama di Platform.
