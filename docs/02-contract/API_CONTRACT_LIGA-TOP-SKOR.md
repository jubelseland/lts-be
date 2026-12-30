# API Contract — Liga Top Skor

**Snapshot route:** 24 Oktober 2026 (dibandingkan dengan route terdaftar pada source repo). **Base path:** `/api/v1`. Sumber otoritatif endpoint adalah `routes/api.php`, `routes/api/auth.php`, dan `routes/api/pwa/*.php`.

## 1. Cakupan

REST API berisi auth dan PWA. Panel tenant/Platform menggunakan Filament dan session; tidak ada REST `/admin/*`, `/platform/*`, atau `/public/*` pada route aktif. Semua endpoint PWA dilindungi `auth:sanctum`, middleware tenant, dan `api-access`; beberapa route shared memakai `api-access:allow-admin`. Route siswa/pelatih memakai middleware role tambahan.

## 2. Auth

| Method | Endpoint | Fungsi |
|---|---|---|
| POST | `/auth/login` | Password login dengan field `login` (email, username, atau NISN) dan `password` |
| POST | `/auth/forgot-password` | Mengirim kode verifikasi 6 angka ke email akun SSB (`{email}`) |
| POST | `/auth/reset-password` | Reset password memakai kode dari email (`{email, otp, password, password_confirmation}`) |
| POST | `/auth/logout` | Cabut token aktif |
| GET | `/auth/me` | Akun, role, permission, actor contexts, profil |

Login password mengeluarkan Sanctum bearer token. Lupa password memakai kode verifikasi yang dikirim ke email: berlaku 10 menit, sekali pakai, gugur setelah 5 kali salah, kirim ulang paling cepat 60 detik dan maksimal 5 kode per email per jam (`429 RATE_LIMITED` dengan `errors.retry_after_seconds`). Respons forgot-password selalu sama (`data: null`) baik email terdaftar maupun tidak, dan tidak pernah memuat token. Kode salah atau kedaluwarsa memberi `422 VALIDATION_ERROR`; reset berhasil mencabut semua bearer token akun. Endpoint auth yang terautentikasi memakai tenant scope. `active_actor` bernilai `student`, `coach`, atau `employee` dan bisa dibawa pada request atau header `X-Active-Actor`; bila akun punya beberapa konteks, endpoint domain mewajibkannya.

Admin dapat menerima token dan mengakses route shared yang mengizinkan admin. Middleware `EnsureApiAccess` juga mengizinkan admin pada path `/pwa/employee/*` melalui pengecualian path walaupun route memakai `api-access` biasa; controller masih memeriksa actor dan permission per aksi. Route Marketplace berada di group shared tetapi setiap endpoint Marketplace memeriksa buyer Student/Coach. `GET /auth/me` dan `POST /auth/logout` tidak mendapat pengecualian admin, sedangkan `GET /pwa/me` mendapatkannya.

## 3. Bentuk respons dan error

Controller API memakai trait `ApiResponse` dengan payload sukses berisi `success=true`, `message`, `data`, dan `meta` (serta `links` bila ada). Respons error berisi `success=false`, `message`, `error_code`, dan `errors`. Validasi Laravel mengembalikan 422; `ApiException` membawa kode domain. Gunakan kode aktual dari action untuk client (misalnya `ACTIVE_ACTOR_REQUIRED`, `RESOURCE_NOT_FOUND`, `SESSION_NOT_OPEN`, `ATTENDANCE_ALREADY_EXISTS`, `QR_TOKEN_INVALID`). Jangan mengandalkan daftar error lama yang belum muncul pada kode.

## 4. Kepemilikan dan isolasi

Tenant berasal dari User yang login, bukan parameter `tenant_id` bebas. Endpoint `me` dan `own` menurunkan Student/Employee/Coach dari akun. Resource lain harus cocok tenant dan scope roster/assignment. ID record tenant lain diperlakukan tidak dapat diakses. Permission web tetap terpisah dari actor PWA, tetapi service dapat memeriksa izin untuk aksi admin.

## 5. Absensi siswa

Ada dua endpoint berbeda:

- `POST /pwa/student/attendance/scan` menerima `qr_code` tepat 5 digit. Kode dikeluarkan oleh `AttendanceQrService`, disimpan di `training_sessions.attendance_qr_code`, dan berlaku untuk sesi itu selama aturan buka/tutup absensi mengizinkan. Kode tidak berotasi tiap menit.
- `POST /pwa/student/sessions/{session}/attendance/check-in` menerima GPS dan selfie sesuai aturan absensi tenant. Siswa harus berada dalam scope sesi, sesi aktif, dan absensi terbuka.
- Aturan absen mandiri (scan QR dan check-in) terhadap entri yang sudah ada di sesi itu:
  - Status: `hadir` bila absen sebelum atau tepat pada menit `start_time` sesi (zona waktu tenant), `terlambat` bila lewat. Tidak ada toleransi; `late_tolerance_minutes` hanya untuk absensi pegawai.
  - Belum ada entri: dibuat (`201`) dengan status di atas.
  - Entri `hadir`/`terlambat`: ditolak `409 ATTENDANCE_ALREADY_EXISTS`.
  - Entri `alpa`/`izin`/`sakit` dari pelatih/staf: ditimpa dengan status di atas dengan source QR/selfie (`200`, `data.overridden_status` berisi status lama, `message` menyebut keduanya).
  - Pelatih/staf boleh menimpa lagi hasil absen mandiri, dan siswa boleh menimpa ulang `alpa`/`izin`/`sakit` itu, selama absensi sesi dibuka. Setelah ditutup, scan/check-in siswa ditolak `422 SESSION_NOT_OPEN`.

Coach memakai `/pwa/coach/sessions/{session}/attendance/*` untuk membuka, melihat, menutup, serta mengunduh QR; aktor berizin pada route Employee mempunyai fungsi sesi serupa. Entri unik pada pasangan sesi+siswa.

## 6. Finance, marketplace, dan file

Tagihan menyimpan nominal snapshot; pembayaran manual memakai `payment_method_id`, sedangkan BTN VA mempunyai endpoint/lifecycle terpisah dan status lokal read-only. Siklus recurring menggunakan `finance_bills.period_key` serta `training_period_id` opsional. Marketplace memakai cart/favorite server-side, size/variant, QRIS, order, cancel milik buyer, dan penyelesaian order di panel. Pembayaran marketplace tidak masuk `finance_payments`.

Upload foto/dokumen memakai validasi tipe/ukuran pada endpoint terkait. Object path disimpan di database; respons file/URL berbeda menurut visibilitas. Konten bilingual memakai bentuk yang ditetapkan Resource/model terkait; tidak semua tabel bilingual.

## 7. Peta contract

Daftar endpoint per menu dan aktor ada di [PWA API Contract](PWA_API_CONTRACT_BY_ROLE_AND_MENU.md). Aksi panel serta permission ada di [Web Module Matrix](WEB_MODULE_PERMISSION_MATRIX.md). Status fitur produk ada di [PRD](../00-product/PRD_LIGA-TOP-SKOR.md). Tidak ada endpoint REST registrasi publik, akun wali, assessment, atau gateway pembayaran marketplace.
## 8. Payload penting untuk integrasi PWA

| Operasi | Input yang divalidasi | Hasil/aturan |
|---|---|---|
| `POST /auth/login` | `login` (email, username, atau NISN) dan `password`; `username` lama masih diterima sebagai fallback | Respons `data.token`, `user`, `roles`, `permissions`, `actor_contexts`, `active_actor`, dan `profiles`. |
| `POST /pwa/student/attendance/scan` | `qr_code` berupa tepat lima digit | Membuat satu entri siswa+sesi bila siswa berada dalam roster dan absensi dibuka; menimpa `alpa`/`izin`/`sakit` dari pelatih (lihat aturan absen mandiri). |
| `POST /pwa/student/sessions/{session}/attendance/check-in` | `latitude` (-90..90), `longitude` (-180..180), `selfie` opsional atau wajib menurut tenant | Lokasi diperiksa terhadap titik tenant yang mempunyai koordinat; foto disimpan privat. |
| `POST /pwa/student/leaves` dan `POST /pwa/employee/leaves` | `start_date`, `end_date` (tidak sebelum awal), `reason`, `attachment` opsional; Employee juga `leave_type` opsional | Status awal `submitted`; batas satu pengajuan per hari kalender tenant (pengajuan `rejected` tidak dihitung, `409 LEAVE_DAILY_LIMIT` bila melewati batas). |
| `POST /pwa/student/injuries` | `category` maksimal 100 karakter, `detail` maksimal 5000 karakter, `image` opsional | Status awal `pending`. |
| `GET /pwa/student/bills/{bill}/payment-quote` | Query `amount` opsional | Total transfer dan QRIS Platform. Lihat [Kontrak Pembayaran QRIS Siswa](PWA_STUDENT_QRIS_PAYMENT_CONTRACT.md). |
| `GET/POST /pwa/student/bills/{bill}/payment-proofs` | POST multipart: `proof_file`, `paid_at`; `amount`, `reference`, `notes` opsional | Riwayat dan unggah bukti QRIS; diverifikasi Platform. |
| `POST /pwa/student/bills/{bill}/payment-attempts` | | Dimatikan: 410 `OFFLINE_PAYMENT_DISABLED`. |
| `POST /pwa/student/bills/{bill}/payment` | Header `Idempotency-Key`; body `payment_method: "btn_va"` | Memulai BTN VA melalui lifecycle; hasil unknown tidak diulang otomatis. |
| `GET /pwa/student/bills/{bill}/payment-status` | Tidak ada payload pembayaran | Membaca status Finance/BTN lokal tanpa memanggil Inquiry BTN. |
| `POST /pwa/marketplace/cart/items` | `product_id`, `quantity` minimal 1; `variant_id` + `variant_size_id` atau `product_size_id` sesuai pilihan | Keranjang user disimpan di server. |
| `POST /pwa/marketplace/orders` | `items` nonkosong, setiap item membawa `product_id`, `quantity`, pilihan ukuran/varian; atau `use_cart=true` | Order `pending` dengan snapshot item dan stok dikurangi dalam transaksi. |

Respons sukses dari `ApiResponse` memiliki `success`, `message`, `data`, dan `meta`; `links` muncul bila disediakan controller. Daftar yang dipaginasi melalui helper umum berubah dari array biasa menjadi payload paginator di dalam `data` ketika request membawa `page` atau `per_page`. Helper membatasi `per_page` maksimal 100. Unduhan QR, dokumen, dan kwitansi dapat mengembalikan file/stream alih-alih JSON. Detail payload, idempotency, status/error, dan batas provider BTN ada pada [BTN Student Billing API](../api/student-billing-btn-va.md).

## 9. Semantik akses dan konsistensi

`POST /auth/login` dapat mengeluarkan token untuk admin tenant. Middleware pada `GET /auth/me` dan `POST /auth/logout` memanggil `ApiAccess` tanpa pengecualian admin, sehingga keduanya menghasilkan 403 untuk admin ber-role `admin`. `GET /pwa/me` berada di route shared dengan `allow-admin`. Path `pwa/employee/*` juga mendapat pengecualian admin dari `EnsureApiAccess` berdasarkan path, lalu controller menerapkan pemeriksaan identitas dan permission.

Error domain memakai `error_code` seperti `FORBIDDEN_ROLE`, `FORBIDDEN_PERMISSION`, `INVALID_ACTOR_CONTEXT`, `CART_EMPTY`, atau kode absensi sesuai aksi. Validasi memakai respons 422 Laravel; client perlu membaca `errors` per field bila ada. Timestamp operasional dipresentasikan menurut timezone tenant pada resource yang menerapkannya. URL lampiran privat umumnya URL sementara; jangan menyimpan URL itu sebagai identifier permanen.
