# API Contract — SIMS-SSB

**Versi:** 3.0  
**Status:** Final source of truth  
**Base Path:** `/api/v1`

## 1. Scope Dokumen

Dokumen ini mendefinisikan aturan API lintas domain dan index contract. Contract PWA rinci berada di `PWA_API_CONTRACT_BY_ROLE_AND_MENU.md`. Modul Web/Filament dan permission berada di `WEB_MODULE_PERMISSION_MATRIX.md`.

Backend REST API pada repository ini hanya mencakup `/auth/*` untuk autentikasi PWA dan `/pwa/*` untuk fitur PWA. Tenant Web dan Platform Web menggunakan Filament/session secara langsung; tidak ada contract REST `/admin/*`, `/platform/auth/*`, atau `/public/*`.

## 2. Source of Truth

1. PRD
2. Role/Channel Matrix
3. Architecture
4. ERD
5. API Contract
6. PWA Contract
7. Web Module Permission Matrix

Jika code bertentangan dengan contract, code diubah/dihapus.

## 3. Authentication

PWA menggunakan Laravel Sanctum bearer token.

Endpoint minimum:

```text
POST /api/v1/auth/login
POST /api/v1/auth/logout
GET  /api/v1/auth/me
```

Login PWA hanya untuk actor yang memiliki channel PWA:

- Student;
- Coach;
- Employee/Custom Role.

Tenant user login menggunakan `email OR NISN + password`; NISN dicari pada data student yang terhubung melalui `students.user_id`. Username bukan login identifier dan phone juga bukan login identifier.

`GET /api/v1/auth/me` mengembalikan authenticated account dan daftar actor contexts. Jika terdapat lebih dari satu distinct PWA actor context, client wajib mengirim atau memilih `active_actor` (`student`, `coach`, atau `employee`). Admin tidak memiliki Admin PWA mode.

### 3.1 Public Landing Registration

Public Visitor bukan role. Public registration tidak memiliki endpoint REST pada contract final. Pembuatan dan review data siswa dilakukan melalui alur Web Tenant/Filament menggunakan domain action; hasil awal tetap `user_id = NULL`, `registration_status = submitted`, dan `player_status = pending`. Tidak ada `player_registrations`.

Admin tenant dan Superadmin tidak menggunakan PWA contract.

## 4. Tenant Isolation

- Tenant berasal dari authenticated user/token.
- Tidak menerima `tenant_id` bebas dari client untuk actor tenant.
- Semua resource lookup harus tenant-scoped.
- Related FK harus same-tenant.
- UUID valid tetapi beda tenant harus diperlakukan sebagai tidak accessible.

## 5. Ownership Rule

Endpoint `me`/`own` tidak menerima actor ID bebas.

Contoh Student:

```text
auth user
→ students.user_id
→ current student
```

Student tidak mengirim `student_id` untuk attendance, bills, reports, injuries, achievements, marketplace own orders, atau leave own data.

## 6. Response Envelope

Gunakan response shape konsisten, misalnya:

```json
{
  "data": {},
  "meta": {},
  "message": null
}
```

Validation/error menggunakan code stabil bila flow membutuhkan handling khusus.

Contoh:

- `TENANT_ACCESS_DENIED`
- `SESSION_NOT_OPEN`
- `ATTENDANCE_ALREADY_EXISTS`
- `ATTENDANCE_NOT_ON_ROSTER`
- `QR_TOKEN_EXPIRED`
- `ORDER_OUT_OF_STOCK`
- `ORDER_NOT_CANCELLABLE`
- `SCHEDULE_COACH_OVERLAP`
- `SCHEDULE_TEAM_OVERLAP`

## 7. File Upload

Upload file menggunakan validated multipart request. File disimpan pada object storage S3-compatible/Cloudflare. API hanya menyimpan/return object path atau signed/private URL sesuai kebutuhan.

Domain file:

- student documents/photo;
- attendance selfie;
- reports;
- achievement certificates;
- referral documents;
- announcements;
- home banners;
- marketplace products.

## 8. Bilingual Response

Announcement, Notification, Marketplace Category, dan Marketplace Product menyimpan terjemahan pada field JSON dengan format `{"id":"...","en":"..."}`. Dashboard hanya menerima input Bahasa Indonesia; nilai `en` dibuat otomatis oleh provider translasi yang dikonfigurasi.

API boleh mengembalikan kedua bahasa sekaligus:

```json
{
  "title": {
    "id": "Latihan Libur",
    "en": "Training Cancelled"
  }
}
```

Frontend memilih locale. Tidak ada translation table untuk domain tersebut.

## 9. Idempotency & Transaction

Idempotency wajib pada operation yang berisiko double execution:

- promotion execution;
- Finance payment attempt/callback;
- Student attendance QR unique insert;
- Marketplace create order protection sesuai request strategy.

Database transaction wajib untuk:

- Student acceptance + account provisioning yang dilakukan dalam satu action;
- Squad promotion membership close/create;
- Marketplace order create + stock decrement;
- Marketplace buyer cancel + stock restore;
- Finance payment confirmation + bill status recalculation.

## 10. QR Student Attendance Contract

QR token tidak disimpan di tabel.

Token server-signed mengikat minimal:

- tenant;
- training session;
- owner Team (Squad/Tournament Team);
- 60-second time window.

Student scan request hanya mengirim token:

```json
{
  "qr_token": "..."
}
```

QR diberikan/ditampilkan oleh Coach atau Admin Web; QR selalu di-scan oleh Student.

Server wajib validasi:

1. actor Student;
2. signature;
3. time window;
4. Session status dan attendance open;
5. roster membership;
6. unique Session + Student.

## 11. Student Leave State Machine

API tidak boleh implement dua reviewer tanpa state machine.

Final:

```text
submitted
→ Coach reject → rejected
→ Coach approve → coach_approved, auto_approve_at=now+10m
→ Admin approve → approved(approval_source=admin)
→ Admin reject → rejected
→ timeout → approved(approval_source=auto)
```

Student Leave tidak memiliki cancel lifecycle pada contract final. State hanya `submitted`, `coach_approved`, `approved`, dan `rejected`.

### 11.1 Employee Leave

Employee Leave menggunakan `employee_leave_requests`. Employee dan Coach dapat mengelola own request melalui PWA; Admin atau authorized Web actor dengan permission terkait melakukan review. State hanya `submitted`, `approved`, dan `rejected`; tidak ada cancel endpoint.

PWA endpoint minimum:

```text
GET  /api/v1/pwa/employee/leaves
POST /api/v1/pwa/employee/leaves
GET  /api/v1/pwa/employee/leaves/{leave}
```

GPS wajib pada employee/coach attendance check-in dan check-out. Selfie mengikuti `attendance_settings.require_selfie` pada masing-masing action.

Payload multipart minimum untuk kedua action menggunakan `latitude`, `longitude`, dan `selfie` (selfie wajib hanya bila `require_selfie=true`). Server menyimpan nilai ke field action-specific `check_in_*` atau `check_out_*` pada tabel attendance terkait.

## 12. Finance Contract

Finance Bill tidak menghitung ulang historical amount dari current rule.

Pricing resolution saat bill dibuat:

```text
Student Override
→ Squad Rule
→ Age Class Rule
→ Bill Type Default
→ Scholarship
→ snapshot Finance Bill
```

Payment attempt dan confirmed payment adalah domain berbeda.
Finance Bill menggunakan nullable `period_key` sebagai billing period identifier, misalnya `2026-08`, `2026-09`, atau `2027`. Finance Bill tidak menggunakan `training_period_id`.

Raport tidak memiliki publish lifecycle. Admin atau authorized Web actor membuat `player_reports`; setelah berhasil dibuat, raport langsung tersedia untuk Student PWA. Field report tidak memerlukan `status`, `published_at`, atau `published_by`.

## 13. Marketplace Contract

Marketplace final bukan e-commerce payment/pickup subsystem.

- Buyer: Student/Coach authenticated.
- Cart: client-side.
- Product mempunyai `price` + `stock_quantity`.
- Create Order mengurangi stock atomically.
- Order menghasilkan `order_number`.
- Lokasi pengambilan = alamat tenant/profil SSB.
- Buyer dapat cancel own `pending` order dan stock dikembalikan.
- Admin tidak dapat cancel Marketplace order.
- Admin atau authorized Web actor dengan permission `marketplace.order.complete` complete order setelah real-life payment, dengan `payment_method=cash|transfer|qris` dan `sale_note`.
- Tidak ada Marketplace payment endpoint/table.

## 14. Web/Internal

CRUD Admin dan Platform tidak diekspos sebagai REST API. Filament memakai domain/service/application actions secara internal dengan permission matrix dan tenant policy yang sama.

## 15. Removed API Domains

Endpoint/code untuk domain berikut bukan bagian contract final dan harus dihapus/rebuild bila masih ada:

```text
player-registrations
registration-document-verification
age-groups
assessment-templates
assessment-criteria
skill-assessment scoring
schedule-exceptions
tournament call-up confirmation
tournament result resource separate
marketplace variants
marketplace pickup locations
marketplace online payments
marketplace pickup confirmation
face matching
parent/guardian login
```

## 16. Contract Validation Gate

API dianggap aligned bila:

- semua PWA endpoint di PWA Contract memiliki policy dan test;
- endpoint legacy yang tidak punya consumer final dihapus;
- actor ID tidak dapat dipalsukan;
- tenant isolation test lulus;
- QR attendance flow lulus;
- Finance snapshot/payment flow lulus;
- Marketplace simple order/cancel/complete flow lulus.
