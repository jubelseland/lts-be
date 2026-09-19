# Arsitektur Backend — SIMS-SSB

**Versi:** 3.0  
**Status:** Final baseline hasil Audit 0–37

## 1. Prinsip Arsitektur

1. Docs final adalah source of truth; code existing harus menyesuaikan.
2. Project masih development sehingga destructive refactor dan rebuild schema diperbolehkan.
3. Tenant data terisolasi berdasarkan authenticated tenant context.
4. Superadmin dipisah dari tenant user.
5. Satu PWA application digunakan untuk Student, Coach, dan Employee/Custom Role.
6. Admin Web adalah superset seluruh tenant module.
7. Coach Web memiliki baseline access + additional permission.
8. Custom Role Web sepenuhnya permission-based dan selalu terkait Employee.
9. Tidak mempertahankan domain/tabel legacy yang sudah digantikan.
10. Hindari tabel/field redundan kecuali historical snapshot memang diperlukan.

## 2. High-Level Architecture

```text
PLATFORM WEB
└── platform_users
    └── tenant management

TENANT WEB / FILAMENT
└── users
    ├── Admin: full module
    ├── Coach: baseline + permission
    └── Custom Role: permission based

ONE PWA APPLICATION
└── users
    ├── Student actor
    ├── Coach actor
    └── Employee/Custom Role actor
```

## 3. Domain Boundaries

```text
Platform
Tenant & Settings
Identity & Access
Personnel & Coaching
Student Lifecycle
Age Class & Squad
Training Period & Promotion
Schedule & Training Session
Attendance & Leave
Raport & Achievement
Finance & Scholarship
Tournament
Health & Referral
Communication
Marketplace
```

## 4. Identity & Access

### 4.1 Platform

`platform_users` adalah identity platform yang tidak memiliki `tenant_id`.

Tidak ada platform RBAC kompleks pada fase awal.

### 4.2 Tenant

Tenant users menggunakan:

```text
users
→ user_roles
→ roles
→ role_permissions
→ permissions
```

`permissions` adalah katalog system-defined. `roles` adalah tenant-scoped.

Tenant user login menggunakan `username OR email + password`; phone bukan login identifier. Minimal salah satu dari `username` atau `email` harus tersedia dan masing-masing unique dalam tenant bila diisi.

### 4.3 Actor Resolution

- Role/permission dipisahkan dari actor/profile context.
- Student context: `users` terhubung ke `students`.
- Coach context: `users` → `employees` → `coach_profiles` dan memiliki role `pelatih`.
- Employee context: `users` → `employees` dan memiliki Custom Role.

Jika hanya ada satu context, backend/client melakukan auto-resolve. Jika ada lebih dari satu distinct actor context, PWA mewajibkan user memilih `active_actor`. Admin adalah actor Web Tenant dan tidak memiliki Admin PWA mode. Coach + Custom Role tetap memakai satu Employee identity; permission Web efektif adalah union role.

## 5. Student Lifecycle

```text
Public/Landing Registration
→ students(user_id nullable)
→ Admin review registration_status
→ accepted
→ create/link users
→ role siswa
→ player_status active
→ Age Class calculated
→ Squad Membership
```

Landing Registration adalah public unauthenticated channel, bukan role. Backend REST API tidak mengekspos public registration endpoint. Alur Web Tenant/Filament membuat `students(user_id = NULL, registration_status = submitted, player_status = pending)` sebelum review Admin.

Tidak ada `player_registrations`.

Guardian dan documents adalah child Student.

## 6. Age Class, Squad & Promotion

```text
students.birth_date
+
training_periods.reference_year
→ Age Class

Age Class
→ Squad
→ Student Membership
→ Coach Assignment
```

Promotion:

```text
new reference_year
→ calculate new Age Class
→ squad_progression_rules
→ realtime preview
→ Admin confirm/override
→ close old membership
→ create new membership
→ promotion_runs history
```

## 7. Schedule Engine Tunggal

Sistem hanya memiliki satu schedule/session engine.

```text
              Squad
                \
                 \
                  → training_schedule_templates
                 /               ↓
Tournament Team /         training_sessions
                                 ↓
                         attendance / coach attendance
```

`training_schedule_templates` adalah recurrence definition. Schedule template memiliki exactly one owner:

- `squad_id`, atau
- `tournament_team_id`.

Tidak boleh keduanya sekaligus.

Regular schedule biasanya terhubung Training Period. Tournament Team memakai engine yang sama dan dapat memakai date range sendiri.

## 8. Session as Actual Source of Truth

`training_sessions` adalah actual session snapshot untuk satu tanggal. Saat dibuat dari template, actual fields dicopy ke Session; perubahan template tidak retroaktif mengubah Session yang sudah ada. Reschedule, change Coach, change location, dan cancel dilakukan langsung pada `training_sessions`.

Perubahan satu kejadian dilakukan langsung pada Session. Additional session dibuat langsung sebagai `training_sessions` tanpa template.

Tidak ada `schedule_exceptions`.

`calendar_events` digunakan untuk libur, event SSB, kegiatan khusus, dan event yang dapat memengaruhi Training Session. Jika `affects_training=true`, service rule dapat memengaruhi atau membatalkan Session terkait.

## 9. Attendance Architecture

### 9.1 Student Attendance

Coach/Admin membuka attendance pada Session.

QR tidak disimpan ke database. Backend menghasilkan signed token yang berubah setiap 60 detik dan mengikat Session/Team/time window.

Student scan QR menggunakan authenticated Student. `student_id` tidak diterima bebas dari client.

Roster source:

- regular Session → active `student_squad_memberships`;
- tournament Session → `tournament_rosters`.

### 9.2 Employee Attendance

Pegawai non-Coach melakukan daily weekday attendance menggunakan lokasi tunggal SSB. GPS wajib pada check-in dan check-out; selfie mengikuti `attendance_settings.require_selfie`.

### 9.3 Coach Attendance

Coach attendance terkait Training Session. Coach check-in/check-out Session menggunakan GPS; selfie mengikuti `attendance_settings.require_selfie`. Coach dapat membuka Student Attendance setelah check-in.

Tidak ada face matching.

## 10. Leave State Machine

Student:

```text
submitted
→ Coach reject → rejected
→ Coach approve → coach_approved + auto_approve_at
   → Admin approve → approved
   → Admin reject → rejected
   → timeout 10 menit → approved(approval_source=auto)
```

Employee:

```text
submitted → Admin approve/reject
```

Employee Leave menggunakan `employee_leave_requests`, tersedia melalui PWA `Izin Saya` untuk Employee dan Coach serta Web untuk Employee/authorized Web actor. Status hanya `submitted/approved/rejected`; tidak ada cancel lifecycle.

## 11. Report Architecture

Tidak ada Assessment subsystem.

Raport adalah upload artifact + average score tanpa publish lifecycle:

```text
Admin/authorized Web actor upload
→ player_reports
→ Student reads average_score + downloads file
```

Begitu dibuat oleh Admin/authorized Web actor, raport langsung tersedia untuk Student.

## 12. Finance Architecture

Pricing resolution:

```text
Student Override
→ Squad Rule
→ Age Class Rule
→ Bill Type Default
→ Scholarship
→ Finance Bill Snapshot
```

Payment lifecycle dipisahkan:

```text
finance_bills
→ finance_payment_attempts
→ finance_payments
```

Marketplace tidak memakai Finance payment domain.

Billing period menggunakan nullable `finance_bills.period_key`, misalnya `2026-08`, `2026-09`, atau `2027`. Finance Bill tidak memiliki `training_period_id` karena Training Period adalah domain latihan.

## 13. Tournament Architecture

```text
Tournament(start/end)
→ Tournament Team
→ Tournament Roster
→ shared Training Schedule/Session engine
→ Tournament Match
```

Tidak ada call-up confirmation, tournament period table, schedule table, attendance table, atau result table tambahan.

Tournament Team menggunakan `training_schedule_templates` dan `training_sessions` yang sama dengan Squad. Tidak ada Tournament scheduler/session subsystem terpisah.

## 14. Health Architecture

```text
Student
→ Injury
→ Referral
→ Health Partner(hospital/clinic)
```

Student hanya read-only terhadap data kesehatannya sendiri.

## 15. Communication Architecture

Announcement bilingual disimpan pada field JSON dengan key `id` dan `en`. Dashboard hanya menerima Bahasa Indonesia; English dihasilkan otomatis oleh provider translasi.

Target disimpan dengan `target_type + target_id`.

Saat publish:

```text
Announcement Target
→ resolve recipient users
→ notifications per user
→ push via user_push_tokens
```

Notification juga menggunakan field JSON `id` dan `en`.

## 16. Marketplace Architecture

Marketplace internal sederhana:

```text
Category
→ Product(price + stock)
→ Cart(client-side)
→ Order
→ Order Items(snapshot name + price)
→ order_number
→ buyer datang ke alamat SSB
→ Admin atau authorized Web actor dengan permission `marketplace.order.complete` complete dengan cash/transfer/qris + note
```

Stock langsung berkurang ketika order dibuat dalam DB transaction dan kembali bila buyer cancel pending order.

Tidak ada Marketplace payment, pickup location, stock ledger, variant, guest/public order, atau shipping.

## 17. File/Object Storage

File/image yang perlu disimpan menggunakan object storage S3-compatible/Cloudflare. Database menyimpan object key/path.

Contoh:

- Student photo/documents;
- Coach/Employee selfie attendance;
- Raport file;
- Achievement certificate;
- Referral document;
- Announcement attachment;
- Home banner;
- Marketplace product image.

## 18. Tenant & Same-Tenant Validation

Semua tenant-domain mutation harus memvalidasi:

```text
actor.tenant_id == parent.tenant_id == related_fk.tenant_id
```

Tidak cukup hanya memeriksa bahwa UUID exists.

## 19. Historical Data

Snapshot hanya disimpan ketika data transaksi/histori harus tetap stabil:

- `finance_bills`: nominal + discount snapshot;
- `marketplace_order_items`: JSON product name (`id`/`en`) + unit price snapshot;
- `student_squad_memberships`: history team;
- `promotion_runs`: summary eksekusi;
- `player_reports`: file/rata-rata per period.

Master data tidak perlu disalin tanpa alasan.

## 20. Deprecated/Removed Architecture

Tidak digunakan lagi:

- separate PPDB/player registration domain;
- age groups;
- squad linked to training period;
- squad capacity;
- assessment engine;
- schedule exception subsystem;
- Coach scan Student QR;
- face matching;
- Tournament subsystem schedule/attendance/result terpisah;
- Marketplace public/pickup/payment/variant/stock-location subsystem;
- fixed `admin_*` roles.
