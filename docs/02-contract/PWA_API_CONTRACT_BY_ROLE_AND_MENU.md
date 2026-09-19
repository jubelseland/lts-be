# PWA API Contract by Role & Menu — SIMS-SSB

**Versi:** 3.0  
**Status:** Final source of truth  
**Global API Base:** `/api/v1`  
**PWA Application Prefix:** `/api/v1/pwa`

## 1. One PWA Application

Hanya satu codebase PWA. Setelah login backend meng-resolve actor:

```text
Student
Coach
Employee/Custom Role
```

Endpoint authentication berada di `/api/v1/auth/...`. Endpoint PWA pada dokumen ini berada di bawah `/api/v1/pwa/...`; notasi `/student/...`, `/coach/...`, `/employee/...`, dan `/marketplace/...` adalah suffix setelah prefix tersebut. Public registration berada di luar scope REST API/PWA ini.

`GET /api/v1/auth/me` mengembalikan account dan actor contexts. Jika hanya ada satu actor context, backend/client auto-resolve. Jika ada lebih dari satu, client wajib memilih `active_actor`: `student`, `coach`, atau `employee`; pilihan tersebut menjadi actor context untuk request PWA berikutnya. Admin tidak memiliki Admin PWA mode.

Admin, Guardian, dan Superadmin tidak memiliki PWA contract.

## 2. Shared PWA

| Menu/Fungsi | Method | Endpoint | Rule |
|---|---|---|---|
| Login | POST | `/api/v1/auth/login` | Hanya actor PWA |
| Logout | POST | `/api/v1/auth/logout` | revoke token aktif |
| Actor/Profile shell | GET | `/me` (full: `/api/v1/pwa/me`) | Resolve Student/Coach/Employee dan active actor |
| Home | GET | `/home` | Response disesuaikan actor |
| Home banners | GET | `/home/banners` | Active tenant banners |
| Notifications | GET | `/notifications` | Own notifications |
| Unread count | GET | `/notifications/unread-count` | Own notifications |
| Mark read | POST | `/notifications/{notification}/read` | Own notification |
| Mark all read | POST | `/notifications/read-all` | Own notifications |
| Push token | POST | `/push-tokens` | Register/update device token |
| Remove push token | DELETE | `/push-tokens/{token}` | Own token |

## 3. Student PWA

### Menu Final

1. Home
2. Jadwal
3. Absensi
4. Izin
5. Raport
6. Prestasi
7. Turnamen
8. Kesehatan
9. Tagihan
10. Marketplace
11. Notifikasi
12. Profil

### 3.1 Profil

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/me` | Current Student |
| PATCH | `/student/me` | Hanya editable fields yang diizinkan |
| PATCH | `/student/me/password` | Current user |
| GET | `/student/guardians` | Own guardians |
| GET | `/student/ssb-profile` | Current tenant profile/location |

Response profil Student dapat memuat `nik` dan `nisn` sebagai data identitas baca-saja. Data tersebut tidak dapat diubah melalui PWA.
Student tidak mengelola registration/admin fields dari PWA.

### 3.2 Jadwal

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/sessions` | Squad + Tournament Team sessions |
| GET | `/student/sessions/{session}` | Session harus relevan untuk Student |

Recommended filters: `date`, `from`, `to`, `status`.

### 3.3 Absensi

| Method | Endpoint | Rule |
|---|---|---|
| POST | `/student/attendance/scan` | Body hanya `qr_token` |
| GET | `/student/attendance` | Own history |
| GET | `/student/attendance/summary` | Own summary |

Scan flow:

```text
verify signed token 60s
→ verify session open
→ verify Student roster
→ unique session+student
→ create attendance source=qr
```

### 3.4 Izin

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/leaves` | Own requests |
| POST | `/student/leaves` | Create own request |
| GET | `/student/leaves/{leave}` | Ownership |
Student Leave tidak memiliki cancel lifecycle. State final mengikuti `submitted → coach_approved → approved/rejected`.

### 3.5 Raport

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/reports` | Own reports |
| GET | `/student/reports/{report}` | Own report metadata + average |
| GET | `/student/reports/{report}/download` | Own private file |

Tidak ada assessment/score endpoint.

### 3.6 Prestasi

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/achievements` | Own achievements |
| GET | `/student/achievements/{achievement}` | Ownership |

### 3.7 Turnamen

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/tournaments` | Tournament melalui roster assignment |
| GET | `/student/tournaments/{tournament}` | Own relevant tournament |
| GET | `/student/tournaments/{tournament}/sessions` | Shared `training_sessions` filtered/owned through `tournament_team_id` |
| GET | `/student/tournaments/{tournament}/matches` | Relevant matches |

Tidak ada confirm/decline assignment.

### 3.8 Kesehatan

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/injuries` | Own injuries |
| GET | `/student/injuries/{injury}` | Own injury + referrals |

Read-only.

### 3.9 Tagihan

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/student/bills` | Own bills |
| GET | `/student/bills/{bill}` | Own bill + confirmed payments |
| POST | `/student/bills/{bill}/payment-attempts` | Bila channel payment Student digunakan |

Finance payment mengikuti Finance domain, bukan Marketplace.

### 3.10 Marketplace

Shared untuk Student dan Coach.

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/marketplace/categories` | Active category |
| GET | `/marketplace/products` | Active product + stock |
| GET | `/marketplace/products/{product}` | Tenant product |
| POST | `/marketplace/orders` | Auth Student/Coach; atomically decrement stock |
| GET | `/marketplace/orders` | Own orders |
| GET | `/marketplace/orders/{order}` | Own order |
| POST | `/marketplace/orders/{order}/cancel` | Buyer own + status pending; restore stock |

Create order request example:

```json
{
  "items": [
    {"product_id": "uuid", "quantity": 2}
  ]
}
```

Response harus mengandung `order_number`.

Tidak ada payment/pickup endpoint Marketplace.

## 4. Coach PWA

### Menu Final

1. Home
2. Jadwal Saya
3. Session / Absensi Pemain
4. Absensi Saya
5. Izin Saya
6. Team Saya
7. Izin Pemain
8. Turnamen
9. Marketplace
10. Notifikasi
11. Profil

Core Coach PWA bersifat fixed untuk actor Coach dan tidak bergantung checklist Web permission.

### 4.1 Profil

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/coach/me` | Current Coach |
| PATCH | `/coach/me` | Allowed own fields |
| PATCH | `/coach/me/password` | Current user |

### 4.2 Jadwal Saya

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/coach/sessions` | Session assigned to Coach |
| GET | `/coach/sessions/{session}` | Assignment/session scope |

Includes regular and Tournament Team sessions.

### 4.3 Absensi Coach / Session Check-in

| Method | Endpoint | Rule |
|---|---|---|
| POST | `/coach/sessions/{session}/check-in` | multipart GPS + conditional selfie |
| POST | `/coach/sessions/{session}/check-out` | multipart GPS + conditional selfie; Session scope |
| GET | `/coach/attendance` | Own Coach attendance history |

Check-in validates `attendance_settings` location/radius.

### 4.4 Student Attendance Session

| Method | Endpoint | Rule |
|---|---|---|
| POST | `/coach/sessions/{session}/attendance/open` | Coach harus checked-in pada Session |
| GET | `/coach/sessions/{session}/attendance/qr` | Current signed QR, 60-second window |
| GET | `/coach/sessions/{session}/attendance` | Roster + attendance status |
| PATCH | `/coach/sessions/{session}/attendance/{student}` | Manual set/correction within scope |
| POST | `/coach/sessions/{session}/attendance/close` | Close attendance |
| POST | `/coach/sessions/{session}/complete` | Complete Session bila policy mengizinkan |

Roster source mengikuti owner Session: Squad Membership atau Tournament Roster.

GPS wajib pada check-in dan check-out. Selfie wajib bila `attendance_settings.require_selfie=true`, dan tidak wajib bila false. Coach memakai `coach_attendance_entries`; tidak ada daily Coach attendance sebagai pengganti Session attendance.

Payload multipart check-in/check-out menggunakan `latitude`, `longitude`, dan `selfie`; server memetakan ke field `check_in_*` atau `check_out_*` pada `coach_attendance_entries`.

### 4.5 Team Saya

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/coach/squads` | Active Coach assignments |
| GET | `/coach/squads/{squad}` | Assignment scope |
| GET | `/coach/squads/{squad}/students` | Active roster |

### 4.6 Izin Pemain

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/coach/student-leaves` | Requests Student Team Coach |
| GET | `/coach/student-leaves/{leave}` | Scope check |
| POST | `/coach/student-leaves/{leave}/approve` | submitted → coach_approved; set auto_approve_at +10m |
| POST | `/coach/student-leaves/{leave}/reject` | submitted → rejected |

### 4.7 Izin Saya

Coach memakai Employee identity yang sama untuk own Employee Leave:

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/employee/leaves` | Own employee leaves |
| POST | `/employee/leaves` | Create own request |
| GET | `/employee/leaves/{leave}` | Own request |

Tidak ada employee leave cancel endpoint. Review dilakukan Admin atau authorized Web actor dengan permission terkait.

### 4.8 Turnamen

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/coach/tournaments` | Tournament relevant to Coach/team/session |
| GET | `/coach/tournaments/{tournament}` | Scope |
| GET | `/coach/tournaments/{tournament}/teams` | Scope |
| GET | `/coach/tournaments/{tournament}/matches` | Scope |

Tournament management mutation adalah Web permission unless explicitly added later to PWA contract.

### 4.9 Marketplace

Gunakan shared Marketplace endpoints pada §3.10 sebagai buyer.

## 5. Employee / Custom Role PWA

### Menu Final

1. Home
2. Absensi Saya
3. Izin Saya
4. Notifikasi
5. Profil

Custom Role selalu terkait Employee.

### 5.1 Profil

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/employee/me` | Current Employee |
| PATCH | `/employee/me` | Allowed own fields |
| PATCH | `/employee/me/password` | Current user |

### 5.2 Daily Attendance

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/employee/attendance/today` | Own today record |
| GET | `/employee/attendance` | Own history |
| POST | `/employee/attendance/check-in` | GPS + conditional selfie; weekday/business rule |
| POST | `/employee/attendance/check-out` | GPS + conditional selfie; existing day record |

GPS wajib pada check-in dan check-out. Selfie wajib bila `attendance_settings.require_selfie=true`, dan tidak wajib bila false. Employee actor yang memiliki Coach Profile menggunakan Coach attendance flow untuk coaching session; jangan membuat daily Coach attendance melalui endpoint ini sebagai replacement Session attendance.

Payload multipart check-in/check-out menggunakan `latitude`, `longitude`, dan `selfie`; server memetakan ke field `check_in_*` atau `check_out_*` pada `employee_attendance_entries`.

### 5.3 Izin Saya

| Method | Endpoint | Rule |
|---|---|---|
| GET | `/employee/leaves` | Own employee leaves |
| POST | `/employee/leaves` | Create own request |
| GET | `/employee/leaves/{leave}` | Own request |

Status hanya `submitted`, `approved`, `rejected`. Tidak ada cancel endpoint.

## 6. Admin PWA

Tidak ada Admin PWA contract.

## 7. Guardian PWA

Tidak ada Guardian login atau PWA contract.

## 8. Scope & Security Tests Wajib

- Student tidak bisa membaca Student lain.
- Coach tidak bisa membaca Team/Student/Session di luar scope.
- Employee tidak bisa membaca attendance Employee lain.
- Marketplace buyer tidak bisa melihat/cancel order buyer lain.
- QR expired/tampered ditolak.
- Cross-tenant UUID ditolak.
