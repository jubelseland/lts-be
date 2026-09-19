# Role & Channel Matrix — SIMS-SSB

**Versi:** 3.0  
**Status:** Final baseline hasil Audit 0–37

## 1. Actor Final

| Actor | Identity | Web Tenant | PWA | Catatan |
|---|---|---:|---:|---|
| Superadmin | `platform_users` | Tidak | Tidak | Web Platform terpisah |
| Admin | tenant `users`, role `admin` | Full | Tidak wajib/tidak digunakan | Semua tenant permission |
| Coach | `users` → `employees` → `coach_profiles`, role `pelatih` | Ya, baseline Coach + permission tambahan | Ya, fixed Coach PWA | Scope dibatasi assignment/session |
| Custom Role | `users` → `employees` | Ya, sesuai permission | Ya, fixed Employee PWA | Role custom selalu untuk Employee |
| Student | `users` ↔ `students`, role `siswa` | Tidak | Ya, fixed Student PWA | Hanya data sendiri |
| Guardian | `student_guardians` | Tidak | Tidak | Tidak memiliki login |

Public Visitor bukan authenticated role. Public registration tidak menjadi bagian dari backend REST API; pembuatan data siswa dilakukan melalui alur Web Tenant/Filament.

## 2. System Role

System role berikut tidak dapat dihapus:

- `admin`
- `pelatih`
- `siswa`

Custom Role dapat dibuat, diubah, diduplikasi, dan dihapus oleh Admin selama aman terhadap assignment user.

## 3. Multiple Role

Satu user boleh memiliki multiple roles melalui `user_roles`.

Permission Web efektif user adalah union seluruh permission dari role yang dimiliki, dengan policy domain tetap berlaku.

Role/permission dipisahkan dari actor/profile context. Actor context PWA yang tersedia:

- `student`: user memiliki Student profile;
- `coach`: user adalah Employee + `coach_profile` dan memiliki role `pelatih`;
- `employee`: user adalah Employee dan memiliki Custom Role.

Jika hanya ada satu context, backend/client auto-resolve. Jika ada lebih dari satu distinct context, user wajib memilih `active_actor`, misalnya Student Mode atau Coach Mode. Admin tidak memiliki Admin PWA mode. Coach + Custom Role tetap menggunakan satu Employee identity.

Contoh: memiliki permission `student.view` tidak otomatis membuat Coach dapat melihat seluruh Student. Coach tetap hanya dapat melihat Student yang berada dalam scope Team/assignment-nya.

## 4. PWA Access

PWA menggunakan actor-scoped contract, bukan sekadar permission Web.

### 4.1 Student PWA — Fixed

- Home
- Jadwal
- Absensi
- Izin
- Raport
- Prestasi
- Turnamen
- Kesehatan
- Tagihan
- Marketplace
- Notifikasi
- Profil

### 4.2 Coach PWA — Fixed

- Home
- Jadwal Saya
- Session / Absensi Pemain
- Absensi Saya
- Izin Saya
- Team Saya
- Izin Pemain
- Turnamen
- Marketplace
- Notifikasi
- Profil

### 4.3 Employee / Custom Role PWA — Fixed

- Home
- Absensi Saya
- Izin Saya
- Notifikasi
- Profil

Penambahan module operasional ke PWA Employee harus menjadi contract produk baru; Web permission tidak otomatis membuka CRUD Web di PWA.

### 4.4 Admin

Admin tidak membutuhkan PWA. Seluruh operasi tenant tersedia di Web Dashboard.

## 5. Web Access

### Admin

- Memiliki semua tenant permissions.
- Memiliki seluruh module/action tenant.
- Menjadi superset kemampuan Web Coach dan Custom Role.

### Coach

Role `pelatih` mendapatkan baseline Web permission yang sudah di-seed. Admin dapat menambah permission tambahan.

Baseline Coach Web mencakup:

- Dashboard;
- Student read pada scope Team Coach;
- Team Saya;
- Jadwal Saya;
- Training Session;
- Open/View/Close Student Attendance;
- Student Attendance view/update sesuai session;
- Student Leave review;
- Raport view;
- Prestasi view;
- Tournament view;
- Injury view/create;
- Announcement/Notification view.

PWA Employee dan Coach dapat melihat serta membuat Izin Saya melalui `employee_leave_requests`. Status Employee Leave hanya `submitted`, `approved`, atau `rejected`; tidak ada cancel action. Review dilakukan Admin atau authorized Web actor dengan permission terkait.

### Custom Role

- Tidak memiliki baseline module Web selain yang diberikan melalui permission.
- User yang menerima Custom Role wajib merupakan Employee.

## 6. Authorization Rule

Authorization memiliki dua lapisan:

```text
Permission Check
+
Domain Ownership / Scope Policy
```

Contoh:

- Admin dengan `student.view`: seluruh Student tenant.
- Coach dengan `student.view`: Student pada Team Coach.
- Student: data dirinya sendiri walaupun tidak memakai Web permission catalog.

## 7. Tenant Isolation

- Tenant diambil dari authenticated context.
- Client tidak memilih `tenant_id` bebas.
- FK lintas domain wajib berasal dari tenant yang sama.
- `platform_users` tidak memiliki `tenant_id`.

## 8. Permission Philosophy

Permission merupakan katalog system-defined.

Format direkomendasikan:

```text
<domain>.<action>
```

Contoh:

- `student.view`
- `student.create`
- `student.update`
- `student.registration.review`
- `squad.manage`
- `session.attendance.open`
- `finance.bill.manage`
- `marketplace.order.complete`

Admin tidak membuat permission code arbitrer dari UI. UI Role & Permission hanya memilih permission yang sudah dikenal sistem.
