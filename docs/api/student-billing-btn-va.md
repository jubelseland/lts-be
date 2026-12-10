# Student Billing REST API — BTN Virtual Account

Backend Laravel ini memakai route siswa yang sudah ada. Route dan path diverifikasi terhadap `routes/api/pwa/student.php` pada 24 Oktober 2026; dokumen ini menjelaskan kontrak backend untuk client PWA.

## Autentikasi dan scope

Semua endpoint di bawah memerlukan Sanctum bearer token, akun aktif, middleware Tenant/API access, role `siswa`, serta active actor `student`. Jika user memiliki lebih dari satu actor, kirim `X-Active-Actor: student`. Backend mengambil Student dan Tenant dari user terautentikasi; `student_id`, `tenant_id`, serta amount dari request tidak digunakan untuk menentukan tagihan atau nilai pembayaran.

Base path aktual: `/api/v1/pwa/student`.

Header untuk seluruh endpoint:

```http
Authorization: Bearer <sanctum-token>
Accept: application/json
X-Active-Actor: student
```

`X-Active-Actor` diperlukan bila user memiliki beberapa actor. Endpoint memakai tenant dari user/actor aktif dan membatasi invoice dengan `tenant_id` serta `student_id` milik actor tersebut.

## Endpoint

| Method | Path | Fungsi |
|---|---|---|
| GET | `/bills` | Daftar tagihan milik Student; mendukung `page` dan `per_page`, maksimum 100 per halaman. |
| GET | `/bills/{bill}` | Detail tagihan milik Student. Tidak memanggil BTN. |
| POST | `/bills/{bill}/payment` | Memulai atau melanjutkan pembayaran BTN VA melalui lifecycle; operasi provider bergantung pada status VA/invoice. |
| GET | `/bills/{bill}/payment-status` | Status Finance dan lifecycle VA/payment lokal. Tidak memanggil BTN dan tidak mengubah status. |

GET daftar/detail menyertakan `billing_cycle`, `payment_status`, `latest_operation_status`, `provider_response_code` bila ditolak, dan `virtual_account` hanya jika VA telah dikonfirmasi oleh hasil Create/Update/rekonsiliasi lifecycle. Detail tagihan, periode, jatuh tempo, nominal, total dibayar, outstanding, status, dan payment history tetap memakai data Finance existing. Pagination memakai `meta` dan `links` sesuai response API existing.

## Inisiasi pembayaran

```http
POST /api/v1/pwa/student/bills/{bill}/payment
Authorization: Bearer <sanctum-token>
Idempotency-Key: student-pay:<client-generated-unique-key>
Content-Type: application/json

{"payment_method":"btn_va"}
```

`Idempotency-Key` wajib, 1–120 karakter dari huruf/angka serta `. _ : -`. Gunakan key yang sama untuk mengulang request HTTP yang hasilnya belum diterima client. Untuk memulai percobaan baru setelah operasi `rejected`, kirim key baru. Operasi `prepared`, `sending`, dan `unknown` tidak dicoba ulang otomatis dan memerlukan rekonsiliasi. Jangan membuat key baru untuk mengakali hasil `unknown`.

Backend menghitung outstanding dari Finance. Body klien tidak dapat menentukan nominal, Student, atau Tenant. `payment_method` satu-satunya field body yang digunakan dan nilainya harus `btn_va`.

Contoh sukses mock/lifecycle yang dikonfirmasi oleh test:

```json
{
  "success": true,
  "message": "Virtual Account BTN berhasil dikonfirmasi.",
  "data": {
    "invoice_id": "<invoice-uuid>",
    "invoice_number": "INV-EXAMPLE",
    "invoice_status": "issued",
    "amount": "250000.00",
    "currency": "IDR",
    "total_paid": "0.00",
    "outstanding_amount": "250000.00",
    "payment_status": "active",
    "latest_operation_status": "succeeded",
    "provider_response_code": null,
    "virtual_account": {
      "bank": "BTN",
      "number": "<confirmed-17-digit-va>",
      "name": "<student-name>",
      "status": "active",
      "expires_at": null
    }
  },
  "meta": null
}
```

Nilai VA pada contoh adalah placeholder; backend hanya mengembalikan nomor VA jika lifecycle menandai operasi sukses setelah mencocokkan respons bank.

## Status dan error

`GET .../payment-status` mengembalikan `payment_status`: `not_started`, `processing`, `unknown`, `rejected`, `active`, `review_required`, atau `paid`. `unknown` berarti hasil outbound belum pasti; endpoint GET tidak mengirim request BTN untuk mencari kepastian. Status `paid` hanya bersumber dari status/nominal payment Finance, bukan dari pembuatan VA.

Contoh penolakan bank:

```json
{
  "success": false,
  "message": "BTN menolak permintaan pembuatan Virtual Account.",
  "error_code": "BTN_CREATE_REJECTED",
  "errors": {
    "payment_status": "rejected",
    "provider_response_code": "4002702",
    "retry_requires_new_idempotency_key": true
  }
}
```

Error mengikuti envelope aktual API (`success: false`, `message`, `error_code`, `errors`). Kode/status utama pada alur ini:

| HTTP | `error_code` | Kondisi |
|---|---|---|
| 401 | `UNAUTHENTICATED` | Token Sanctum hilang/tidak valid. |
| 403 | `FORBIDDEN_ROLE` | Actor bukan siswa atau role tidak diizinkan. |
| 404 | `RESOURCE_NOT_FOUND` | Invoice tidak ditemukan dalam scope Student dan Tenant aktif. |
| 422 | `VALIDATION_ERROR` | Body tidak valid; `IDEMPOTENCY_KEY_REQUIRED` untuk header yang hilang/tidak sesuai. |
| 409 | `PAYMENT_NOT_AVAILABLE` | Invoice, attempt, rute atau readiness tidak dapat digunakan; diperlukan pemeriksaan aman. |
| 409 | `PAYMENT_STATUS_REVIEW_REQUIRED` | Status lokal perlu ditinjau. |
| 502 | `BTN_CREATE_REJECTED` / `BTN_UPDATE_REJECTED` | BTN menolak Create atau Update VA. Respons menyertakan kode dan pesan provider yang sudah disanitasi; operasi tetap tersimpan sebagai `rejected`. |
| 202 | sukses dengan `payment_status` `processing`/`unknown` | Request diterima lokal tetapi hasilnya belum dapat dipastikan. |

Error provider mentah, token, signature, credential, dan rekening internal tidak dikirim ke client. Timeout/hasil unknown tidak membuat backend mengulang POST ke BTN secara otomatis.

## Siklus tagihan dan routing BTN

Setiap invoice yang diterbitkan oleh siklus billing tetap merupakan record Finance terpisah dengan periode, due date, dan nominalnya sendiri. API hanya membaca invoice tersebut; API tidak menerbitkan atau menggandakan invoice.

- Dedicated Binna Banua memakai prefix merchant dan routing lifecycle existing dengan `currentAccountNo: ""`.
- SaaS Multi Tenant memakai Giro Tenant yang tersimpan untuk tagihan Student; bila tidak ada, request ditolak. Tidak ada fallback ke Giro platform.
- `customerNo` dan VA mengikuti mapping lifecycle existing. Tidak ada suffix invoice/bulan yang ditambahkan ke nomor VA.
- Jika VA aktif payer yang sama terikat pada invoice lain, endpoint menjalankan Update VA untuk mengalihkan konteks tagihan ke invoice yang diminta. Update memakai `trxId` baru sebagai referensi checkout dan menaruh nomor invoice baru pada `additionalInfo.description`. Tautan lokal dan Finance attempt lama hanya berpindah setelah respons Update berhasil tervalidasi. Attempt lama yang belum dibayar ditandai `cancelled`; riwayat operasi/invoice tetap disimpan.
- Jika Update ditolak, tautan VA ke invoice lama tetap berlaku, attempt invoice baru ditandai `failed`, dan kode/pesan provider yang aman dikembalikan ke client. Jika hasil Update `unknown`, VA tidak dianggap siap; rekonsiliasi wajib sebelum checkout baru.
- Callback dengan `trxId` sebelumnya setelah pengalihan tidak pernah dipetakan ke invoice baru; callback itu masuk rekonsiliasi. Callback dengan `trxId` baru dipetakan hanya ke checkout/invoice terbaru yang dikonfirmasi.
- Membuat VA tidak membuat `FinancePayment`/`FinancePaymentAttempt` dan tidak mengubah invoice menjadi paid. Settlement tetap mengikuti workflow Finance existing.

## Idempotency dan status operasi

Lifecycle BTN yang sudah ada memegang locking, unique constraint, merchant/routing snapshot, penyimpanan request/response, external ID, dan idempotency key. Pengulangan key sukses mengembalikan VA existing. Key yang sudah terikat ke operasi non-sukses tidak di-replay; `prepared`/`sending`/`unknown` harus direkonsiliasi. Operasi rejected tersimpan. Pengguna hanya dapat memulai retry rejected secara eksplisit dengan request POST dan key baru; setiap operasi baru mempunyai audit record sendiri.

Setiap checkout BTN mempunyai satu `finance_payment_attempts` ber-provider `btn_snap`, amount sesuai outstanding invoice, dan payment method VA aktif milik Tenant. Attempt ini menandai pembayaran yang sedang menunggu; ia tidak membuat Finance payment atau melunasi invoice. Hanya event yang telah dibuat oleh verifier inbound tepercaya yang dapat memproses attempt tersebut. Attempt BTN yang rejected ditandai `failed`; attempt dengan hasil yang belum pasti tetap `pending` untuk mencegah checkout kedua.

Jika sudah ada VA aktif/prepared dari implementasi lama tanpa relasi attempt, endpoint tidak mengaitkan history tersebut secara diam-diam; checkout baru diblokir untuk rekonsiliasi.

## Panduan client

- Setelah POST, tampilkan VA hanya bila response sukses berisi `payment_status: active` dan object `virtual_account`.
- Untuk 202/`processing`/`unknown`, panggil GET `payment-status` secara berkala dengan backoff; GET hanya membaca state lokal dan tidak memeriksa BTN.
- Setelah hasil `rejected`, retry hanya setelah user memulai ulang pembayaran dengan `Idempotency-Key` baru. Jangan mengulang `unknown` dengan key baru.
- Setelah status `paid`, invoice Finance adalah sumber final. Jangan menyimpulkan paid dari VA aktif, Inquiry, atau Status BTN.
- Interval polling tidak ditentukan backend. Gunakan backoff di client dan hentikan polling saat status terminal (`paid`, `rejected`) atau user meninggalkan layar.

## Catatan kontrak `additionalInfo`

BTN v2.04 menandai `description`, `payment`, dan `paymentCode` optional. Untuk Create VA pada merchant yang dibahas, instruksi PIC BTN yang dicatat di kontrak terkurasi meminta `additionalInfo.paymentCode` dikirim sebagai string kosong (`""`). Implementasi mengirim nilai tersebut dan tidak membuat kode kategori. Respons DEV `4002702` pada request terdahulu tanpa field tetap tercatat sebagai perbedaan profil/validasi DEV, bukan aturan universal BTN. Respons API menampilkan kode dan pesan penolakan yang disanitasi.
