# PRD — SIMS-SSB

## Sistem Informasi Manajemen Sekolah Sepak Bola

**Versi:** 3.0  
**Status:** Final baseline hasil Audit 0–37  
**Scope:** Source of truth untuk realignment development

---

## 1. Ringkasan Produk

SIMS-SSB adalah sistem Web Dashboard dan Progressive Web App untuk mengelola operasional Sekolah Sepak Bola: tenant/profil SSB, user dan permission, pegawai, pelatih, siswa, kelas umur, team, periode latihan, jadwal dan session, absensi, izin, raport, prestasi, finance, beasiswa, pembayaran tagihan, turnamen, cedera dan rujukan, announcement, notification, home banner, serta marketplace internal sederhana.

Sistem menggunakan tenant scope. Superadmin platform terpisah dari user tenant.

## 2. Actor Final

### 2.1 Superadmin

- Menggunakan Web Platform terpisah.
- Tidak menggunakan PWA.
- Disimpan di `platform_users`.
- Tidak berada di tenant `users`.
- Scope awal: tenant management, platform user, dan basic monitoring.

### 2.2 Admin

- System role `admin`.
- Web Dashboard tenant.
- Memiliki seluruh modul dan seluruh permission tenant.
- Tidak membutuhkan PWA.
- Role tidak dapat dihapus.

### 2.3 Coach / Pelatih

- System role `pelatih`.
- Merupakan `employee` dengan extension `coach_profile`.
- Menggunakan PWA Coach dengan menu inti yang fixed.
- Menggunakan Web Dashboard dengan baseline module/permission Coach yang sudah di-seed.
- Admin dapat menambahkan permission Web tambahan ke role Coach.
- Data Coach tetap dibatasi policy pada Team, Student, Schedule, Session, dan Tournament yang relevan.
- Role tidak dapat dihapus.

### 2.4 Custom Role / Pegawai

- Custom Role selalu digunakan untuk user yang merupakan `employee`.
- PWA yang digunakan adalah PWA Pegawai.
- Menu PWA inti: Home, Absensi Saya, Izin Saya, Notifikasi, Profil.
- Web Dashboard sepenuhnya berdasarkan permission role.
- Admin bebas membuat role seperti Finance Staff, Health Staff, Operations, Marketplace Staff, dan lain-lain.

### 2.5 Student / Siswa

- System role `siswa`.
- PWA only.
- Menu PWA bersifat fixed sesuai contract Student.
- Hanya dapat mengakses data miliknya sendiri.
- Role tidak dapat dihapus.

### 2.6 Guardian / Orang Tua / Wali

- Tidak memiliki login.
- Tidak memiliki role.
- Hanya data kontak pada `student_guardians`.

## 3. Role & Permission

- Satu `user` boleh memiliki multiple roles.
- Role/permission dipisahkan dari actor/profile context.
- System role yang tidak dapat dihapus: `admin`, `pelatih`, `siswa`.
- Custom Role bebas dibuat Admin.
- Permission merupakan katalog system-defined; Admin tidak membuat string permission arbitrer.
- Admin memperoleh seluruh tenant permission.
- Coach memperoleh baseline Web permission + dapat ditambahkan Admin.
- Custom Role Web access berasal dari permission yang di-assign.
- Visibility menu dan action Web harus berasal dari permission, bukan hardcoded nama role custom.
- PWA Student/Coach/Pegawai menggunakan actor-scoped contract yang fixed; Web permission tidak boleh menghilangkan core PWA Coach/Student/Pegawai.

PWA actor context yang tersedia:

- `student`: user memiliki Student profile;
- `coach`: user merupakan Employee + `coach_profile` dan memiliki system role `pelatih`;
- `employee`: user merupakan Employee dan memiliki Custom Role.

Jika hanya ada satu actor context, backend/client melakukan auto-resolve. Jika ada lebih dari satu distinct actor context, user wajib memilih `active_actor` (misalnya Student Mode atau Coach Mode). Admin tetap actor Web Tenant dan tidak memiliki Admin PWA mode. Coach + Custom Role tetap memakai satu Employee identity; permission Web efektif adalah union seluruh role.

## 4. Tenant & Profil SSB

### 4.1 Profil SSB

Satu menu Web `Profil SSB` dengan tab:

- Profil;
- Pengaturan Umum;
- Pengaturan Absensi.

Tidak ada menu Branding terpisah.

### 4.2 Absensi

Untuk fase saat ini, satu tenant hanya memiliki satu titik absensi SSB:

- latitude;
- longitude;
- radius meter;
- require selfie;
- aktif/nonaktif.

Tidak ada face matching, face scan, atau biometric recognition.

### 4.3 Home Banner

Web: `Content Management > Home Banner`.

User hanya mengelola gambar slider. Tidak ada title, subtitle, description, button, atau URL.

## 5. Personel & Coach

### 5.1 Employee

`employees` adalah master personel. `full_name` tetap disimpan walaupun user memiliki `name`.

Pegawai non-Coach melakukan absensi harian pada weekday menggunakan GPS radius. GPS wajib pada check-in dan check-out; selfie mengikuti `attendance_settings.require_selfie` pada kedua action.

### 5.2 Coach

Coach adalah Employee dengan `coach_profiles`.

Coach attendance berbeda dari Employee attendance:

- Employee attendance: harian/weekday.
- Coach attendance: mengikuti Training Session.

Coach check-in/check-out Session menggunakan GPS; selfie mengikuti `attendance_settings.require_selfie`. Setelah Coach check-in, Coach/Admin dapat membuka Student Attendance QR untuk Session tersebut.

## 6. Student Lifecycle & Registration

Tidak ada domain PPDB terpisah.

`player_registrations` dan `registration_documents` tidak digunakan.

Flow:

```text
Landing Registration
→ students(user_id = NULL, registration_status = submitted)
→ Admin Review
→ accepted/rejected/waitlisted
→ bila accepted: create users + role siswa
→ students.user_id diisi
→ player_status menjadi active saat siap operasional
```

Landing Registration adalah public unauthenticated channel, bukan role. Backend REST API tidak mengekspos public registration endpoint. Pembuatan data siswa dilakukan melalui alur Web Tenant/Filament dan tetap membuat row `students` dengan `user_id = NULL`, `registration_status = submitted`, dan `player_status = pending`.

Status pendaftaran dan lifecycle pemain dipisahkan:

- `registration_status`: `draft`, `submitted`, `under_review`, `accepted`, `rejected`, `waitlisted`.
- `player_status`: `pending`, `active`, `inactive`, `alumni`.

Dokumen pendaftaran menjadi dokumen umum Student melalui `student_documents` tanpa verification status per file.

Dashboard Admin Student dapat memiliki tab/filter:

- Review;
- Diterima;
- Ditolak;
- Aktif;
- Alumni.

## 7. Age Class, Squad, Membership, Assignment

### 7.1 Age Class

Entity final: `age_classes`, bukan `age_groups`.

Kelas umur merupakan label berdasarkan tahun:

```text
reference_year - birth_year → U8/U9/U10/...
```

Perubahan tidak mengikuti hari ulang tahun.

### 7.2 Squad / Team

- Setiap Squad wajib berada pada satu Age Class.
- Squad tidak berhubungan langsung dengan Training Period.
- Tidak ada capacity.
- Satu Age Class boleh mempunyai banyak Squad.

### 7.3 Student Membership

Student masuk Squad melalui `student_squad_memberships`.

- Satu Student maksimal satu active squad membership pada satu waktu.
- Membership lama tidak ditimpa; ditutup dan menjadi history.
- Source: `manual`, `promotion`, `transfer`.
- Membership dapat dikelola dari detail Student maupun detail Squad.

### 7.4 Coach Assignment

Coach menjadi Coach Team melalui `coach_squad_assignments`.

- assignment type: `head`, `assistant`;
- satu Team maksimal satu active Head Coach;
- Assistant boleh lebih dari satu;
- satu Coach boleh menangani beberapa Team.

## 8. Training Period & Promotion

### 8.1 Training Period

- custom date range;
- tidak boleh overlap;
- hanya satu periode aktif per tenant;
- memiliki `reference_year` untuk Age Class annual transition.

### 8.2 Promotion

Promotion calculation otomatis, eksekusi tetap dikonfirmasi Admin.

Flow:

```text
reference_year baru
→ hitung Age Class baru
→ baca active membership
→ baca squad_progression_rules
→ preview realtime
→ Admin dapat override Team tujuan
→ confirm
→ membership lama ended
→ membership baru active, source=promotion
```

Preview tidak membutuhkan tabel item. Hanya execution history disimpan pada `promotion_runs`.

Jika progression rule tidak tersedia, Admin wajib memilih Team tujuan atau Student dilewati dari eksekusi tersebut.

## 9. Schedule & Training Session

Sistem hanya memiliki **satu schedule engine** untuk:

- Squad reguler; atau
- Tournament Team.

Tidak ada `tournament_schedules` atau `tournament_training_sessions`.

`training_schedule_templates` adalah recurrence definition/template mingguan. Saat Session dibuat dari template, field actual disalin ke `training_sessions`. Perubahan template tidak retroaktif mengubah Session yang sudah ada; reschedule, perubahan Coach/lokasi, dan cancel dilakukan langsung pada `training_sessions`.

Saat template disimpan, sistem generate seluruh `training_sessions` sampai batas jadwal/periode, bukan hanya rolling 14 hari.

Session aktual adalah source of truth untuk:

- tanggal/jam aktual;
- Coach aktual;
- lokasi aktual;
- cancel/reschedule;
- attendance.

Tidak ada `schedule_exceptions`.

Cancel/reschedule/substitute Coach dilakukan langsung pada `training_sessions`.

Validasi conflict:

- Squad tidak boleh overlap;
- Coach tidak boleh overlap;
- lokasi belum perlu conflict validation.

`calendar_events` digunakan untuk libur, event SSB, kegiatan khusus, dan event yang dapat memengaruhi Training Session. Jika `affects_training=true`, service rule dapat memengaruhi atau membatalkan Session terkait.

## 10. Student Attendance QR

Flow final:

```text
Coach/Admin membuka Training Session
→ Coach sudah check-in bila actor Coach
→ Open Attendance
→ backend menghasilkan signed QR
→ QR berubah setiap 60 detik
→ Student scan QR dari PWA
→ server validasi token/session/roster
→ student_attendance_entries dibuat
```

QR bersifat stateless. Tidak ada tabel QR/token per menit.

Token secara konsep mengikat:

- tenant;
- training session;
- Squad/Tournament Team;
- time window 60 detik;
- server signature.

Status Student attendance:

- hadir;
- terlambat;
- izin;
- sakit;
- alpa.

Source cukup `qr` atau `manual`.

Unique: satu Student satu attendance per Training Session.

## 11. Employee & Coach Attendance

### Employee

Pegawai non-Coach melakukan check-in/check-out harian weekday ke satu titik lokasi tenant dengan GPS radius. GPS wajib pada check-in dan check-out; selfie mengikuti `attendance_settings.require_selfie` pada kedua action.

### Coach

Coach attendance terkait Training Session, bukan attendance harian. Coach check-in/check-out Session menggunakan GPS; selfie mengikuti `attendance_settings.require_selfie`.

Tidak ada face matching. Foto selfie disimpan pada object storage S3-compatible/Cloudflare; database hanya menyimpan path/key.

## 12. Leave / Izin

### Student Leave

Flow:

```text
Student submit
→ Coach review
   → reject: selesai
   → approve: status coach_approved + auto_approve_at = now + 10 menit
→ Admin review
   → approve
   → reject
   → bila tidak ada tindakan sampai 10 menit: auto approve
```

Reviewer Coach hanya dapat memproses Student yang berada dalam scope Team Coach.

### Employee Leave

```text
Employee submit
→ Admin/authorized Web actor approve/reject
```

Tidak ada auto approve untuk Employee.
Employee Leave menggunakan `employee_leave_requests`, tersedia pada menu PWA `Izin Saya` untuk Employee dan Coach, serta Web untuk Employee/authorized Web actor dengan permission terkait. Status final hanya `submitted`, `approved`, atau `rejected`; tidak ada cancel lifecycle.

## 13. Raport & Prestasi

### Raport

Tidak ada Assessment, score input, template, criteria, formula, atau kalkulasi nilai.

Raport sangat sederhana:

- Admin memilih Student;
- memilih Training Period;
- input `average_score`;
- upload PDF/file/image yang sudah disiapkan di luar sistem;
- Begitu berhasil dibuat, raport langsung tersedia untuk Student dan dapat di-download melalui PWA.

Hanya satu tabel: `player_reports`.

### Prestasi

Prestasi diinput manual. `achievement_types.name` adalah kategori prestasi, sedangkan `player_achievements.title` adalah judul prestasi aktual. Tidak ada relasi wajib ke Tournament.

## 14. Finance, Scholarship, Payment

### Finance

Harga dasar ditentukan dengan priority:

1. Student Fee Override;
2. Squad Billing Rule;
3. Age Class Billing Rule;
4. Bill Type Default.

Setelah harga dasar didapat, Scholarship diterapkan.

`finance_bills` menyimpan snapshot nominal dan diskon agar histori tidak berubah.
Billing period diidentifikasi oleh `finance_bills.period_key` yang nullable, misalnya `2026-08`, `2026-09`, atau `2027`. `training_period_id` bukan bagian dari Finance Bill karena Training Period adalah domain latihan.

### Scholarship

- `full`;
- `percentage`;
- `fixed`.

Scholarship dapat dibatasi ke Bill Type tertentu dan di-assign ke Student.

### Finance Payment

Finance mendukung payment attempt dan confirmed payment secara terpisah karena retry/provider/callback/reconciliation dapat terjadi.

Partial payment didukung oleh schema.

Finance payment tidak digunakan untuk Marketplace.

## 15. Tournament

Flow:

```text
Create Tournament
→ tentukan start_date/end_date sebagai periode Tournament
→ create Tournament Team
→ assign Student langsung ke Tournament Team
→ create training schedule Tournament Team memakai schedule engine yang sama
→ create Match
→ input result pada Match
```

Tidak ada Student accept/reject call-up.

Tidak ada `tournament_periods` dan `tournament_results` terpisah.

## 16. Health

### Injury

Coach/Admin dapat mencatat cedera. Student hanya read-only cedera miliknya.

### Health Partner & Referral

Mitra menggunakan tabel general `health_partners` dengan `facility_type`, misalnya `hospital` atau `clinic`.

Flow:

```text
List Student Cedera
→ Detail Injury
→ Rujuk
→ pilih Health Partner
→ update referral/treatment
```

## 17. Announcement & Notification

Announcement dan Notification mendukung input Bahasa Indonesia + Bahasa Inggris langsung pada row yang sama.

Tidak dibuat translation table.

Announcement target dapat berupa:

- all;
- role;
- age_class;
- squad;
- student;
- employee.

Notification selalu disimpan per `user_id`. Role hanya digunakan saat resolve recipients.

Push notification memakai `user_push_tokens` dan dapat dikirim berdasarkan kebutuhan role/domain event.

## 18. Marketplace Internal

Marketplace dibuat sesederhana mungkin.

Actor buyer: Student dan Coach.

Flow:

```text
lihat product + stock
→ cart di client/PWA
→ submit order
→ stock product langsung dikurangi dalam DB transaction
→ buyer mendapat order_number
→ buyer datang ke lokasi SSB dari Profil SSB
→ petugas cari order_number
→ lihat item order
→ pembayaran real-life: cash / transfer / qris
→ Admin atau authorized Web actor dengan permission `marketplace.order.complete` melakukan Complete dan input payment_method + sale_note
```

Buyer dapat cancel order miliknya sendiri selama `pending`. Cancel mengembalikan stock.

Admin **tidak dapat cancel order**.

Tidak ada:

- marketplace variants;
- cart tables;
- pickup location table;
- stock movement table;
- marketplace payment table;
- online payment gateway;
- public marketplace;
- guest order;
- shipping/delivery/courier.

## 19. Web Dashboard Final

Admin memiliki seluruh modul tenant. Coach mendapat baseline Web module dan dapat ditambah permission. Custom Role Web 100% mengikuti permission.

Daftar dan permission rinci terdapat pada `../02-contract/WEB_MODULE_PERMISSION_MATRIX.md`.

## 20. PWA Final

Satu aplikasi PWA.

- Student: fixed Student PWA.
- Coach: fixed Coach PWA.
- Custom Role: fixed Employee PWA.
- Admin: tidak perlu PWA.
- Guardian: tidak login.
- Superadmin: Web Platform.

Contract rinci terdapat pada `../02-contract/PWA_API_CONTRACT_BY_ROLE_AND_MENU.md`.

## 21. Non-Goals

- Akun Guardian/Parent.
- Assessment/skill scoring engine.
- Face recognition.
- Multi-location attendance pada fase ini.
- Marketplace online payment.
- Marketplace public/guest.
- Marketplace variants/stok per lokasi.
- Kurir/shipping/delivery.
- Student approval untuk Tournament assignment.
- Tournament bracket otomatis.
- Platform RBAC kompleks untuk Superadmin pada fase awal.

## 22. Definition of Aligned Implementation

Implementasi dianggap aligned apabila:

- database fresh migration berhasil dari kosong;
- seeder berhasil;
- tidak ada table/model/route/resource legacy yang bertentangan dengan PRD;
- Role/Permission sesuai matrix;
- PWA contract sesuai actor final;
- Admin Web merupakan superset seluruh modul tenant;
- Coach Web baseline tersedia;
- Custom Role terikat Employee;
- test utama lifecycle Student → Team → Schedule → Session → Attendance berhasil;
- contract test Finance/Tournament/Health/Marketplace/Notification berhasil.
