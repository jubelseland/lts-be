# Arsitektur Backend — Liga Top Skor

**Snapshot source:** 24 Oktober 2026. Versi terpasang: Laravel 13.30.1, Filament 5.7.8, Sanctum 4.3.3, Octane 2.19.1, Pest 3.8.7, dan `guava/calendar` 3.2.2 (`composer show --direct`). Isi database dan status deployment live tidak diverifikasi.

## 1. Permukaan aplikasi

`app/Providers/Filament/PlatformPanelProvider.php` dan `AppPanelProvider.php` memisahkan panel Platform dan tenant. Resource tenant berada di `app/Filament/App`, sedangkan manajemen tenant/platform user berada di `app/Filament/Platform`. REST API memakai prefix `/api/v1`: auth di `routes/api/auth.php`, PWA shared/student/coach/employee di `routes/api/pwa/*.php`. Tidak ada REST admin/platform CRUD terpisah.

## 2. Lapisan kode

Route mengarah ke controller API v1; endpoint PWA dikelompokkan dalam concern per actor. Controller memvalidasi input dan memanggil service/action/repository. Resource menyusun respons. Filament resource/page mengakses domain yang sama melalui service dan model. Model Eloquent berisi relasi, cast, dan sebagian invariant; seeder menyediakan permission sistem. Notifikasi dibuat oleh domain action dan push menggunakan token user.

`ApiAccess` memeriksa kelayakan akun API. `ActorContextResolver` memeriksa konteks aktif; middleware tenant dan `auth:sanctum` membatasi API. Query domain harus menegakkan tenant yang sama untuk parent dan FK terkait. Record PWA milik siswa/pegawai dibaca dari User login, bukan dari ID bebas client. Octane berjalan lama, sehingga state request tidak boleh disimpan pada singleton/static mutable.

## 3. Alur domain utama

- **Identitas:** `platform_users` terpisah dari `users` tenant; `user_roles` dan `role_permissions` menghubungkan katalog `permissions` global. Nomor telepon lintas jenis identity disimpan dalam canonical identity/phone registry dengan klaim E.164, status klaim, dan referensi ke pemilik nomor.
- **Siswa:** Student, Guardian, Document, status registrasi dan pemain, SquadMembership historis; penerimaan dapat menghubungkan User dan role siswa.
- **Pelatih dan latihan:** Employee → CoachProfile → CoachSquadAssignment; template jadwal membuat TrainingSession untuk Squad atau Tournament Team. Session aktual memegang jadwal dan absensi.
- **Kalender:** `calendar_events` bertipe holiday/event. `CalendarEventService` membatalkan sesi terjadwal dalam rentang blocking; generator melewati tanggal yang diblok.
- **Absensi:** Employee harian, Coach per session, Student per session. Lokasi tersimpan di `tenant_locations`; radius/selfie dan jam kerja di `attendance_settings`. QR siswa adalah kode lima digit persisten pada Session. Check-in siswa berbasis GPS/selfie tersedia sebagai route lain.
- **Izin dan kesehatan:** StudentLeave memakai review Coach dan/atau Admin tanpa auto-approve aktif; EmployeeLeave memakai review admin/aktor berizin. Injury berasal dari laporan siswa dan review pelatih/admin.
- **Keuangan:** rule/override/beasiswa → snapshot FinanceBill → PaymentAttempt → FinancePayment. PaymentMethod adalah katalog tenant. Receipt dapat diunduh.
- **Finance berulang dan BTN:** `BillType` menyimpan siklus, mode periode, cakupan penerima, serta aturan jatuh tempo. `RecurringFinanceBillIssuer` menerbitkan invoice berkala ke `finance_bills`. BTN VA memakai lifecycle account/operation, inquiry dan payment event; pencatatan Finance tetap melalui attempt/payment, dengan snapshot mode dan rute penerima.
- **Marketplace:** Product → ProductSize atau Variant → VariantSize; Cart/CartItem dan Favorite milik buyer; OrderItem menyimpan snapshot. Checkout dan pembatalan mengubah stok secara transaksional. QRIS adalah data/gambar tenant.
- **Komunikasi:** AnnouncementTarget menentukan penerima; Notification disimpan per User dan dapat dikirim push lewat UserPushToken.

## 4. Data, file, dan bahasa

Sebagian besar tabel domain ber-UUID dan memiliki `tenant_id`. `permissions` global; `platform_users` tidak tenant-scoped. `passkeys` menggunakan ID numerik sesuai paket. Konstraint unik kritis ada pada membership/attendance/order/SKU di migrasi. Migrasi bertahap dapat menghapus kolom yang tampak pada migrasi awal; lihat [ERD keadaan akhir](ERD_LIGA-TOP-SKOR.md).

Object storage S3-compatible dipakai untuk foto, dokumen siswa, file raport/prestasi, selfie, banner, gambar produk, dan lampiran. Database menyimpan path; URL dibentuk sesuai visibility. Konten yang dilokalkan disimpan sebagai JSON `id`/`en` pada sejumlah model; jangan menyimpulkan semua tabel bilingual.

## 5. Integrasi dan batas

PWA client mengakses API Sanctum; panel Filament menggunakan session. Login password, reset password, dan passkey berada di modul auth. Firebase push dan token perangkat berada di domain notifikasi. BTN VA memakai client outbound SNAP, lifecycle account/operation, dan event/inquiry ledger; callback inbound tetap fail-closed tanpa autentikator bank yang tersedia, sehingga implementasi lokal tidak membuktikan kesiapan live. Tidak ada service REST terpisah untuk CRUD panel, registrasi publik, atau pengiriman marketplace. Modul rujukan kesehatan lama masih menyisakan model/resource, tetapi migrasi akhir menghapus `injury_referrals`; status ini perlu dibaca sebagai keterbatasan implementasi, bukan alur aktif.

Lihat [PRD](../00-product/PRD_LIGA-TOP-SKOR.md), [kontrak API](../02-contract/API_CONTRACT_LIGA-TOP-SKOR.md), dan [handoff kalender](../calendar-modul/HANDOFF_KALENDER.md).
## 6. Pekerjaan terjadwal dan konsekuensinya

| Jadwal (`routes/console.php`) | Pelaksana | Dampak |
|---|---|---|
| Setiap hari 00:05 | `training-sessions:generate --days=14` | **Saat ini tidak sesuai signature command** yang hanya menerima `--tenant`. Scheduler tidak dapat diandalkan untuk generasi harian sampai argumen diperbaiki. Command manual tanpa `--days` memproses seluruh rentang template aktif. |
| Setiap hari 01:00 | Prune token Sanctum | Menghapus token kadaluarsa dengan logika pengecualian tertentu untuk User yang terkait Employee. |
| 1 Januari 00:30 | `squads:promote-automatically` | Menerapkan progression rule pada membership aktif dan mencatat `promotion_runs`. |
| Setiap menit | `AutoCompleteOpenedTrainingSessions` | Menyelesaikan sesi yang memenuhi aturan auto-complete setelah jam 18:00 waktu tenant. |
| Setiap hari 00:10 | `finance:bills:generate-recurring` | Menerbitkan tagihan recurring sesuai siklus, penerima, dan aturan jatuh tempo bill type. |

Scheduler memerlukan runner Laravel yang aktif di deployment agar pekerjaan di atas berjalan. Status aktual runner dan antrean deployment tidak diverifikasi pada snapshot ini.

## 7. Integritas transaksi dan batas domain

| Domain | Mekanisme yang tampak pada source |
|---|---|
| Penugasan pelatih | Service mengunci Squad sebelum assign/replace. Migrasi akhir membuat unique index parsial satu assignment aktif per tenant+Squad; service juga melarang satu Coach aktif di lebih dari satu Squad. |
| Promosi siswa | Eksekusi manual dan otomatis memakai transaksi, menutup membership lama, membuat membership tujuan, dan mencatat run yang unik per tenant+tanggal efektif. |
| Absensi siswa | Unique pasangan session+student di database; service memeriksa status sesi, roster, dan absensi terbuka. QR disimpan pada sesi; keunikan kode dicek aplikasi, bukan unique index database. |
| Finance | Bill menyimpan snapshot nominal/diskon. Attempt pending dan pembayaran selesai berbeda; settlement memperbarui total/status bill. |
| Finance recurring / BTN | Issuer memakai periode dan penerima untuk mencegah penerbitan invoice berulang yang sama. Create VA tidak otomatis membuat Finance payment; event bank yang lolos verifikasi dan pencocokan yang memposting pembayaran. |
| Marketplace | Checkout mengunci row pilihan stok, membuat order/item snapshot, lalu mengurangi stok dalam transaksi. Pembatalan order pending mengembalikan stok. |

## 8. Batas observasi arsitektur

Dokumen ini berdasarkan source, migrasi, route, dan test yang tersedia. Database PostgreSQL lokal tidak terhubung saat pembaruan; skema live, data yang telah bermigrasi, konfigurasi antrean, dan pekerjaan scheduler di deployment belum dibuktikan. Perilaku penting yang belum konsisten pada source adalah argumen `--days` pada scheduler dan pengecualian admin berbasis path di `EnsureApiAccess`: `pwa/employee/*` mengizinkan admin, tetapi `auth/me` dan `auth/logout` tidak.
