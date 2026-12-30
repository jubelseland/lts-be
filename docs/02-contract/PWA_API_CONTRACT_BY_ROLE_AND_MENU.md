# PWA API Contract by Role & Menu — Liga Top Skor

**Snapshot route:** 24 Oktober 2026 (dibandingkan dengan route terdaftar pada source repo). Seluruh path pada tabel berikut relatif terhadap `/api/v1`. Endpoint yang diawali `/pwa` memakai Sanctum, tenant middleware, dan pemeriksaan actor/ownership di controller atau service. Sumber route: `routes/api/pwa/*.php`.

**Langganan SSB:** SSB yang masa aktifnya habis dikunci dan paket membatasi modul, sehingga endpoint di bawah bisa menjawab 403 `SUBSCRIPTION_LOCKED` atau `FEATURE_NOT_IN_PLAN`. Lihat [Kontrak Langganan SSB](PWA_SUBSCRIPTION_CONTRACT.md).

## 1. Auth dan fungsi bersama

| Fungsi | Method | Path |
|---|---|---|
| Login password / reset | POST | `/auth/login`, `/auth/forgot-password`, `/auth/reset-password` |
| Sesi akun | GET/POST | `/auth/me`, `/auth/logout`, `/pwa/me` |
| Profil Akademi dan kontak | GET | `/pwa/ssb-profile`, `/pwa/admin-contacts` |
| Banner | GET | `/pwa/home/banners`, `/pwa/home/banners/{banner}` |
| Pengumuman | GET | `/pwa/announcements`, `/pwa/announcements/{announcement}` |
| Push token | POST/DELETE | `/pwa/push-tokens`, `/pwa/push-tokens/{registration}` |
| Notifikasi | GET/POST/DELETE | `/pwa/notifications`, `/pwa/notifications/unread-count`, `/pwa/notifications/read-all`, `/pwa/notifications/{id}/read`, `/pwa/notifications/{id}` |

Tidak ada route `/pwa/home`. Jika satu akun mempunyai beberapa actor contexts, client mengirim `active_actor` atau `X-Active-Actor`. Daftar konteks berasal dari `/auth/me`. Route bersama dan path Employee mengizinkan admin di middleware; action Employee tetap memeriksa actor/permission. Untuk admin, gunakan `/pwa/me` karena `/auth/me` tidak mendapat pengecualian admin.

## 2. Siswa

| Menu | Method dan path |
|---|---|
| Profil | GET/PATCH `/pwa/student/me`; POST `/pwa/student/me/photo`; PATCH `/pwa/student/me/password`; GET `/pwa/student/ssb-profile` |
| Wali dan dokumen | GET/POST `/pwa/student/guardians` (POST: `name`, `relation` father/mother/guardian; ayah dan ibu masing-masing satu, kirim ulang memperbarui data yang ada); PATCH `/pwa/student/guardians/{guardian}`; GET `/pwa/student/documents`, `/pwa/student/documents/types`, `/pwa/student/documents/{document}`, `/pwa/student/documents/{document}/download`; POST `/pwa/student/documents`; PATCH `/pwa/student/documents/{document}` |
| Tim/jadwal | GET `/pwa/student/team`, `/pwa/student/team/students`, `/pwa/student/sessions`, `/pwa/student/sessions/{session}` |
| Absensi | POST `/pwa/student/attendance/scan` (field `qr_code`, 5 digit); POST `/pwa/student/sessions/{session}/attendance/check-in` (GPS/selfie sesuai pengaturan); GET `/pwa/student/attendance`, `/pwa/student/attendance/summary` |
| Izin | GET `/pwa/student/leaves`, `/pwa/student/leaves/{leave}`; POST `/pwa/student/leaves` |
| Raport/prestasi | GET `/pwa/student/reports`, `/pwa/student/reports/{report}`, `/pwa/student/reports/{report}/download`, `/pwa/student/achievements`, `/pwa/student/achievements/{achievement}` |
| Turnamen | GET `/pwa/student/tournaments`, `/pwa/student/tournaments/{tournament}`, `/pwa/student/tournaments/{tournament}/sessions`, `/pwa/student/tournaments/{tournament}/matches` |
| Kesehatan | GET `/pwa/student/injuries`, `/pwa/student/injuries/{injury}`; POST `/pwa/student/injuries` (kategori, detail, foto opsional; status pending) |
| Tagihan | GET `/pwa/student/bills/summary`, `/pwa/student/bills`, `/pwa/student/payment-methods`, `/pwa/student/bills/{bill}`, `/pwa/student/bills/{bill}/payments`, `/pwa/student/bills/{bill}/payment-status`, `/pwa/student/bills/{bill}/receipt`, `/pwa/student/bills/{bill}/receipt.pdf`, `/pwa/student/bills/{bill}/receipt/download`, `/pwa/student/payment-history`; GET `/pwa/student/bills/{bill}/payment-quote`, `/pwa/student/bills/{bill}/payment-proofs`; POST `/pwa/student/bills/{bill}/payment-proofs` (QRIS + bukti) dan `/pwa/student/bills/{bill}/payment` (BTN VA). Detail: [Kontrak Pembayaran QRIS Siswa](PWA_STUDENT_QRIS_PAYMENT_CONTRACT.md) |

Siswa hanya mengakses data sendiri. Check-in sesi memerlukan sesi relevan, aktif, dan absensi terbuka; duplikat entri ditolak. Route scan QR tetap ada sebagai alur terpisah. Student injury adalah laporan yang harus ditinjau, bukan catatan cedera final yang langsung disetujui.

## 3. Pelatih

| Menu | Method dan path |
|---|---|
| Profil | GET/PATCH `/pwa/coach/me`; POST `/pwa/coach/me/photo`; PATCH `/pwa/coach/me/password` |
| Sesi | GET `/pwa/coach/sessions`, `/pwa/coach/sessions/{session}`; PATCH `/pwa/coach/sessions/{session}` |
| Absensi pelatih | POST `/pwa/coach/sessions/{session}/check-in`, `/pwa/coach/sessions/{session}/check-out`; GET `/pwa/coach/attendance`, `/pwa/coach/attendance/summary` |
| Absensi siswa | POST `/pwa/coach/sessions/{session}/attendance/open`, `/pwa/coach/sessions/{session}/attendance/close`, `/pwa/coach/sessions/{session}/complete`; GET `/pwa/coach/sessions/{session}/attendance/qr`, `/pwa/coach/sessions/{session}/attendance/qr/download`, `/pwa/coach/sessions/{session}/attendance`; PATCH `/pwa/coach/sessions/{session}/attendance/{student}` |
| Tim | GET `/pwa/coach/squads`, `/pwa/coach/squads/{squad}`, `/pwa/coach/squads/{squad}/students`, `/pwa/coach/squads/{squad}/attendance/summary` |
| Cedera | GET `/pwa/coach/injuries`, `/pwa/coach/injuries/{injury}`; POST `/pwa/coach/injuries/{injury}/approve`, `/pwa/coach/injuries/{injury}/reject` |
| Izin siswa | GET `/pwa/coach/student-leaves`, `/pwa/coach/student-leaves/{leave}`; POST `/pwa/coach/student-leaves/{leave}/approve`, `/pwa/coach/student-leaves/{leave}/reject` |
| Turnamen | GET `/pwa/coach/tournaments`, `/pwa/coach/tournaments/{tournament}`, `/pwa/coach/tournaments/{tournament}/teams`, `/pwa/coach/tournaments/{tournament}/matches` |
| Izin sendiri | Gunakan endpoint Employee leaves bila actor context mengizinkan |

Pelatih hanya melihat siswa/sesi/tim sesuai assignment. Check-in/out pelatih menggunakan GPS dan selfie sesuai pengaturan tenant. QR absensi siswa adalah kode sesi persisten, dapat dilihat dan diunduh.

## 4. Pegawai/official

| Menu/fungsi | Method dan path |
|---|---|
| Profil | GET/PATCH `/pwa/employee/me`; POST `/pwa/employee/me/photo`; PATCH `/pwa/employee/me/password` |
| Absensi harian | GET `/pwa/employee/attendance/today`, `/pwa/employee/attendance`, `/pwa/employee/attendance/summary`; POST `/pwa/employee/attendance/check-in`, `/pwa/employee/attendance/check-out` |
| Izin sendiri | GET `/pwa/employee/leaves/types`, `/pwa/employee/leaves`, `/pwa/employee/leaves/{leave}`; POST `/pwa/employee/leaves` |
| Operasional sesi berizin | POST `/pwa/employee/sessions`; GET `/pwa/employee/sessions`, `/pwa/employee/sessions/filters`, `/pwa/employee/sessions/{session}`, `/pwa/employee/squads/{squad}/students`; PATCH `/pwa/employee/sessions/{session}`, `/pwa/employee/sessions/{session}/reschedule` |
| Absensi sesi berizin | POST `/pwa/employee/sessions/{session}/attendance/open`, `/pwa/employee/sessions/{session}/attendance/close`, `/pwa/employee/sessions/{session}/complete`, `/pwa/employee/sessions/{session}/cancel`; GET `/pwa/employee/sessions/{session}/attendance/qr`, `/pwa/employee/sessions/{session}/attendance/qr/download`, `/pwa/employee/sessions/{session}/attendance`; PATCH `/pwa/employee/sessions/{session}/attendance/{student}` |
| Review berizin | GET `/pwa/employee/leave-requests`, `/pwa/employee/leave-requests/{leave}`, `/pwa/employee/student-leaves`, `/pwa/employee/student-leaves/{leave}`, `/pwa/employee/injuries`, `/pwa/employee/injuries/{injury}`; POST `/pwa/employee/leave-requests/{leave}/approve`, `/pwa/employee/leave-requests/{leave}/reject`, `/pwa/employee/student-leaves/{leave}/approve`, `/pwa/employee/student-leaves/{leave}/reject`, `/pwa/employee/injuries/{injury}/approve`, `/pwa/employee/injuries/{injury}/reject` |

Route operasional/review berada di prefix Employee tetapi tidak otomatis diberikan ke semua pegawai; service memeriksa permission. Absensi pribadi memakai GPS dan selfie kondisional, validasi lokasi tenant, serta aturan hari kerja.

## 5. Marketplace bersama

| Fungsi | Method dan path |
|---|---|
| Katalog | GET `/pwa/marketplace/categories`, `/pwa/marketplace/products`, `/pwa/marketplace/products/search`, `/pwa/marketplace/products/{product}`, `/pwa/marketplace/qris` |
| Favorit | GET `/pwa/marketplace/favorites`; POST/DELETE `/pwa/marketplace/products/{product}/favorite` |
| Keranjang | GET/DELETE `/pwa/marketplace/cart`; POST `/pwa/marketplace/cart/items`; PATCH/DELETE `/pwa/marketplace/cart/items/{item}` |
| Pesanan | POST `/pwa/marketplace/orders`; GET `/pwa/marketplace/orders`, `/pwa/marketplace/orders/{order}`; POST `/pwa/marketplace/orders/{order}/cancel` |

Setiap endpoint Marketplace memanggil pemeriksaan buyer Student/Coach di controller; `allow-admin` pada group shared saja tidak memberi admin akses katalog atau checkout. Produk dan item cart/order dapat mereferensikan ukuran dasar atau ukuran varian. Pembatalan milik buyer hanya untuk order pending.

Ukuran mengikuti kategori. Setiap kategori (termasuk `category` di dalam produk) membawa `size_scheme`: `apparel` (XS–XXXL, All Size), `shoe` (EU 28–46), `ball` (3, 4, 5), `accessory` (S–XL, All Size), atau `one_size` (All Size saja). Setiap objek ukuran (`sizes[]`, `variants[].sizes[]`, serta `product_size`/`variant_size` pada item cart dan order) membawa `size_label` untuk ditampilkan, misalnya `All Size`, `Size 5`, atau `40`. Nilai `size` tetap dikirim apa adanya dan daftar ukuran sudah terurut. Client menampilkan `size_label` dan tidak perlu menambah pilihan ukuran sendiri; `ALL_SIZE` berarti tanpa pilihan ukuran. Riwayat order tetap menyimpan `size_snapshot` mentah. Request cart dan checkout tidak berubah.

## 6. Tidak ada route aktif

Tidak ada `/pwa/home`, endpoint Guardian, API registrasi publik, REST CRUD admin/platform, atau endpoint rujukan cedera. Untuk bentuk respons dan aturan lintas domain lihat [API Contract](API_CONTRACT_LIGA-TOP-SKOR.md).
## 7. Aturan per menu yang perlu diikuti client

| Menu | Detail respons dan state |
|---|---|
| Profil/sesi akun | `GET /pwa/me` memuat konteks seperti respons login tanpa token. Jika akun memiliki lebih dari satu actor context, kirim `active_actor` pada body/query atau `X-Active-Actor`. Pilihan harus termasuk `actor_contexts` milik user. |
| Daftar siswa/pelatih | Banyak endpoint daftar mengembalikan array biasa; dengan `page` atau `per_page` helper mengembalikan struktur paginator di dalam `data`. Client membaca bentuk respons yang dipakai endpoint tersebut. |
| Absensi siswa | QR dan GPS adalah dua input berbeda untuk satu entri sesi. Setelah satu berhasil, permintaan kedua untuk siswa+sesi yang sama ditolak sebagai duplikat. Ringkasan menerima `period` bernilai `this_month`, `last_2_months`, `last_3_months`, `last_4_months`, atau `training_period`; `from`/`until` juga tersedia. |
| Izin | Pengajuan baru berstatus `submitted`. Coach dapat mengubah Student Leave ke `coach_approved` atau `rejected`; admin/pegawai berizin dapat mengambil keputusan akhir dari `submitted` atau `coach_approved`. Tidak ada timer auto-approve aktif. |
| Cedera | Laporan siswa berstatus `pending` sampai Coach/Admin meninjau. Penolakan membutuhkan catatan review. |
| Finance | Filter `status` daftar tagihan: `issued`, `partially_paid`, `paid`, `overdue`, `cancelled`. `payment-proofs` adalah alur QRIS dengan unggah bukti yang diverifikasi Platform ([Kontrak Pembayaran QRIS Siswa](PWA_STUDENT_QRIS_PAYMENT_CONTRACT.md)); `payment-attempts` dimatikan (410); `payment` memulai BTN VA dengan `Idempotency-Key`, sedangkan `payment-status` hanya membaca state lokal. Attempt/VA aktif bukan bukti lunas; pembayaran tercatat setelah konfirmasi yang tervalidasi. Lihat [BTN Student Billing API](../api/student-billing-btn-va.md). |
| Marketplace | `use_cart=true` membaca cart aktif jika `items` tidak dikirim; cart kosong menghasilkan `CART_EMPTY` (422). Buyer dapat membatalkan order `pending` miliknya saja. Order `completed` dicatat panel tenant, bukan lewat route buyer. Filter `in_stock=1` hanya menghitung stok yang bisa dibeli: ukuran aktif, varian aktif dengan ukuran aktif, atau stok dasar bila produk tidak punya ukuran/varian aktif. |

### Contoh request ringkas

`POST /api/v1/pwa/marketplace/orders` dapat dikirim sebagai `{"use_cart":true}` atau `{"items":[{"product_id":"<uuid>","quantity":1,"product_size_id":"<uuid>"}]}`. Untuk varian, kirim `variant_id` dan `variant_size_id` yang cocok, tanpa `product_size_id`. Harga akhir dan ketersediaan stok ditentukan server saat checkout; nilai harga dari client tidak dipakai.

`POST /api/v1/pwa/student/attendance/scan` memakai `{"qr_code":"12345"}` sebagai bentuk payload; angka contoh itu tidak menyatakan QR sesi aktif. Untuk absensi lokasi, gunakan multipart bila mengirim `selfie`.
