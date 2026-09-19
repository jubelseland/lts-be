# Web Module & Permission Matrix — SIMS-SSB

**Versi:** 3.0  
**Status:** Final source of truth

## 1. Prinsip

- Admin = seluruh tenant modules + seluruh tenant permissions.
- Coach = baseline Web permissions yang seeded + Admin boleh menambah permission lain.
- Custom Role = tidak punya baseline Web module; seluruhnya berdasarkan permission.
- Custom Role user wajib Employee.
- Permission menentukan menu/action Web, tetapi domain policy tetap membatasi ownership/scope.
- Student tidak menggunakan Web Dashboard.
- PWA core access tidak dikontrol dari matrix ini; lihat PWA Contract.

## 2. System Role

| Role | Deletable | Web |
|---|---:|---|
| `admin` | Tidak | Full |
| `pelatih` | Tidak | Baseline Coach + tambahan |
| `siswa` | Tidak | Tidak |

## 3. Sidebar Web Admin Final

```text
Dashboard

Profil SSB

User & Access
├── User Management
└── Role & Permission

Personel
├── Employee
├── Pelatih
├── Absensi Employee
├── Absensi Coach
└── Izin Employee

Siswa
├── Siswa / Pemain
├── Kelas Umur
├── Team / Squad
├── Kenaikan Tahunan
├── Absensi Siswa
└── Izin Siswa

Latihan
├── Periode Latihan
├── Jadwal Latihan
├── Training Session
└── Kalender

Raport & Prestasi
├── Raport
└── Prestasi

Turnamen
├── Turnamen
└── Pertandingan

Kesehatan
├── Cedera
└── Mitra Kesehatan

Finance
├── Jenis Tagihan
├── Aturan Tagihan
├── Tagihan Siswa
├── Beasiswa
└── Pembayaran

Marketplace
├── Kategori
├── Produk
└── Pesanan

Content Management
├── Announcement
└── Home Banner

Notifikasi
```

Junction/child tables tidak dibuat sebagai sidebar mandiri bila lebih natural berada di parent detail: Guardian, Documents, Student Membership, Coach Assignment, Tournament Roster, Referral, Announcement Target, Scholarship Assignment.

## 4. Permission Catalog

Permission code berikut menjadi katalog system-defined. Implementasi boleh menambah permission lebih granular hanya bila tidak mengubah business contract dan tetap terdokumentasi.

### 4.1 Dashboard

- `dashboard.view`

### 4.2 Tenant / Profil SSB

- `tenant.profile.view`
- `tenant.profile.update`
- `tenant.settings.view`
- `tenant.settings.update`
- `tenant.attendance_settings.view`
- `tenant.attendance_settings.update`

### 4.3 User & Access

- `user.view`
- `user.create`
- `user.update`
- `user.delete`
- `user.activate`
- `user.deactivate`
- `user.reset_password`
- `user.assign_role`
- `role.view`
- `role.create`
- `role.update`
- `role.delete`
- `role.duplicate`
- `role.assign_permission`

System roles tetap protected walaupun actor memiliki `role.delete`.

### 4.4 Employee

- `employee.view`
- `employee.create`
- `employee.update`
- `employee.activate`
- `employee.deactivate`

### 4.5 Coach

- `coach.view`
- `coach.create`
- `coach.update`
- `coach.activate`
- `coach.deactivate`

### 4.6 Student

- `student.view`
- `student.create`
- `student.update`
- `student.registration.review`
- `student.registration.accept`
- `student.registration.reject`
- `student.account.create`
- `student.activate`
- `student.set_inactive`
- `student.set_alumni`
- `student.guardian.manage`
- `student.document.manage`

`student.registration.review` mencakup `submitted → under_review` dan perpindahan `under_review ↔ waitlisted` sesuai workflow. Tidak ada permission waitlist khusus.

### 4.7 Age Class

- `age_class.view`
- `age_class.create`
- `age_class.update`
- `age_class.delete`

### 4.8 Squad / Membership / Coach Assignment

- `squad.view`
- `squad.create`
- `squad.update`
- `squad.delete`
- `squad.student.assign`
- `squad.student.transfer`
- `squad.student.end_membership`
- `squad.coach.assign`
- `squad.coach.end_assignment`
- `squad.progression.manage`

### 4.9 Training Period & Promotion

- `training_period.view`
- `training_period.create`
- `training_period.update`
- `training_period.activate`
- `training_period.deactivate`
- `promotion.view`
- `promotion.preview`
- `promotion.override_destination`
- `promotion.execute`

### 4.10 Schedule & Session

- `schedule.view`
- `schedule.create`
- `schedule.update`
- `schedule.delete`
- `session.view`
- `session.create`
- `session.update`
- `session.reschedule`
- `session.change_coach`
- `session.cancel`
- `session.complete`
- `session.attendance.open`
- `session.attendance.view`
- `session.attendance.override`
- `session.attendance.close`

### 4.11 Calendar

- `calendar.view`
- `calendar.create`
- `calendar.update`
- `calendar.delete`

### 4.12 Student Attendance

- `student_attendance.view`
- `student_attendance.create`
- `student_attendance.update`
- `student_attendance.override`
- `student_attendance.export`

### 4.13 Employee Attendance

- `employee_attendance.view`
- `employee_attendance.override`
- `employee_attendance.export`

### 4.14 Coach Attendance

- `coach_attendance.view`
- `coach_attendance.override`
- `coach_attendance.export`

### 4.15 Student Leave

- `student_leave.view`
- `student_leave.review`
- `student_leave.admin_approve`
- `student_leave.admin_reject`

### 4.16 Employee Leave

- `employee_leave.view`
- `employee_leave.create`
- `employee_leave.approve`
- `employee_leave.reject`

Employee dapat membuat own request melalui PWA/Web. Review dilakukan Admin atau authorized Web actor dengan permission terkait. Status hanya `submitted/approved/rejected`; tidak ada cancel permission/action.

### 4.17 Raport

- `report.view`
- `report.create`
- `report.update`
- `report.delete`

Tidak ada publish lifecycle atau `report.publish`; create/upload langsung membuat raport tersedia untuk Student PWA.

### 4.18 Achievement

- `achievement_type.view`
- `achievement_type.manage`
- `achievement.view`
- `achievement.create`
- `achievement.update`
- `achievement.delete`

### 4.19 Tournament

- `tournament.view`
- `tournament.create`
- `tournament.update`
- `tournament.delete`
- `tournament.team.manage`
- `tournament.roster.manage`
- `tournament.match.view`
- `tournament.match.manage`

Tournament training schedule memakai permission schedule/session yang sama.

### 4.20 Injury & Referral

- `injury.view`
- `injury.create`
- `injury.update`
- `injury.close`
- `health_partner.view`
- `health_partner.manage`
- `referral.view`
- `referral.create`
- `referral.update`
- `referral.complete`

### 4.21 Finance

- `bill_type.view`
- `bill_type.manage`
- `billing_rule.view`
- `billing_rule.manage`
- `fee_override.view`
- `fee_override.manage`
- `finance_bill.view`
- `finance_bill.create`
- `finance_bill.update`
- `finance_bill.generate`
- `finance_bill.cancel`
- `scholarship.view`
- `scholarship.manage`
- `finance_payment.view`
- `finance_payment.record`
- `finance_payment.reconcile`

### 4.22 Marketplace

- `marketplace.category.view`
- `marketplace.category.manage`
- `marketplace.product.view`
- `marketplace.product.manage`
- `marketplace.product.stock_update`
- `marketplace.order.view`
- `marketplace.order.complete`

Tidak ada `marketplace.order.cancel` untuk Admin. Cancel adalah buyer-owned PWA action.
Marketplace order completion dapat dilakukan Admin atau Custom Role/authorized Web actor yang memiliki permission `marketplace.order.complete`. Tidak ada cancel action untuk Admin maupun authorized Web actor.

### 4.23 Announcement

- `announcement.view`
- `announcement.create`
- `announcement.update`
- `announcement.delete_draft`
- `announcement.publish`
- `announcement.archive`

### 4.24 Home Banner

- `home_banner.view`
- `home_banner.create`
- `home_banner.update`
- `home_banner.delete`
- `home_banner.reorder`

### 4.25 Notification

- `notification.view`

Notification umumnya system-generated; tidak ada generic manual notification CRUD sebagai requirement saat ini.

## 5. Admin Matrix

Role `admin` mendapatkan **semua permission di §4**.

Admin dapat melakukan semua action yang juga dapat dilakukan Coach di Web, termasuk:

- melihat Session;
- membuka Student Attendance;
- menampilkan QR;
- manual/correct attendance;
- close attendance;
- complete Session;
- melihat semua Student Attendance;
- mengelola schedule dan Session.

Admin tetap subject pada invariant domain (misalnya Admin tidak boleh cancel Marketplace Order karena business rule, bukan karena kekurangan permission).

## 6. Coach Baseline Web Permission

Seed role `pelatih` dengan baseline berikut:

```text
dashboard.view
student.view
squad.view
schedule.view
session.view
session.complete
session.attendance.open
session.attendance.view
session.attendance.close
student_attendance.view
student_attendance.create
student_attendance.update
student_leave.view
student_leave.review
report.view
achievement.view
tournament.view
tournament.match.view
injury.view
injury.create
announcement.view
notification.view
```

Recommended optional baseline bila UI membutuhkannya:

```text
coach_attendance.view
```

Coach tidak mendapat baseline:

```text
user.*
role.*
tenant.*
employee.manage
student.create/update/registration admin actions
squad create/update/delete
schedule create/update/delete
authoritative attendance override
promotion.execute
finance administration
marketplace administration
home banner administration
```

Admin dapat menambah permission di atas ke role Coach bila client menghendaki.

## 7. Coach Scope Policy

Permission tidak menghapus ownership restriction.

Contoh Coach dengan `student.view` hanya dapat melihat Student melalui:

```text
coach_profile
→ active coach_squad_assignments
→ squads
→ active student_squad_memberships
→ students
```

Session scope:

- assigned Coach pada Session; atau
- policy tambahan yang eksplisit untuk Coach Team terkait.

Tournament scope harus relevan dengan Tournament Team/Session yang ditangani.

## 8. Custom Role

Custom Role default tidak memiliki Web permission.

Admin memilih permission melalui UI checklist.

Sebelum sebuah Custom Role di-assign ke user, user harus memiliki Employee record. Jika belum, provisioning flow harus membuat/link Employee lebih dulu.

## 9. UI Role & Permission

UI tidak membuat permission baru.

Flow:

```text
Select Role
→ lihat grouped permission by module
→ checklist
→ save role_permissions
```

System role protection:

- `admin`, `pelatih`, `siswa` tidak dapat dihapus;
- Admin role harus tetap full access;
- Coach baseline core sebaiknya di-seed/reconciled agar role `pelatih` tidak kehilangan fungsi Web fundamental secara tidak sengaja.
