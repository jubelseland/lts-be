# Kontrak API PWA Siswa: Pembayaran Tagihan via QRIS

Untuk tim front end (PWA). Diperbarui 11 Desember 2026.

Contoh respons di dokumen ini diambil dari respons nyata backend (ID, nama, dan domain disamarkan).

## 1. Apa yang berubah

Dulu siswa membuat "attempt" tunai/transfer tanpa bukti. Sekarang:

1. Siswa scan **QRIS milik Platform** (satu QRIS untuk semua SSB).
2. Siswa transfer **total tagihan + biaya** yang dihitung server.
3. Siswa **mengunggah foto bukti** (wajib).
4. **Platform** memverifikasi di dashboard: disetujui atau ditolak.
5. Jika disetujui, tagihan tercatat dibayar dan dana bersih masuk dompet SSB.

Dompet SSB tidak perlu ditampilkan di PWA siswa.

### Daftar endpoint terdampak

Prefix: `/api/v1/pwa/student`

| Endpoint | Status | Yang harus dilakukan FE |
|---|---|---|
| `GET /bills/{bill}/payment-quote` | **BARU** | Ambil total transfer dan gambar QRIS |
| `POST /bills/{bill}/payment-proofs` | **BARU** | Unggah bukti bayar |
| `GET /bills/{bill}/payment-proofs` | **BARU** | Riwayat bukti, status, alasan ditolak |
| `POST /bills/{bill}/payment-attempts` | **DIMATIKAN** (410) | Hapus form tunai/transfer |
| `GET /payment-methods` | **BERUBAH** | `cash` dan `transfer` tidak dikirim lagi |
| `GET /bills`, `GET /bills/{bill}` | **BERUBAH** | Baca status bukti dari `payment_attempt_status` |
| `GET /bills/{bill}/payment-status` | **BERUBAH** | Sama seperti di atas |
| `GET /payment-history`, `GET /bills/{bill}/payments` | **BERUBAH** | `fee_amount` sekarang terisi |
| `POST /bills/{bill}/payment` (BTN VA) | Tetap | Lihat bagian 8 |
| `GET /bills/summary`, endpoint kwitansi | Tetap | Tidak ada perubahan |
| `GET /api/v1/pwa/notifications` | Tipe baru | Dua tipe notifikasi pembayaran |

**Tidak terdampak:** alur admin SSB, dompet, penarikan dana, verifikasi, dan pembayaran kompetisi hanya ada di panel web, tidak ada API-nya. `GET /api/v1/pwa/marketplace/qris` adalah QRIS marketplace, **jangan dipakai untuk tagihan**.

## 2. Aturan umum

Header semua request:

```
Authorization: Bearer <token>
Accept: application/json
```

Hanya role `siswa` dengan status pendaftaran diterima dan pemain aktif. Selain itu: 403 `FORBIDDEN_ROLE`.

Bentuk respons:

```json
{ "success": true, "message": "Berhasil", "data": {}, "meta": null }
```

```json
{ "success": false, "message": "Pesan siap tampil", "error_code": "KODE_ERROR", "errors": null }
```

- Untuk logika, pakai `error_code`. Untuk teks ke user, tampilkan `message`.
- `errors` hanya terisi pada `VALIDATION_ERROR`: `{ "nama_field": ["pesan"] }`.

**Tipe nominal tidak seragam:**

| Sumber | Tipe | Contoh |
|---|---|---|
| quote, payment-proofs | integer Rupiah | `150000` |
| bills, summary, payments, history | number | `150000` |
| payment-status | **string** | `"150000.00"` |

**Waktu:** semua ISO 8601 dengan offset. Data pembayaran memakai UTC (`+00:00`), notifikasi `+07:00`. Konversi ke zona lokal saat ditampilkan.

## 3. Alur di FE

```
Detail tagihan
  ├─ status_code = paid        → "Lunas" + tombol kwitansi
  ├─ status_code = cancelled   → "Dibatalkan", tanpa tombol bayar
  └─ issued / partially_paid / overdue
       GET payment-proofs, lihat item pertama (terbaru)
       ├─ pending  → "Menunggu verifikasi", sembunyikan tombol bayar
       ├─ failed   → "Ditolak: {rejection_reason}" + tombol "Unggah ulang"
       └─ kosong / paid (sisa cicilan) → tombol "Bayar dengan QRIS"
              │
              ▼
       GET payment-quote → tampilkan QR + total_amount
              │
              ▼
       POST payment-proofs → "Menunggu verifikasi"
              │
              ▼
       Notifikasi / refresh → Lunas atau Ditolak
```

> **Penting:** selama bukti masih menunggu atau sudah ditolak, `status_code` tagihan **tetap** `issued` (atau `overdue`) dan `payment_status` tetap `not_started`. Jangan menentukan status bukti dari kedua field itu. Pakai `payment-proofs` (atau `payment_attempt_status`).

Jika `payment_attempt_status` = `pending` tetapi tidak ada item `pending` di `payment-proofs`, yang menunggu adalah pembayaran BTN VA.

Belum ada push khusus untuk perubahan status. Refresh saat halaman dibuka, saat pull-to-refresh, atau saat notifikasi diterima.

## 4. GET payment-quote

```
GET /api/v1/pwa/student/bills/{bill}/payment-quote
GET /api/v1/pwa/student/bills/{bill}/payment-quote?amount=50000
```

`amount` opsional (integer, minimal 1) untuk bayar sebagian. Tanpa `amount`, dihitung dari seluruh sisa tagihan.

**200**

```json
{
  "success": true,
  "message": "Berhasil",
  "data": {
    "bill_id": "019a0000-0000-7000-8000-000000000001",
    "currency": "IDR",
    "outstanding_amount": 150000,
    "principal_amount": 150000,
    "payer_fee_amount": 1057,
    "total_amount": 151057,
    "qris": {
      "name": "QRIS Liga Top Skor",
      "merchant_name": "PT Contoh",
      "image_url": "https://example.test/qris.png",
      "instructions": "Scan lalu transfer sesuai total."
    }
  },
  "meta": null
}
```

| Field | Arti |
|---|---|
| `outstanding_amount` | Sisa tagihan |
| `principal_amount` | Nominal yang mengurangi tagihan |
| `payer_fee_amount` | Biaya yang ditanggung siswa (bisa `0`) |
| `total_amount` | **Nominal yang harus ditransfer** |

Aturan:

- Tampilkan `total_amount` dengan jelas, idealnya dengan tombol salin.
- **Jangan menghitung biaya di FE.** Tarif diatur Platform dan bisa berubah kapan saja.
- `image_url` bisa berupa URL sementara (sekitar 10 menit). Jangan disimpan di cache; ambil quote lagi saat halaman dibuka.
- `instructions` bisa `null`.
- Quote menolak tagihan yang tidak bisa dibayar (sudah lunas, dibatalkan, atau ada pembayaran menunggu). Jika ditolak, **jangan tampilkan QR**, supaya siswa tidak mentransfer uang yang unggahannya akan ditolak.

| HTTP | `error_code` | Arti |
|---|---|---|
| 404 | | Tagihan tidak ditemukan / bukan milik siswa |
| 422 | `VALIDATION_ERROR` | `amount` bukan integer positif |
| 422 | `AMOUNT_EXCEEDS_OUTSTANDING` | `amount` melebihi sisa tagihan |
| 409 | `PAYMENT_ALREADY_SUBMITTED` | Sudah ada pembayaran menunggu (QRIS atau VA) |
| 409 | `BILL_ALREADY_PAID` | Tagihan sudah lunas |
| 422 | `BILL_NOT_PAYABLE` | Tagihan dibatalkan |
| 422 | `BILL_AMOUNT_NOT_WHOLE_RUPIAH` | Sisa tagihan mengandung sen, hubungi admin SSB |
| 503 | `QRIS_NOT_AVAILABLE` | QRIS Platform belum dipasang |
| 503 | `PAYMENT_FEE_UNAVAILABLE` | Biaya belum bisa dihitung |

## 5. POST payment-proofs

```
POST /api/v1/pwa/student/bills/{bill}/payment-proofs
Content-Type: multipart/form-data
```

| Field | Wajib | Aturan |
|---|---|---|
| `proof_file` | Ya | JPEG, PNG, atau WEBP. Maksimal 5 MB. HEIC ditolak, konversi dulu |
| `paid_at` | Ya | Waktu transfer, ISO 8601 **dengan offset**, tidak boleh di masa depan. Contoh `2026-12-11T10:12:00+07:00` |
| `amount` | Tidak | Integer. Isi dengan **`principal_amount`**, **bukan** `total_amount`. Wajib dikirim jika bayar sebagian |
| `reference` | Tidak | Nomor referensi transfer, maksimal 180 karakter |
| `notes` | Tidak | Catatan, maksimal 2000 karakter |

> `paid_at` tanpa offset dibaca sebagai UTC. Jam WIB tanpa offset akan dianggap masa depan dan ditolak.

Tidak perlu header `Idempotency-Key`. Tetap nonaktifkan tombol kirim selama request berjalan.

```js
const form = new FormData();
form.append('proof_file', file);
form.append('paid_at', '2026-12-11T10:12:00+07:00');
form.append('amount', String(quote.principal_amount));

await fetch(`${BASE}/api/v1/pwa/student/bills/${billId}/payment-proofs`, {
  method: 'POST',
  headers: { Authorization: `Bearer ${token}`, Accept: 'application/json' },
  body: form, // jangan set Content-Type manual
});
```

**201**

```json
{
  "success": true,
  "message": "Bukti pembayaran berhasil dikirim dan menunggu verifikasi",
  "data": {
    "id": "019a0000-0000-7000-8000-000000000010",
    "bill_id": "019a0000-0000-7000-8000-000000000001",
    "status": "pending",
    "principal_amount": 150000,
    "payer_fee_amount": 1057,
    "total_amount": 151057,
    "paid_at": "2026-12-11T03:12:00+00:00",
    "reference": null,
    "rejection_reason": null,
    "submitted_at": "2026-12-11T03:13:49+00:00",
    "reviewed_at": null
  },
  "meta": null
}
```

Biaya dihitung ulang saat unggah. Jika `total_amount` di respons berbeda dari quote (tarif baru saja diubah), tampilkan nilai dari respons ini.

| HTTP | `error_code` | Yang dilakukan FE |
|---|---|---|
| 404 | | Kembali ke daftar tagihan |
| 409 | `PAYMENT_ALREADY_SUBMITTED` | Sudah ada pembayaran menunggu (QRIS atau VA). Muat ulang detail |
| 409 | `BILL_ALREADY_PAID` | Muat ulang detail |
| 422 | `BILL_NOT_PAYABLE` | Tagihan dibatalkan |
| 422 | `VALIDATION_ERROR` | Tampilkan pesan per field dari `errors` |
| 422 | `AMOUNT_EXCEEDS_OUTSTANDING` | Ambil quote lagi |
| 422 | `BILL_AMOUNT_NOT_WHOLE_RUPIAH` | Tampilkan `message` |
| 503 | `QRIS_NOT_AVAILABLE`, `PAYMENT_FEE_UNAVAILABLE`, `PROOF_STORAGE_FAILED` | Tampilkan `message`, izinkan coba lagi |

Contoh error validasi:

```json
{
  "success": false,
  "message": "Data yang dikirim tidak valid",
  "error_code": "VALIDATION_ERROR",
  "errors": {
    "proof_file": ["Foto bukti pembayaran wajib diisi."],
    "paid_at": ["Paid at wajib diisi."]
  }
}
```

## 6. GET payment-proofs

```
GET /api/v1/pwa/student/bills/{bill}/payment-proofs
```

`data` adalah array tanpa paginasi, **terbaru di urutan pertama**, dengan bentuk item sama seperti respons unggah.

```json
{
  "success": true,
  "message": "Berhasil",
  "data": [
    {
      "id": "019a0000-0000-7000-8000-000000000010",
      "bill_id": "019a0000-0000-7000-8000-000000000001",
      "status": "failed",
      "principal_amount": 150000,
      "payer_fee_amount": 1057,
      "total_amount": 151057,
      "paid_at": "2026-12-11T03:12:00+00:00",
      "reference": null,
      "rejection_reason": "Bukti transfer buram.",
      "submitted_at": "2026-12-11T03:13:49+00:00",
      "reviewed_at": "2026-12-11T03:13:50+00:00"
    }
  ],
  "meta": null
}
```

| `status` | Label di UI | Boleh unggah lagi? |
|---|---|---|
| `pending` | Menunggu verifikasi | Tidak |
| `paid` | Disetujui | Ya, jika tagihan masih ada sisa |
| `failed` | Ditolak, tampilkan `rejection_reason` | Ya |

Belum ada endpoint untuk menampilkan kembali foto bukti ke siswa.

## 7. Perubahan pada endpoint lama

### 7.1 POST payment-attempts (dimatikan)

Semua metode sekarang mendapat:

```json
{
  "success": false,
  "message": "Pembayaran tunai/transfer tanpa bukti tidak tersedia. Gunakan pembayaran QRIS dengan unggah bukti pembayaran.",
  "error_code": "OFFLINE_PAYMENT_DISABLED",
  "errors": null
}
```

HTTP 410. Hapus semua pemanggilannya.

### 7.2 GET payment-methods

`cash` dan `transfer` tidak dikirim. Item: `{ "id", "code", "name", "sort_order" }`.

Jangan memakai daftar ini untuk memutuskan apakah tombol QRIS muncul. Ketersediaan QRIS ditentukan oleh `payment-quote`.

### 7.3 GET bills dan bills/{bill}

- Filter daftar: `status` = `issued|partially_paid|paid|overdue|cancelled`.
- Tanpa `page`/`per_page`, `data` berisi semua tagihan. Dengan salah satunya, ada `meta` dan `links` (maksimal `per_page` 100).
- Pakai `status_code` untuk logika. `status` adalah label Indonesia.
- `title` dan `notes` berbentuk `{ "id": "...", "en": "..." }`.
- `payment_status` menggambarkan BTN VA. `payment_attempt_status` menggambarkan percobaan bayar terakhir dari metode apa pun.

Potongan detail tagihan saat bukti QRIS menunggu:

```json
{
  "outstanding_amount": 150000,
  "status": "Terbit",
  "status_code": "issued",
  "payment_status": "not_started",
  "payment_attempt_status": "pending",
  "virtual_account": null,
  "payment_attempts": [
    {
      "id": "019a0000-0000-7000-8000-000000000010",
      "provider": "qris_platform",
      "payment_method": { "id": "…", "code": "qris", "name": "QRIS" },
      "amount": 150000,
      "status": "Menunggu",
      "status_code": "pending",
      "payment_id": null
    }
  ]
}
```

Tentang `payment_attempts[]`:

- `provider`: `qris_platform`, `btn_snap`, atau `offline` (data lama).
- `amount` adalah nominal pokok, tanpa biaya.
- **Urutannya tidak dijamin** dan tidak memuat alasan ditolak. Untuk UI status, pakai `payment-proofs`.
- `payment_method` bisa `null`.

### 7.4 GET payment-status

| Kondisi bukti | `invoice_status` | `payment_status` | `payment_attempt_status` |
|---|---|---|---|
| Menunggu | `issued` | `not_started` | `pending` |
| Ditolak | `issued` | `not_started` | `failed` |
| Disetujui (lunas) | `paid` | `paid` | `paid` |

Semua nominal di endpoint ini berupa string.

### 7.5 Riwayat pembayaran

Hanya berisi pembayaran yang **sudah disetujui**.

```json
{
  "amount_paid": 150000,
  "fee_amount": 1057,
  "paid_at": "2026-12-11T03:13:52+00:00",
  "status_code": "paid",
  "payment_method": { "id": "…", "code": "qris", "name": "QRIS" },
  "invoice_number": "INV/2026/12/001"
}
```

- `amount_paid`: nominal pokok yang mengurangi tagihan.
- `fee_amount`: total biaya transaksi, **siapa pun yang menanggung**. Jangan menjumlahkannya sebagai "total yang dibayar siswa". Angka itu ada di `total_amount` pada `payment-proofs`.
- `paid_at` di sini adalah **waktu disetujui**, bukan waktu transfer. Waktu transfer ada di `payment-proofs`.

Pada `payments[]` di dalam detail tagihan, `invoice_number` dan `bill` bernilai `null`.

### 7.6 Notifikasi

`GET /api/v1/pwa/notifications`. `title` dan `message` berbentuk `{ "id", "en" }`.

| `type` | `data` | Aksi saat diklik |
|---|---|---|
| `finance_payment_settled` | `{ "finance_bill_id", "status": "paid", "payment_id" }` | Buka detail tagihan |
| `finance_payment_rejected` | `{ "finance_bill_id", "status": "failed", "payment_attempt_id" }` | Buka detail tagihan, tampilkan alasan |

Siswa tidak menerima notifikasi saat mengunggah, cukup tampilkan konfirmasi dari respons 201.

## 8. Interaksi dengan BTN VA

Endpoint BTN VA tidak berubah (`payment_method: "btn_va"` + header `Idempotency-Key`), tetapi satu tagihan hanya boleh punya satu pembayaran menunggu:

- Bukti QRIS menunggu → `POST /payment` ditolak 409 `PAYMENT_NOT_AVAILABLE`.
- VA menunggu → `POST /payment-proofs` ditolak 409 `PAYMENT_ALREADY_SUBMITTED`.
- BTN VA hanya untuk tagihan `issued`/`overdue` yang belum pernah dibayar. Setelah bayar sebagian, hanya QRIS yang tersedia.

## 9. Checklist FE

- [ ] Hapus form tunai/transfer dan pemanggilan `payment-attempts`
- [ ] Halaman bayar QRIS: gambar QR, `total_amount`, tombol salin, instruksi
- [ ] Form unggah: foto, waktu transfer (dengan offset), referensi, catatan
- [ ] Validasi ukuran 5 MB dan tipe file sebelum unggah
- [ ] State: belum bayar, menunggu, ditolak (+ unggah ulang), lunas
- [ ] Bayar sebagian (jika dipakai): kirim `amount` yang sama ke quote dan unggah
- [ ] Tangani 503 `QRIS_NOT_AVAILABLE` dengan pesan "hubungi admin SSB"
- [ ] Deep link dua tipe notifikasi baru

## 10. Prasyarat server untuk pengujian

Pastikan backend lingkungan yang dipakai FE sudah:

1. Memuat versi kode dengan perbaikan zona waktu `paid_at` dan penolakan quote untuk tagihan yang tidak bisa dibayar.
2. Menjalankan `php artisan migrate`.
3. Memiliki gambar QRIS aktif yang diunggah lewat dashboard Platform. Tanpa ini, quote mengembalikan 503 `QRIS_NOT_AVAILABLE`.
