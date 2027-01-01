# Kontrak API PWA: Langganan SSB

Untuk tim front end (PWA). Diperbarui 11 Desember 2026.

Contoh respons di dokumen ini diambil dari respons nyata backend (ID, nama, dan domain disamarkan).

## 1. Apa yang berubah

SSB sekarang berlangganan paket kepada Platform. Dua hal berpengaruh ke PWA:

1. **SSB terkunci** bila masa aktifnya habis dan belum dibayar.
2. **Paket membatasi modul.** Modul di luar paket ditolak oleh API.

| Perubahan | Yang harus dilakukan FE |
|---|---|
| Field baru `data.subscription` pada respons sesi | Baca untuk menyembunyikan menu dan menampilkan layar terkunci |
| Error baru `SUBSCRIPTION_LOCKED` (403) | Tampilkan layar terkunci |
| Error baru `FEATURE_NOT_IN_PLAN` (403) | Sembunyikan fitur |
| Tipe notifikasi baru `subscription_reminder` (hanya admin SSB) | Lihat bagian 7.4 |

Tidak ada endpoint baru, tidak ada endpoint yang dihapus, dan bentuk respons lama tidak berubah. Pembayaran langganan dilakukan admin SSB di dashboard web, **tidak ada di PWA**.

## 2. Aturan umum

Server memeriksa berurutan:

1. Token dan peran (401, atau 403 `FORBIDDEN_ROLE`, seperti sekarang).
2. SSB terkunci → 403 `SUBSCRIPTION_LOCKED`.
3. Modul tidak ada di paket → 403 `FEATURE_NOT_IN_PLAN`.

Pemeriksaan dilakukan di setiap request. Begitu pembayaran disetujui Platform, akses terbuka seketika **tanpa login ulang**.

## 3. Field `subscription`

Ada di `data.subscription` pada:

- `POST /api/v1/auth/login`
- `GET /api/v1/auth/me`
- `GET /api/v1/pwa/me`

Untuk actor admin, pakai `/pwa/me` seperti sebelumnya. Nilainya sama untuk semua peran dalam satu SSB, dan tidak memuat nominal apa pun.

| Field | Tipe | Arti |
|---|---|---|
| `managed` | boolean | `false` bila SSB tidak dikenai langganan |
| `state` | string | Lihat tabel di bawah |
| `locked` | boolean | `true` bila akses dibatasi. **Pakai ini untuk logika kunci** |
| `days_left` | integer atau `null` | Sisa hari sampai `active_until`. `0` berarti hari terakhir **atau** sudah lewat. `null` bila belum pernah aktif atau tidak dikenai langganan |
| `active_until` | `YYYY-MM-DD` atau `null` | Hari terakhir masa aktif (termasuk hari itu), kalender Asia/Jakarta |
| `features` | array string | Kode modul dalam paket (bagian 6) |

Bila `data.subscription` bernilai `null` (akun tanpa SSB), perlakukan seperti `unmanaged`.

| `state` | `locked` | Arti | Saran tampilan |
|---|---|---|---|
| `unmanaged` | `false` | SSB tidak dikenai langganan. Semua modul terbuka | Tidak ada |
| `trial` | `false` | Masa percobaan | Tidak ada |
| `active` | `false` | Aktif. Termasuk SSB berpaket tanpa harga yang sudah lewat `active_until` (`days_left` `0`): tidak ada yang bisa ditagih, jadi tidak dikunci | Tidak ada |
| `expiring` | `false` | Hampir habis (batas hari diatur Platform, awal 7). Menang atas `trial` | Banner opsional |
| `grace` | `false` | Sudah lewat `active_until` tetapi belum dikunci: masih masa tenggang, atau bukti bayar sedang diverifikasi | Banner opsional |
| `locked` | `true` | Terkunci | Layar terkunci |

> **Penting:**
> - Jangan menghitung status kunci sendiri dari `active_until` atau `days_left`. Pakai `locked`. SSB yang sudah lewat tanggal bisa saja masih terbuka (`grace`).
> - Saat terkunci, `features` **tetap berisi modul paketnya**, tidak dikosongkan. Periksa `locked` lebih dulu, baru `features`.

### 3.1 Contoh respons sesi

Letak field di respons `GET /pwa/me` (login sama, ditambah `token`):

```json
{
  "success": true,
  "message": "Profil berhasil diambil",
  "data": {
    "user": { "…": "…" },
    "roles": ["siswa"],
    "permissions": [],
    "actor_contexts": ["student"],
    "active_actor": "student",
    "profiles": { "…": "…" },
    "subscription": {
      "managed": false,
      "state": "unmanaged",
      "locked": false,
      "days_left": null,
      "active_until": null,
      "features": [
        "students", "personnel", "training", "student_billing", "competition",
        "announcement", "personnel_attendance", "achievement", "advanced_finance",
        "public_content", "marketplace", "tournament", "health"
      ]
    }
  },
  "meta": null
}
```

Contoh isi `data.subscription` untuk SSB berlangganan paket Basic:

**Aktif**

```json
{
  "managed": true,
  "state": "active",
  "locked": false,
  "days_left": 20,
  "active_until": "2026-12-31",
  "features": ["students", "personnel", "training", "student_billing", "competition", "announcement"]
}
```

**Hampir habis**

```json
{
  "managed": true,
  "state": "expiring",
  "locked": false,
  "days_left": 5,
  "active_until": "2026-12-16",
  "features": ["students", "personnel", "training", "student_billing", "competition", "announcement"]
}
```

**Terkunci**

```json
{
  "managed": true,
  "state": "locked",
  "locked": true,
  "days_left": 0,
  "active_until": "2026-12-10",
  "features": ["students", "personnel", "training", "student_billing", "competition", "announcement"]
}
```

SSB yang belum pernah aktif (paket tanpa trial, invoice pertama belum dibayar) juga `locked`, dengan `days_left` dan `active_until` bernilai `null`.

## 4. Error

HTTP 403 untuk keduanya.

```json
{
  "success": false,
  "message": "Layanan SSB sedang dinonaktifkan. Hubungi admin SSB Anda.",
  "error_code": "SUBSCRIPTION_LOCKED",
  "errors": null
}
```

```json
{
  "success": false,
  "message": "Fitur ini tidak termasuk dalam paket SSB Anda.",
  "error_code": "FEATURE_NOT_IN_PLAN",
  "errors": null
}
```

| `error_code` | Yang dilakukan FE |
|---|---|
| `SUBSCRIPTION_LOCKED` | Muat ulang `/pwa/me`, lalu tampilkan layar terkunci |
| `FEATURE_NOT_IN_PLAN` | Muat ulang `/pwa/me` (paket mungkin baru berubah), sembunyikan menu terkait. Jangan tampilkan sebagai error server dan jangan logout |

**Jangan memperlakukan 403 ini seperti sesi habis.** Token tetap berlaku.

## 5. Saat terkunci

Login, logout, dan pembacaan sesi selalu bisa untuk semua peran.

| Peran | Yang tetap terbuka (path setelah `/api/v1`) |
|---|---|
| Semua peran | `/auth/*`, `/pwa/me`, `/pwa/ssb-profile`, `/pwa/admin-contacts`, `/pwa/push-tokens` |
| Tambahan untuk siswa | `/pwa/notifications*`, `/pwa/student/me*`, `/pwa/student/guardians*`, `/pwa/student/ssb-profile`, `/pwa/student/bills*`, `/pwa/student/payment-history`, `/pwa/student/payment-methods` |
| Pelatih, official, admin | Tidak ada tambahan. Profil actor (`/pwa/coach/me`, `/pwa/employee/me`) dan notifikasi **ikut terkunci** |

Akun yang punya peran `siswa` mendapat daftar siswa.

Terkunci untuk siswa: sesi, absensi, izin, rapor, prestasi, turnamen, cedera, dokumen, tim, pengumuman, banner, dan toko.

**Tagihan siswa tetap bisa dibayar**, termasuk QRIS dan unggah bukti ([kontrak QRIS](PWA_STUDENT_QRIS_PAYMENT_CONTRACT.md)), selama modul `student_billing` ada di paket SSB.

Halaman publik SSB dan formulir pendaftaran siswa di web tetap tampil.

## 6. Modul paket

| Kode | Nama | Basic | Medium | Full | Menu PWA yang terpengaruh |
|---|---|:-:|:-:|:-:|---|
| `students` | Siswa dan tim | ✓ | ✓ | ✓ | Tidak ada (profil dan tim selalu terbuka) |
| `personnel` | Personel | ✓ | ✓ | ✓ | Tidak ada |
| `training` | Latihan | ✓ | ✓ | ✓ | Jadwal, sesi, absensi siswa, check-in sesi pelatih |
| `student_billing` | Tagihan siswa | ✓ | ✓ | ✓ | Tagihan, pembayaran, riwayat |
| `competition` | Kompetisi LTS | ✓ | ✓ | ✓ | Tidak ada |
| `announcement` | Pengumuman | | ✓ | ✓ | Pengumuman |
| `personnel_attendance` | Absensi personel dan izin | | ✓ | ✓ | Absensi harian official, riwayat absensi pelatih, semua izin |
| `achievement` | Rapor dan prestasi | | ✓ | ✓ | Rapor, prestasi |
| `advanced_finance` | Keuangan lanjutan | | | ✓ | Tidak ada |
| `public_content` | Konten publik | ✓ | ✓ | ✓ | Banner beranda |
| `marketplace` | Toko merchandise | | | ✓ | Seluruh toko |
| `tournament` | Turnamen internal (tidak ditawarkan lagi) | | | | `/pwa/{student,coach}/tournaments` selalu ditolak untuk SSB berlangganan |
| `health` | Kesehatan | | | ✓ | Cedera |

Turnamen internal tidak bisa dipilih di paket mana pun: SSB tidak membuat turnamen sendiri, tetapi mengikuti kompetisi LTS lewat `competition`. Jangan jadikan `tournament` sebagai menu PWA.

Kolom Basic, Medium, dan Full adalah **isi awal**. Platform bisa mengubah isi paket kapan saja, jadi **tentukan menu dari `features`, bukan dari nama paket**.

Yang mudah terlewat pada paket Basic:

- Pengumuman: `GET /pwa/announcements` ditolak. Sembunyikan menu pengumuman bila `announcement` tidak ada. Kotak notifikasi (`/pwa/notifications`) tetap terbuka.
- Beranda: `GET /pwa/home/banners` terbuka di Basic, tetapi tetap jangan dipanggil bila Platform mengeluarkan `public_content` dari paket.
- Pelatih bisa check-in dan check-out **sesi** (`training`), tetapi tidak bisa melihat riwayat absensinya (`personnel_attendance`).
- Official tidak bisa check-in harian.
- Siswa tidak bisa mengajukan izin.

## 7. Perilaku yang diharapkan

### 7.1 Menu

```
GET /pwa/me
  ├─ subscription.locked = true
  │     ├─ siswa  → hanya Profil, Notifikasi, Tagihan + keterangan "Layanan SSB sedang dinonaktifkan"
  │     └─ lainnya → layar terkunci penuh: pesan, kontak admin, tombol logout
  └─ subscription.locked = false
        └─ tampilkan hanya menu yang modulnya ada di subscription.features
```

Menu yang modulnya tidak ada di paket **disembunyikan**, bukan ditampilkan dalam keadaan mati.

### 7.2 Layar terkunci

Teks: `Layanan SSB sedang dinonaktifkan. Hubungi admin SSB Anda.` Kontak diambil dari `GET /pwa/admin-contacts` dan `GET /pwa/ssb-profile`, keduanya tetap terbuka. Sediakan tombol "Coba lagi" yang memuat ulang `/pwa/me`.

### 7.3 Kapan memuat ulang

Saat login, saat aplikasi dibuka atau kembali aktif, saat pull-to-refresh di beranda, dan saat menerima salah satu dari dua error di bagian 4. Tidak ada push saat status berubah.

### 7.4 Notifikasi

`subscription_reminder` dikirim ke **admin SSB**, satu kali per invoice, saat langganan hampir habis, dalam masa tenggang, atau terkunci. `data`: `{ "invoice_id", "due_on" }`. Tidak ada halaman invoice di PWA, jadi saat diklik cukup tampilkan isi notifikasi (isinya sudah mengarahkan ke menu Paket di dashboard web). Siswa, pelatih, dan official tidak menerimanya.

Saat SSB terkunci, hanya siswa yang bisa membuka daftar notifikasi.

## 8. Endpoint dan modul

Path setelah `/api/v1`. Kolom **Modul** `-` berarti tidak bergantung paket. Kolom **Saat terkunci** berlaku untuk peran pada judul bagian.

### 8.1 Bersama (semua peran)

| Method | Path | Modul | Saat terkunci |
|---|---|---|---|
| GET | `/pwa/admin-contacts` | - | Terbuka |
| GET | `/pwa/announcements` | `announcement` | Terkunci |
| GET | `/pwa/announcements/{announcement}` | `announcement` | Terkunci |
| GET | `/pwa/home/banners` | `public_content` | Terkunci |
| GET | `/pwa/home/banners/{banner}` | `public_content` | Terkunci |
| GET, DELETE | `/pwa/marketplace/cart` | `marketplace` | Terkunci |
| POST | `/pwa/marketplace/cart/items` | `marketplace` | Terkunci |
| PATCH, DELETE | `/pwa/marketplace/cart/items/{item}` | `marketplace` | Terkunci |
| GET | `/pwa/marketplace/categories` | `marketplace` | Terkunci |
| GET | `/pwa/marketplace/favorites` | `marketplace` | Terkunci |
| POST, GET | `/pwa/marketplace/orders` | `marketplace` | Terkunci |
| GET | `/pwa/marketplace/orders/{order}` | `marketplace` | Terkunci |
| POST | `/pwa/marketplace/orders/{order}/cancel` | `marketplace` | Terkunci |
| GET | `/pwa/marketplace/products` | `marketplace` | Terkunci |
| GET | `/pwa/marketplace/products/search` | `marketplace` | Terkunci |
| GET | `/pwa/marketplace/products/{product}` | `marketplace` | Terkunci |
| POST, DELETE | `/pwa/marketplace/products/{product}/favorite` | `marketplace` | Terkunci |
| GET | `/pwa/marketplace/qris` | `marketplace` | Terkunci |
| GET | `/pwa/me` | - | Terbuka |
| GET, DELETE | `/pwa/notifications` | - | Terbuka untuk siswa saja |
| POST | `/pwa/notifications/read-all` | - | Terbuka untuk siswa saja |
| GET | `/pwa/notifications/unread-count` | - | Terbuka untuk siswa saja |
| DELETE | `/pwa/notifications/{id}` | - | Terbuka untuk siswa saja |
| POST | `/pwa/notifications/{id}/read` | - | Terbuka untuk siswa saja |
| POST | `/pwa/push-tokens` | - | Terbuka |
| DELETE | `/pwa/push-tokens/{registration}` | - | Terbuka |
| GET | `/pwa/ssb-profile` | - | Terbuka |

### 8.2 Siswa

| Method | Path | Modul | Saat terkunci |
|---|---|---|---|
| GET | `/pwa/student/achievements` | `achievement` | Terkunci |
| GET | `/pwa/student/achievements/{achievement}` | `achievement` | Terkunci |
| GET | `/pwa/student/attendance` | `training` | Terkunci |
| POST | `/pwa/student/attendance/scan` | `training` | Terkunci |
| GET | `/pwa/student/attendance/summary` | `training` | Terkunci |
| GET | `/pwa/student/bills` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/summary` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/{bill}` | `student_billing` | Terbuka |
| POST | `/pwa/student/bills/{bill}/payment` | `student_billing` | Terbuka |
| POST | `/pwa/student/bills/{bill}/payment-attempts` | `student_billing` | Terbuka |
| GET, POST | `/pwa/student/bills/{bill}/payment-proofs` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/{bill}/payment-quote` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/{bill}/payment-status` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/{bill}/payments` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/{bill}/receipt` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/{bill}/receipt.pdf` | `student_billing` | Terbuka |
| GET | `/pwa/student/bills/{bill}/receipt/download` | `student_billing` | Terbuka |
| GET, POST | `/pwa/student/documents` | - | Terkunci |
| GET | `/pwa/student/documents/types` | - | Terkunci |
| PATCH, GET | `/pwa/student/documents/{document}` | - | Terkunci |
| GET | `/pwa/student/documents/{document}/download` | - | Terkunci |
| GET | `/pwa/student/guardians` | - | Terbuka |
| PATCH | `/pwa/student/guardians/{guardian}` | - | Terbuka |
| GET, POST | `/pwa/student/injuries` | `health` | Terkunci |
| GET | `/pwa/student/injuries/{injury}` | `health` | Terkunci |
| GET, POST | `/pwa/student/leaves` | `personnel_attendance` | Terkunci |
| GET | `/pwa/student/leaves/{leave}` | `personnel_attendance` | Terkunci |
| GET, PATCH | `/pwa/student/me` | - | Terbuka |
| PATCH | `/pwa/student/me/password` | - | Terbuka |
| POST | `/pwa/student/me/photo` | - | Terbuka |
| GET | `/pwa/student/payment-history` | `student_billing` | Terbuka |
| GET | `/pwa/student/payment-methods` | `student_billing` | Terbuka |
| GET | `/pwa/student/reports` | `achievement` | Terkunci |
| GET | `/pwa/student/reports/{report}` | `achievement` | Terkunci |
| GET | `/pwa/student/reports/{report}/download` | `achievement` | Terkunci |
| GET | `/pwa/student/sessions` | `training` | Terkunci |
| GET | `/pwa/student/sessions/{session}` | `training` | Terkunci |
| POST | `/pwa/student/sessions/{session}/attendance/check-in` | `training` | Terkunci |
| GET | `/pwa/student/ssb-profile` | - | Terbuka |
| GET | `/pwa/student/team` | - | Terkunci |
| GET | `/pwa/student/team/students` | - | Terkunci |
| GET | `/pwa/student/tournaments` | `tournament` | Terkunci |
| GET | `/pwa/student/tournaments/{tournament}` | `tournament` | Terkunci |
| GET | `/pwa/student/tournaments/{tournament}/matches` | `tournament` | Terkunci |
| GET | `/pwa/student/tournaments/{tournament}/sessions` | `tournament` | Terkunci |

### 8.3 Pelatih

| Method | Path | Modul | Saat terkunci |
|---|---|---|---|
| GET | `/pwa/coach/attendance` | `personnel_attendance` | Terkunci |
| GET | `/pwa/coach/attendance/summary` | `personnel_attendance` | Terkunci |
| GET | `/pwa/coach/injuries` | `health` | Terkunci |
| GET | `/pwa/coach/injuries/{injury}` | `health` | Terkunci |
| POST | `/pwa/coach/injuries/{injury}/approve` | `health` | Terkunci |
| POST | `/pwa/coach/injuries/{injury}/reject` | `health` | Terkunci |
| GET, PATCH | `/pwa/coach/me` | - | Terkunci |
| PATCH | `/pwa/coach/me/password` | - | Terkunci |
| POST | `/pwa/coach/me/photo` | - | Terkunci |
| GET | `/pwa/coach/sessions` | `training` | Terkunci |
| GET, PATCH | `/pwa/coach/sessions/{session}` | `training` | Terkunci |
| GET | `/pwa/coach/sessions/{session}/attendance` | `training` | Terkunci |
| POST | `/pwa/coach/sessions/{session}/attendance/close` | `training` | Terkunci |
| POST | `/pwa/coach/sessions/{session}/attendance/open` | `training` | Terkunci |
| GET | `/pwa/coach/sessions/{session}/attendance/qr` | `training` | Terkunci |
| GET | `/pwa/coach/sessions/{session}/attendance/qr/download` | `training` | Terkunci |
| PATCH | `/pwa/coach/sessions/{session}/attendance/{student}` | `training` | Terkunci |
| POST | `/pwa/coach/sessions/{session}/check-in` | `training` | Terkunci |
| POST | `/pwa/coach/sessions/{session}/check-out` | `training` | Terkunci |
| POST | `/pwa/coach/sessions/{session}/complete` | `training` | Terkunci |
| GET | `/pwa/coach/squads` | - | Terkunci |
| GET | `/pwa/coach/squads/{squad}` | - | Terkunci |
| GET | `/pwa/coach/squads/{squad}/attendance/summary` | `training` | Terkunci |
| GET | `/pwa/coach/squads/{squad}/students` | - | Terkunci |
| GET | `/pwa/coach/student-leaves` | `personnel_attendance` | Terkunci |
| GET | `/pwa/coach/student-leaves/{leave}` | `personnel_attendance` | Terkunci |
| POST | `/pwa/coach/student-leaves/{leave}/approve` | `personnel_attendance` | Terkunci |
| POST | `/pwa/coach/student-leaves/{leave}/reject` | `personnel_attendance` | Terkunci |
| GET | `/pwa/coach/tournaments` | `tournament` | Terkunci |
| GET | `/pwa/coach/tournaments/{tournament}` | `tournament` | Terkunci |
| GET | `/pwa/coach/tournaments/{tournament}/matches` | `tournament` | Terkunci |
| GET | `/pwa/coach/tournaments/{tournament}/teams` | `tournament` | Terkunci |

### 8.4 Official dan admin

| Method | Path | Modul | Saat terkunci |
|---|---|---|---|
| GET | `/pwa/employee/attendance` | `personnel_attendance` | Terkunci |
| POST | `/pwa/employee/attendance/check-in` | `personnel_attendance` | Terkunci |
| POST | `/pwa/employee/attendance/check-out` | `personnel_attendance` | Terkunci |
| GET | `/pwa/employee/attendance/summary` | `personnel_attendance` | Terkunci |
| GET | `/pwa/employee/attendance/today` | `personnel_attendance` | Terkunci |
| GET | `/pwa/employee/injuries` | `health` | Terkunci |
| GET | `/pwa/employee/injuries/{injury}` | `health` | Terkunci |
| POST | `/pwa/employee/injuries/{injury}/approve` | `health` | Terkunci |
| POST | `/pwa/employee/injuries/{injury}/reject` | `health` | Terkunci |
| GET | `/pwa/employee/leave-requests` | `personnel_attendance` | Terkunci |
| GET | `/pwa/employee/leave-requests/{leave}` | `personnel_attendance` | Terkunci |
| POST | `/pwa/employee/leave-requests/{leave}/approve` | `personnel_attendance` | Terkunci |
| POST | `/pwa/employee/leave-requests/{leave}/reject` | `personnel_attendance` | Terkunci |
| GET, POST | `/pwa/employee/leaves` | `personnel_attendance` | Terkunci |
| GET | `/pwa/employee/leaves/types` | `personnel_attendance` | Terkunci |
| GET | `/pwa/employee/leaves/{leave}` | `personnel_attendance` | Terkunci |
| GET, PATCH | `/pwa/employee/me` | - | Terkunci |
| PATCH | `/pwa/employee/me/password` | - | Terkunci |
| POST | `/pwa/employee/me/photo` | - | Terkunci |
| POST, GET | `/pwa/employee/sessions` | `training` | Terkunci |
| GET | `/pwa/employee/sessions/filters` | `training` | Terkunci |
| GET, PATCH | `/pwa/employee/sessions/{session}` | `training` | Terkunci |
| GET | `/pwa/employee/sessions/{session}/attendance` | `training` | Terkunci |
| POST | `/pwa/employee/sessions/{session}/attendance/close` | `training` | Terkunci |
| POST | `/pwa/employee/sessions/{session}/attendance/open` | `training` | Terkunci |
| GET | `/pwa/employee/sessions/{session}/attendance/qr` | `training` | Terkunci |
| GET | `/pwa/employee/sessions/{session}/attendance/qr/download` | `training` | Terkunci |
| PATCH | `/pwa/employee/sessions/{session}/attendance/{student}` | `training` | Terkunci |
| POST | `/pwa/employee/sessions/{session}/cancel` | `training` | Terkunci |
| POST | `/pwa/employee/sessions/{session}/complete` | `training` | Terkunci |
| PATCH | `/pwa/employee/sessions/{session}/reschedule` | `training` | Terkunci |
| GET | `/pwa/employee/squads/{squad}/students` | `training` | Terkunci |
| GET | `/pwa/employee/student-leaves` | `personnel_attendance` | Terkunci |
| GET | `/pwa/employee/student-leaves/{leave}` | `personnel_attendance` | Terkunci |
| POST | `/pwa/employee/student-leaves/{leave}/approve` | `personnel_attendance` | Terkunci |
| POST | `/pwa/employee/student-leaves/{leave}/reject` | `personnel_attendance` | Terkunci |

## 9. Checklist FE

- [ ] Simpan `data.subscription` dari login dan `/pwa/me`, perbarui sesuai bagian 7.3
- [ ] Sembunyikan menu berdasarkan `features`
- [ ] Layar terkunci untuk pelatih, official, dan admin
- [ ] Mode terbatas untuk siswa (Profil, Notifikasi, Tagihan)
- [ ] Tangani `SUBSCRIPTION_LOCKED` dan `FEATURE_NOT_IN_PLAN` secara global, tanpa logout
- [ ] Jangan memanggil banner, toko, turnamen, dan cedera bila modulnya tidak ada
- [ ] Tipe notifikasi `subscription_reminder`

## 10. Prasyarat server untuk pengujian

1. Backend memuat versi kode dengan fitur langganan dan sudah menjalankan `php artisan migrate`.
2. Mode deployment SaaS. Pada mode dedicated, semua SSB selalu `unmanaged`.
3. SSB uji sudah diberi paket lewat dashboard Platform, menu **Langganan SaaS**. SSB tanpa paket selalu `unmanaged`.

Untuk menguji keadaan terkunci, minta tim backend memberi SSB uji paket **berharga** tanpa mengisi masa aktif gratis: SSB langsung terkunci sampai tagihannya dibayar. Paket tanpa harga tidak pernah mengunci.
