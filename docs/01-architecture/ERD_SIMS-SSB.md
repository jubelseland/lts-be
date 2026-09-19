# ERD & Spesifikasi Skema Database — SIMS-SSB

**Versi:** 3.0  
**Status:** Final baseline hasil Audit 0–37  
**Database:** PostgreSQL  
**Primary key:** UUID untuk tabel domain kecuali bila implementasi existing memiliki alasan kuat yang tidak mengubah contract.

> Dokumen ini adalah target schema. Migration existing yang bertentangan boleh dihapus/diganti karena project masih development dan belum production.

---

## 1. Prinsip Skema

1. Tenant-domain table memiliki `tenant_id`, kecuali katalog global `permissions` dan `platform_users`.
2. `platform_users` terpisah dari tenant `users`.
3. Same-tenant relation wajib divalidasi pada service/policy.
4. Satu user boleh multiple roles.
5. System roles: `admin`, `pelatih`, `siswa` dan tidak dapat dihapus.
6. Permission adalah katalog system-defined, bukan custom string dari UI.
7. Student registration berada langsung di `students`; tidak ada `player_registrations`.
8. Age entity final adalah `age_classes`; tidak ada `age_groups`.
9. Squad tidak memiliki `training_period_id` dan tidak memiliki capacity.
10. Satu Student hanya memiliki satu active squad membership.
11. Satu Squad maksimal satu active Head Coach.
12. Training Period tidak overlap dan hanya satu active per tenant.
13. Satu schedule engine melayani Squad atau Tournament Team.
14. Tidak ada schedule exception table.
15. QR attendance stateless dan tidak disimpan per menit.
16. Employee attendance dan Coach attendance terpisah.
17. Tidak ada face matching fields.
18. Tidak ada Assessment subsystem.
19. Marketplace hanya 4 tabel domain utama, tanpa payment/pickup/variant/stock ledger.
20. Historical snapshot hanya disimpan bila memang diperlukan.

---

# 2. Platform

## 2.1 `platform_users`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| name | varchar(150) | NOT NULL |
| email | varchar(150) | UNIQUE, NOT NULL |
| password | varchar(255) | NOT NULL |
| is_active | boolean | DEFAULT true |
| last_login_at | timestamp | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada `tenant_id` dan tidak ada platform RBAC pada fase awal.

---

# 3. Tenant & Settings

## 3.1 `tenants`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| name | varchar(150) | NOT NULL |
| slug | varchar(150) | UNIQUE, NOT NULL |
| address | text | NULL |
| phone | varchar(30) | NULL |
| email | varchar(150) | NULL |
| logo_path | varchar(255) | NULL |
| status | varchar(20) | `active/suspended/inactive`, DEFAULT active |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak menggunakan `is_active` bersamaan dengan `status`.

## 3.2 `tenant_settings`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, UNIQUE, NOT NULL |
| timezone | varchar(64) | DEFAULT `Asia/Makassar` |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Pengaturan absensi tidak berada di tabel ini.

## 3.3 `attendance_settings`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, UNIQUE, NOT NULL |
| latitude | decimal(10,7) | NOT NULL |
| longitude | decimal(11,7) | NOT NULL |
| radius_meters | integer | NOT NULL, > 0 |
| require_selfie | boolean | DEFAULT true |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Satu tenant = satu titik lokasi absensi untuk fase saat ini.
GPS wajib pada employee/coach attendance check-in dan check-out. Selfie mengikuti `require_selfie`: wajib bila true dan tidak wajib bila false.

## 3.4 `home_banners`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| image_path | varchar(255) | NOT NULL |
| sort_order | integer | DEFAULT 0 |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada title/content/link/button.

---

# 4. Identity & Access

## 4.1 `users`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | varchar(150) | NOT NULL |
| username | varchar(150) | NULL |
| email | varchar(150) | NULL |
| password | varchar(255) | NOT NULL |
| avatar_path | varchar(255) | NULL |
| is_active | boolean | DEFAULT true |
| last_login_at | timestamp | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Recommended unique indexes: `(tenant_id, username)` when username not null, `(tenant_id, email)` when email not null.
CHECK/invariant: `username IS NOT NULL OR email IS NOT NULL`. Tenant login menggunakan `email OR NISN + password`; NISN dicari melalui relasi `students.user_id`. Username hanya data legacy dan bukan login identifier.
`users.name` adalah account/display name.

## 4.2 `roles`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| code | varchar(100) | NOT NULL |
| name | varchar(150) | NOT NULL |
| is_system | boolean | DEFAULT false |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(tenant_id, code)`.

System role codes: `admin`, `pelatih`, `siswa`.

## 4.3 `permissions`

Global system-defined permission catalog.

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| code | varchar(150) | UNIQUE, NOT NULL |
| module | varchar(100) | NOT NULL |
| action | varchar(100) | NOT NULL |
| description | varchar(255) | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada `tenant_id`.

## 4.4 `user_roles`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| user_id | uuid | FK users, NOT NULL |
| role_id | uuid | FK roles, NOT NULL |
| created_at | timestamp | NOT NULL |

Unique: `(user_id, role_id)`. User dan Role wajib tenant sama.

## 4.5 `role_permissions`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| role_id | uuid | FK roles, NOT NULL |
| permission_id | uuid | FK permissions, NOT NULL |
| created_at | timestamp | NOT NULL |

Unique: `(role_id, permission_id)`.

---

# 5. Personnel & Coaching

## 5.1 `employees`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| user_id | uuid | FK users, UNIQUE, NULL |
| employee_number | varchar(50) | NULL |
| full_name | varchar(150) | NOT NULL |
| phone | varchar(30) | NULL |
| address | text | NULL |
| birth_date | date | NULL |
| join_date | date | NULL |
| employment_status | varchar(30) | NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tipe employee ditentukan dari role user pada `user_roles`: role `pelatih` untuk Coach dan role custom untuk staff. Custom Role user wajib memiliki Employee record.
`employees.full_name` adalah personnel domain full name.

## 5.2 `coach_profiles`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| employee_id | uuid | FK employees, UNIQUE, NOT NULL |
| specialization | varchar(150) | NULL |
| license_number | varchar(100) | NULL |
| coaching_notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

---

# 6. Students

## 6.1 `students`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| user_id | uuid | FK users, UNIQUE, NULL |
| nik | varchar(32) | NULL |
| nisn | varchar(32) | NULL |
| name | varchar(150) | NOT NULL |
| birth_date | date | NOT NULL |
| gender | varchar(20) | NULL |
| address | text | NULL |
| photo_path | varchar(255) | NULL |
| join_date | date | NULL |
| registration_status | varchar(30) | NOT NULL, DEFAULT submitted |
| registration_submitted_at | timestamp | NULL |
| registration_reviewed_at | timestamp | NULL |
| registration_reviewed_by | uuid | FK users, NULL |
| registration_notes | text | NULL |
| player_status | varchar(20) | NOT NULL, DEFAULT pending |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Recommended partial unique indexes per tenant when populated: `nik`, `nisn`.

Registration statuses: `draft/submitted/under_review/accepted/rejected/waitlisted`.

Player statuses: `pending/active/inactive/alumni`.
`students.name` adalah Student domain full name.

## 6.2 `student_guardians`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| name | varchar(150) | NOT NULL |
| relation | varchar(50) | NOT NULL |
| phone | varchar(30) | NULL |
| email | varchar(150) | NULL |
| is_primary_contact | boolean | DEFAULT false |
| is_emergency_contact | boolean | DEFAULT false |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada `user_id`.

## 6.3 `student_documents`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| document_type | varchar(100) | NOT NULL |
| file_path | varchar(255) | NOT NULL |
| original_name | varchar(255) | NULL |
| mime_type | varchar(100) | NULL |
| file_size | bigint | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada verification status.

---

# 7. Age Class, Squad, Membership & Assignment

## 7.1 `age_classes`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| code | varchar(20) | NOT NULL |
| name | varchar(100) | NOT NULL |
| age | smallint | NOT NULL, > 0 |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(tenant_id, age)` dan `(tenant_id, code)`.

Contoh: `code=U9`, `age=9`.

## 7.2 `squads`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| age_class_id | uuid | FK age_classes, NOT NULL |
| name | varchar(100) | NOT NULL |
| code | varchar(50) | NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada `training_period_id` dan `capacity`.

## 7.3 `student_squad_memberships`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| squad_id | uuid | FK squads, NOT NULL |
| starts_at | date | NOT NULL |
| ends_at | date | NULL |
| status | varchar(20) | `active/ended`, NOT NULL |
| source | varchar(20) | `manual/promotion/transfer`, NOT NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

PostgreSQL partial unique index: maksimal satu row `status='active'` per `(tenant_id, student_id)`.

## 7.4 `coach_squad_assignments`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| coach_profile_id | uuid | FK coach_profiles, NOT NULL |
| squad_id | uuid | FK squads, NOT NULL |
| assignment_type | varchar(20) | `head/assistant`, NOT NULL |
| starts_at | date | NOT NULL |
| ends_at | date | NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Partial unique rules:

- satu active Head Coach per Squad;
- satu active assignment untuk kombinasi Coach + Squad.

## 7.5 `squad_progression_rules`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| from_squad_id | uuid | FK squads, NOT NULL |
| to_squad_id | uuid | FK squads, NOT NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Maksimal satu active progression rule per `from_squad_id`.

---

# 8. Training Period & Promotion

## 8.1 `training_periods`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | varchar(100) | NOT NULL |
| start_date | date | NOT NULL |
| end_date | date | NOT NULL |
| reference_year | smallint | NOT NULL |
| is_active | boolean | DEFAULT false |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Rules:

- `end_date >= start_date`;
- date range tidak overlap dalam tenant;
- partial unique: maksimal satu `is_active=true` per tenant.

Overlap wajib dijaga service transaction; DB exclusion constraint boleh digunakan bila project mengaktifkan extension yang diperlukan.

## 8.2 `promotion_runs`

Hanya menyimpan execution history. Preview dihitung realtime dan tidak memiliki item table.

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| training_period_id | uuid | FK training_periods, NOT NULL |
| from_reference_year | smallint | NOT NULL |
| to_reference_year | smallint | NOT NULL |
| effective_date | date | NOT NULL |
| idempotency_key | varchar(120) | NOT NULL |
| executed_by | uuid | FK users, NOT NULL |
| executed_at | timestamp | NOT NULL |
| promoted_count | integer | DEFAULT 0 |
| summary | jsonb | NULL |
| created_at | timestamp | NOT NULL |

Unique: `(tenant_id, idempotency_key)`.

---

# 9. Schedule & Sessions

## 9.1 `training_schedule_templates`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| training_period_id | uuid | FK training_periods, NULL |
| squad_id | uuid | FK squads, NULL |
| tournament_team_id | uuid | FK tournament_teams, NULL |
| coach_profile_id | uuid | FK coach_profiles, NULL |
| day_of_week | smallint | 1..7, NOT NULL |
| start_time | time | NOT NULL |
| end_time | time | NOT NULL |
| starts_on | date | NOT NULL |
| ends_on | date | NOT NULL |
| location | varchar(150) | NULL |
| training_focus | varchar(150) | NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

CHECK: exactly one of `squad_id` or `tournament_team_id` must be non-null.

Template adalah recurrence definition. Field actual disalin ke `training_sessions` saat generate; perubahan template tidak retroaktif. Perubahan satu Session dilakukan langsung pada `training_sessions`.

Regular Squad schedule normally has `training_period_id`. Tournament Team schedule may leave it null and use `starts_on/ends_on`.

Conflict: same Squad/Tournament Team or Coach must not overlap in effective dates/day/time.

## 9.2 `training_sessions`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| schedule_template_id | uuid | FK training_schedule_templates, NULL |
| training_period_id | uuid | FK training_periods, NULL |
| squad_id | uuid | FK squads, NULL |
| tournament_team_id | uuid | FK tournament_teams, NULL |
| coach_profile_id | uuid | FK coach_profiles, NULL |
| session_date | date | NOT NULL |
| start_time | time | NOT NULL |
| end_time | time | NOT NULL |
| location | varchar(150) | NULL |
| training_focus | varchar(150) | NULL |
| status | varchar(20) | `scheduled/completed/cancelled`, NOT NULL |
| attendance_opened_at | timestamp | NULL |
| attendance_opened_by | uuid | FK users, NULL |
| attendance_closed_at | timestamp | NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

CHECK: exactly one of `squad_id` or `tournament_team_id` must be non-null.

Unique when generated from template: `(schedule_template_id, session_date)`.

Additional session uses `schedule_template_id = NULL`.

## 9.3 `calendar_events`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| title | varchar(150) | NOT NULL |
| type | varchar(50) | NOT NULL |
| start_date | date | NOT NULL |
| end_date | date | NOT NULL |
| affects_training | boolean | DEFAULT false |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada `schedule_exceptions`.

---

# 10. Attendance

## 10.1 `student_attendance_entries`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| training_session_id | uuid | FK training_sessions, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| status | varchar(20) | `hadir/terlambat/izin/sakit/alpa`, NOT NULL |
| source | varchar(20) | `qr/manual`, NOT NULL |
| checked_at | timestamp | NULL |
| recorded_by | uuid | FK users, NOT NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(training_session_id, student_id)`.

## 10.2 `employee_attendance_entries`

Untuk Employee non-Coach daily attendance.

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| employee_id | uuid | FK employees, NOT NULL |
| attendance_date | date | NOT NULL |
| check_in_at | timestamp | NULL |
| check_out_at | timestamp | NULL |
| check_in_latitude | decimal(10,7) | NULL |
| check_in_longitude | decimal(11,7) | NULL |
| check_out_latitude | decimal(10,7) | NULL |
| check_out_longitude | decimal(11,7) | NULL |
| check_in_distance_meters | decimal(10,2) | NULL |
| check_out_distance_meters | decimal(10,2) | NULL |
| check_in_radius_snapshot | integer | NULL |
| check_out_radius_snapshot | integer | NULL |
| check_in_selfie_path | varchar(255) | NULL |
| check_out_selfie_path | varchar(255) | NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(employee_id, attendance_date)`.

`attendance_date` hanya valid untuk daily weekday attendance sesuai business calendar tenant. Kolom check-in/check-out dan field turunannya nullable sebelum action dilakukan; pada action check-in/check-out, GPS (`latitude` + `longitude`) wajib dan selfie wajib hanya bila `attendance_settings.require_selfie=true`.

## 10.3 `coach_attendance_entries`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| training_session_id | uuid | FK training_sessions, NOT NULL |
| coach_profile_id | uuid | FK coach_profiles, NOT NULL |
| check_in_at | timestamp | NULL |
| check_out_at | timestamp | NULL |
| check_in_latitude | decimal(10,7) | NULL |
| check_in_longitude | decimal(11,7) | NULL |
| check_in_distance_meters | decimal(10,2) | NULL |
| check_in_radius_snapshot | integer | NULL |
| check_in_selfie_path | varchar(255) | NULL |
| check_out_latitude | decimal(10,7) | NULL |
| check_out_longitude | decimal(11,7) | NULL |
| check_out_distance_meters | decimal(10,2) | NULL |
| check_out_radius_snapshot | integer | NULL |
| check_out_selfie_path | varchar(255) | NULL |
| status | varchar(20) | `present/late/absent/excused`, NOT NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(training_session_id, coach_profile_id)`.

Tidak ada face score/verification fields.
Kolom check-in/check-out dan field turunannya nullable sebelum action dilakukan; pada masing-masing action, GPS wajib dan selfie wajib hanya bila `attendance_settings.require_selfie=true`.

---

# 11. Leave / Izin

## 11.1 `student_leave_requests`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| start_date | date | NOT NULL |
| end_date | date | NOT NULL |
| reason | text | NOT NULL |
| attachment_path | varchar(255) | NULL |
| status | varchar(30) | `submitted/coach_approved/approved/rejected`, NOT NULL |
| coach_reviewed_by | uuid | FK users, NULL |
| coach_reviewed_at | timestamp | NULL |
| coach_review_notes | text | NULL |
| admin_reviewed_by | uuid | FK users, NULL |
| admin_reviewed_at | timestamp | NULL |
| admin_review_notes | text | NULL |
| auto_approve_at | timestamp | NULL |
| approval_source | varchar(20) | `admin/auto`, NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Lifecycle Student Leave: Student submit menghasilkan `submitted`; Coach approve menjadi `coach_approved` dan mengisi `auto_approve_at=now()+10 menit`; Admin dapat approve/reject sebelum timeout; timeout setelah Coach approve menjadi `approved` dengan `approval_source=auto`. Coach reject atau Admin reject menjadi `rejected`.

## 11.2 `employee_leave_requests`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| employee_id | uuid | FK employees, NOT NULL |
| start_date | date | NOT NULL |
| end_date | date | NOT NULL |
| reason | text | NOT NULL |
| attachment_path | varchar(255) | NULL |
| status | varchar(20) | `submitted/approved/rejected`, NOT NULL |
| reviewed_by | uuid | FK users, NULL |
| reviewed_at | timestamp | NULL |
| review_notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

---

# 12. Raport & Achievement

## 12.1 `player_reports`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| training_period_id | uuid | FK training_periods, NOT NULL |
| average_score | decimal(5,2) | NOT NULL |
| file_path | varchar(255) | NOT NULL |
| original_name | varchar(255) | NULL |
| mime_type | varchar(100) | NULL |
| file_size | bigint | NULL |
| uploaded_by | uuid | FK users, NOT NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Recommended unique: `(tenant_id, student_id, training_period_id)`.

Tidak ada assessment tables.

## 12.2 `achievement_types`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | varchar(150) | NOT NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

## 12.3 `player_achievements`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| achievement_type_id | uuid | FK achievement_types, NOT NULL |
| title | varchar(200) | NOT NULL |
| level | varchar(100) | NULL |
| organizer | varchar(150) | NULL |
| achievement_date | date | NOT NULL |
| rank | varchar(50) | NULL |
| certificate_path | varchar(255) | NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada tournament FK wajib.

---

# 13. Tournament

## 13.1 `tournaments`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | varchar(200) | NOT NULL |
| age_class_id | uuid | FK age_classes, NULL |
| location | varchar(200) | NULL |
| start_date | date | NOT NULL |
| end_date | date | NOT NULL |
| status | varchar(30) | `draft/upcoming/ongoing/completed/cancelled`, NOT NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Start/end adalah periode Tournament. Tidak ada `tournament_periods`.

## 13.2 `tournament_teams`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| tournament_id | uuid | FK tournaments, NOT NULL |
| name | varchar(150) | NOT NULL |
| squad_id | uuid | FK squads, NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

`squad_id` optional karena Team Tournament dapat merupakan selection dari beberapa Squad.

## 13.3 `tournament_rosters`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| tournament_team_id | uuid | FK tournament_teams, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| jersey_number | varchar(10) | NULL |
| position | varchar(50) | NULL |
| assigned_by | uuid | FK users, NOT NULL |
| assigned_at | timestamp | NOT NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(tournament_team_id, student_id)`.

Tidak ada invitation/confirmation status.

## 13.4 `tournament_matches`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| tournament_id | uuid | FK tournaments, NOT NULL |
| tournament_team_id | uuid | FK tournament_teams, NOT NULL |
| opponent | varchar(200) | NOT NULL |
| match_date | timestamp | NOT NULL |
| location | varchar(200) | NULL |
| score_for | integer | NULL |
| score_against | integer | NULL |
| result | varchar(10) | `win/draw/loss`, NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada `tournament_results`.

---

# 14. Health

## 14.1 `injuries`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| training_session_id | uuid | FK training_sessions, NULL |
| reported_by | uuid | FK users, NOT NULL |
| occurred_at | timestamp | NOT NULL |
| location | varchar(200) | NULL |
| injury_type | varchar(100) | NOT NULL |
| severity | varchar(20) | `minor/moderate/severe`, NOT NULL |
| initial_treatment | text | NULL |
| status | varchar(30) | `reported/monitoring/referred/recovered/closed`, NOT NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

## 14.2 `health_partners`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | varchar(200) | NOT NULL |
| facility_type | varchar(50) | e.g. `hospital/clinic`, NOT NULL |
| phone | varchar(30) | NULL |
| address | text | NULL |
| operating_hours | varchar(255) | NULL |
| is_active | boolean | DEFAULT true |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

## 14.3 `injury_referrals`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| injury_id | uuid | FK injuries, NOT NULL |
| health_partner_id | uuid | FK health_partners, NOT NULL |
| referral_date | date | NOT NULL |
| status | varchar(30) | `referred/in_treatment/completed/cancelled`, NOT NULL |
| referred_by | uuid | FK users, NOT NULL |
| document_path | varchar(255) | NULL |
| follow_up_notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

---

# 15. Finance & Scholarship

## 15.1 `bill_types`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | varchar(150) | NOT NULL |
| code | varchar(100) | NOT NULL |
| default_amount | decimal(14,2) | NOT NULL |
| billing_cycle | varchar(20) | `one_time/monthly/annual/custom`, NOT NULL |
| description | text | NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(tenant_id, code)`.

## 15.2 `billing_rules`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| bill_type_id | uuid | FK bill_types, NOT NULL |
| age_class_id | uuid | FK age_classes, NULL |
| squad_id | uuid | FK squads, NULL |
| amount | decimal(14,2) | NOT NULL |
| starts_on | date | NULL |
| ends_on | date | NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

CHECK: tidak boleh mengisi `age_class_id` dan `squad_id` sekaligus. Keduanya NULL berarti global rule.

Priority: Squad > Age Class > Bill Type Default, setelah Student Override diperiksa terlebih dahulu.

## 15.3 `student_fee_overrides`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| bill_type_id | uuid | FK bill_types, NOT NULL |
| amount | decimal(14,2) | NOT NULL |
| starts_on | date | NULL |
| ends_on | date | NULL |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

## 15.4 `finance_bills`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| bill_type_id | uuid | FK bill_types, NOT NULL |
| period_key | varchar(50) | NULL |
| title | varchar(200) | NOT NULL |
| original_amount | decimal(14,2) | NOT NULL |
| discount_amount | decimal(14,2) | DEFAULT 0 |
| amount_due | decimal(14,2) | NOT NULL |
| issued_at | timestamp | NULL |
| due_date | date | NULL |
| status | varchar(30) | `draft/issued/partially_paid/paid/overdue/cancelled`, NOT NULL |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Nominal/diskon adalah snapshot.
`period_key` adalah billing period identifier, misalnya `2026-08`, `2026-09`, atau `2027`. Finance Bill tidak memakai `training_period_id`.

## 15.5 `scholarships`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | varchar(150) | NOT NULL |
| discount_type | varchar(20) | `full/percentage/fixed`, NOT NULL |
| discount_value | decimal(14,2) | NULL |
| is_active | boolean | DEFAULT true |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

`discount_value` boleh NULL untuk `full`.

## 15.6 `scholarship_bill_types`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| scholarship_id | uuid | FK scholarships, NOT NULL |
| bill_type_id | uuid | FK bill_types, NOT NULL |
| created_at | timestamp | NOT NULL |

Unique: `(scholarship_id, bill_type_id)`.

## 15.7 `student_scholarships`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| student_id | uuid | FK students, NOT NULL |
| scholarship_id | uuid | FK scholarships, NOT NULL |
| starts_on | date | NOT NULL |
| ends_on | date | NULL |
| is_active | boolean | DEFAULT true |
| notes | text | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

## 15.8 `finance_payment_attempts`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| finance_bill_id | uuid | FK finance_bills, NOT NULL |
| provider | varchar(50) | NOT NULL |
| channel | varchar(50) | NULL |
| external_reference | varchar(150) | NULL |
| idempotency_key | varchar(120) | NOT NULL |
| amount | decimal(14,2) | NOT NULL |
| status | varchar(20) | `pending/paid/failed/expired/cancelled`, NOT NULL |
| expires_at | timestamp | NULL |
| callback_payload | jsonb | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(tenant_id, idempotency_key)`.

Manual payment dapat memakai `provider=manual`.

## 15.9 `finance_payments`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| finance_bill_id | uuid | FK finance_bills, NOT NULL |
| payment_attempt_id | uuid | FK finance_payment_attempts, UNIQUE, NOT NULL |
| amount_paid | decimal(14,2) | NOT NULL |
| fee_amount | decimal(14,2) | DEFAULT 0 |
| paid_at | timestamp | NOT NULL |
| settled_at | timestamp | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Provider/channel/reference tidak diduplikasi di sini.

---

# 16. Announcement & Notification

## 16.1 `announcements`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| created_by | uuid | FK users, NOT NULL |
| title | json | `{id, en}`, NOT NULL |
| content | json | `{id, en}`, NOT NULL |
| attachment_path | varchar(255) | NULL |
| status | varchar(20) | `draft/published/archived`, NOT NULL |
| published_at | timestamp | NULL |
| expires_at | timestamp | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

## 16.2 `announcement_targets`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| announcement_id | uuid | FK announcements, NOT NULL |
| target_type | varchar(30) | `all/role/age_class/squad/student/employee`, NOT NULL |
| target_id | uuid | NULL |
| created_at | timestamp | NOT NULL |

`target_id` divalidasi sesuai `target_type`. Jika `all`, target_id harus NULL.

## 16.3 `notifications`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| user_id | uuid | FK users, NOT NULL |
| type | varchar(100) | NOT NULL |
| title | json | `{id, en}`, NOT NULL |
| message | json | `{id, en}`, NOT NULL |
| data | jsonb | NULL |
| source_type | varchar(100) | NULL |
| source_id | uuid | NULL |
| read_at | timestamp | NULL |
| created_at | timestamp | NOT NULL |

Tidak ada notification_reads table.

## 16.4 `user_push_tokens`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| user_id | uuid | FK users, NOT NULL |
| token | text | UNIQUE, NOT NULL |
| platform | varchar(20) | NULL |
| is_active | boolean | DEFAULT true |
| last_used_at | timestamp | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

---

# 17. Marketplace Internal

## 17.1 `marketplace_categories`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| name | json | `{id, en}`, NOT NULL |
| sort_order | integer | DEFAULT 0 |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

## 17.2 `marketplace_products`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| marketplace_category_id | uuid | FK marketplace_categories, NOT NULL |
| name | json | `{id, en}`, NOT NULL |
| description | json | `{id, en}`, NULL |
| image_path | varchar(255) | NULL |
| price | decimal(14,2) | NOT NULL |
| stock_quantity | integer | NOT NULL, DEFAULT 0, >= 0 |
| is_active | boolean | DEFAULT true |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Tidak ada variant/current stock table lain.

## 17.3 `marketplace_orders`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| order_number | varchar(80) | NOT NULL |
| buyer_user_id | uuid | FK users, NOT NULL |
| status | varchar(20) | `pending/completed/cancelled`, NOT NULL |
| payment_method | varchar(20) | `cash/transfer/qris`, NULL |
| sale_note | text | NULL |
| completed_by | uuid | FK users, NULL |
| completed_at | timestamp | NULL |
| cancelled_at | timestamp | NULL |
| created_at | timestamp | NOT NULL |
| updated_at | timestamp | NOT NULL |

Unique: `(tenant_id, order_number)`.

Rules:

- buyer hanya Student/Coach authenticated;
- buyer dapat cancel own pending order;
- Admin tidak dapat cancel;
- complete dilakukan Admin atau authorized Web actor yang memiliki permission `marketplace.order.complete`;
- complete wajib mengisi `payment_method`; `completed_by` menyimpan actor Web yang menyelesaikan.

## 17.4 `marketplace_order_items`

| Field | Type | Constraint |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK tenants, NOT NULL |
| marketplace_order_id | uuid | FK marketplace_orders, NOT NULL |
| marketplace_product_id | uuid | FK marketplace_products, NOT NULL |
| product_name_snapshot | json | `{id, en}`, NOT NULL |
| unit_price_snapshot | decimal(14,2) | NOT NULL |
| quantity | integer | NOT NULL, > 0 |
| created_at | timestamp | NOT NULL |

No line_total; dihitung `unit_price_snapshot * quantity`.

Checkout order + stock decrement harus satu DB transaction dengan row locking. Cancel buyer mengembalikan stock dalam transaction yang sama.

---

# 18. Relasi Utama

```text
platform_users                     (platform only)

tenants
├── tenant_settings
├── attendance_settings
├── home_banners
├── users
│   ├── user_roles → roles → role_permissions → permissions(global)
│   ├── employees → coach_profiles
│   └── students
├── students
│   ├── student_guardians
│   ├── student_documents
│   ├── student_squad_memberships → squads → age_classes
│   ├── student_leave_requests
│   ├── player_reports
│   ├── player_achievements
│   ├── injuries → injury_referrals → health_partners
│   ├── finance_bills
│   └── student_scholarships
├── squads
│   ├── coach_squad_assignments → coach_profiles
│   └── squad_progression_rules
├── training_periods
│   └── promotion_runs
├── training_schedule_templates
│   └── training_sessions
│       ├── student_attendance_entries
│       └── coach_attendance_entries
├── employee_attendance_entries
├── employee_leave_requests
├── tournaments
│   ├── tournament_teams
│   │   └── tournament_rosters
│   └── tournament_matches
├── finance
│   ├── bill_types → billing_rules
│   ├── student_fee_overrides
│   ├── scholarships → scholarship_bill_types
│   └── finance_bills → finance_payment_attempts → finance_payments
├── announcements → announcement_targets
├── notifications
├── user_push_tokens
└── marketplace_categories
    └── marketplace_products
        └── marketplace_order_items ← marketplace_orders ← users
```

# 19. Explicitly Removed Tables

Target schema tidak memiliki:

- `player_registrations`
- `registration_documents`
- `age_groups`
- `schedule_exceptions`
- `assessment_templates`
- `assessment_criteria`
- `player_assessments`
- `player_assessment_scores`
- `tournament_periods`
- `tournament_results`
- `tournament_schedules`
- `tournament_training_sessions`
- `tournament_attendances`
- `partner_hospitals`
- `partner_clinics`
- `announcement_translations`
- `notification_reads`
- `marketplace_variants`
- `pickup_locations`
- `location_stocks`
- `stock_movements`
- `marketplace_payments`
- `pickup_confirmations`
- `platform_roles`
- `platform_permissions`
- `platform_user_roles`
- `platform_role_permissions`

# 20. Urutan Migration Target

1. Platform, tenant, settings.
2. Users, roles, global permissions, pivots.
3. Employees, coach profiles.
4. Students, guardians, documents.
5. Age classes, squads, memberships, coach assignments, progression.
6. Training periods, promotion runs.
7. Tournaments + tournament teams/rosters (diperlukan FK schedule owner tournament team).
8. Training schedule templates, training sessions, calendar events.
9. Student/Employee/Coach attendance.
10. Student/Employee leave.
11. Player reports, achievements.
12. Health partners, injuries, referrals.
13. Finance, scholarships, payment attempts/payments.
14. Announcements, targets, notifications, push tokens.
15. Home banners.
16. Marketplace categories, products, orders, order items.

Migration final harus dapat dijalankan dari database kosong dengan `php artisan migrate:fresh`.
