# Web Module & Permission Matrix — Liga Top Skor

**Snapshot:** 24 Oktober 2026. Katalog di bawah bersumber dari `database/seeders/PermissionCatalog.php`, bukan daftar aspirasi. Filament panel tenant memeriksa permission dan scope record.

## 1. Kanal dan aturan

Admin tenant mendapat seluruh permission katalog. Role pelatih mendapat `coachBaseline()` dan bisa mendapat tambahan; role custom memperoleh permission yang ditetapkan admin. User bisa mempunyai banyak role. Permission menentukan akses menu/aksi panel, tetapi tenant, ownership, penugasan tim, dan invariant domain tetap diperiksa. Siswa tidak memakai panel tenant. Panel Platform untuk `platform_users` terpisah.

Panel tenant mempunyai resource/page untuk Dashboard, Profil Akademi, User/Role, Employee/Coach/Student, Kelas Umur/Squad, Periode/Promosi, Jadwal/Sesi/Kalender, absensi, izin, raport/prestasi, turnamen, cedera, mitra kesehatan, finance, Marketplace, pengumuman, banner, dan notifikasi. Beberapa data anak seperti Guardian, dokumen, roster, varian/ukuran produk, dan payment attempt muncul dalam parent/relation manager, bukan menu mandiri. Resource rujukan cedera lama masih ada, tetapi tabel `injury_referrals` dihapus oleh migrasi baru dan tidak boleh dianggap modul aktif.

## 2. Permission katalog aktif

| Kelompok | Kode permission aktif |
|---|---|
| Dashboard | `dashboard.view` |
| Profil/pengaturan | `tenant.profile.view`, `tenant.profile.update`, `tenant.settings.view`, `tenant.settings.update`, `tenant.attendance_settings.view`, `tenant.attendance_settings.update` |
| User | `user.view`, `user.create`, `user.update`, `user.delete`, `user.activate`, `user.deactivate`, `user.reset_password`, `user.assign_role` |
| Role | `role.view`, `role.create`, `role.update`, `role.delete`, `role.assign_permission` |
| Employee | `employee.view`, `employee.create`, `employee.update`, `employee.activate`, `employee.deactivate` |
| Coach | `coach.view`, `coach.create`, `coach.update`, `coach.activate`, `coach.deactivate` |
| Student | `student.view`, `student.create`, `student.update`, `student.registration.review`, `student.registration.accept`, `student.registration.reject`, `student.activate`, `student.set_inactive`, `student.set_alumni`, `student.guardian.manage`, `student.document.manage` |
| Kelas umur | `age_class.view`, `age_class.create`, `age_class.update`, `age_class.delete` |
| Squad | `squad.view`, `squad.create`, `squad.update`, `squad.delete`, `squad.student.assign`, `squad.student.end_membership`, `squad.coach.assign`, `squad.coach.end_assignment`, `squad.progression.manage` |
| Periode dan promosi | `training_period.view`, `training_period.create`, `training_period.update`, `training_period.activate`, `training_period.deactivate`, `promotion.view`, `promotion.preview`, `promotion.override_destination`, `promotion.execute` |
| Jadwal, sesi, kalender | `schedule.view`, `schedule.create`, `schedule.update`, `schedule.delete`, `session.view`, `session.create`, `session.update`, `session.reschedule`, `session.change_coach`, `session.cancel`, `session.complete`, `session.attendance.open`, `session.attendance.view`, `session.attendance.close`, `calendar.view`, `calendar.create`, `calendar.update`, `calendar.delete` |
| Absensi | `student_attendance.view`, `student_attendance.create`, `student_attendance.update`, `student_attendance.override`, `employee_attendance.view`, `employee_attendance.override`, `coach_attendance.view`, `coach_attendance.override` |
| Izin | `student_leave.view`, `student_leave.review`, `student_leave.admin_approve`, `student_leave.admin_reject`, `employee_leave.view`, `employee_leave.create`, `employee_leave.approve`, `employee_leave.reject` |
| Raport/prestasi | `report.view`, `report.create`, `report.update`, `report.delete`, `achievement_type.view`, `achievement_type.manage`, `achievement.view`, `achievement.create`, `achievement.update`, `achievement.delete` |
| Turnamen | `tournament.view`, `tournament.create`, `tournament.update`, `tournament.delete`, `tournament.team.manage`, `tournament.roster.manage`, `tournament.match.view`, `tournament.match.manage` |
| Cedera/mitra/rujukan lama | `injury.view`, `injury.update`, `health_partner.view`, `health_partner.manage`, `referral.view`, `referral.create`, `referral.update`, `referral.complete` |
| Finance | `bill_type.view`, `bill_type.manage`, `billing_rule.view`, `billing_rule.manage`, `fee_override.view`, `fee_override.manage`, `finance_bill.view`, `finance_bill.create`, `finance_bill.update`, `finance_bill.cancel`, `scholarship.view`, `scholarship.manage`, `finance_payment.view`, `finance_payment.record`, `payment_method.view`, `payment_method.manage` |
| Marketplace | `marketplace.category.view`, `marketplace.category.manage`, `marketplace.product.view`, `marketplace.product.manage`, `marketplace.product.stock_update`, `marketplace.order.view`, `marketplace.order.complete`, `marketplace.qris.view`, `marketplace.qris.manage` |
| Konten/notifikasi | `announcement.view`, `announcement.create`, `announcement.update`, `announcement.delete`, `announcement.publish`, `home_banner.view`, `home_banner.create`, `home_banner.update`, `home_banner.delete`, `notification.view` |

`referral.*` masih berada di katalog meski tabel rujukan telah dihapus. Ini adalah ketidaksinkronan kode/skema yang tercatat, bukan janji bahwa aksi tersebut berfungsi.

## 3. Baseline role pelatih

Seeder memberikan tepat kode berikut melalui `PermissionCatalog::coachBaseline()`:

```text
dashboard.view age_class.view student.view squad.view schedule.view
session.view session.update session.complete session.attendance.open
session.attendance.view session.attendance.close training_period.view
calendar.view student_attendance.view student_attendance.create
student_attendance.update student_attendance.override student_leave.view
student_leave.review report.view achievement_type.view achievement.view
tournament.view tournament.match.view injury.view injury.update
```

Baseline pelatih tidak memuat `announcement.view`, `notification.view`, finance, Marketplace admin, atau user/role management. Admin dapat menambahkan permission role, namun scope Coach pada Student, Squad, Session, dan cedera tetap dibatasi assignment.

## 4. Kode yang sudah retired

`PermissionCatalog::retired()` memuat `role.duplicate`, `student.account.create`, `squad.student.transfer`, `session.attendance.override`, tiga kode `*.export` absensi, `injury.create`, `injury.close`, `finance_bill.generate`, `finance_payment.reconcile`, dan `home_banner.reorder`. Jangan memakai kode itu sebagai prasyarat UI baru. Fitur ekspor dapat tetap ada melalui route/controller dan permission aktif lain; daftar ini hanya status string permission.

## 5. Aksi yang perlu dibedakan

- Admin/aktor panel berizin menyelesaikan order lewat `marketplace.order.complete`; buyer membatalkan order pending miliknya lewat PWA. Tidak ada `marketplace.order.cancel` untuk panel.
- Review cedera siswa menggunakan `injury.update` pada panel/role, dengan status pending → approved/rejected. `injury.create` sudah retired.
- Pengaturan titik absensi berada di Profil Akademi, dalam domain `tenant.attendance_settings.*`.
- Baseline dan seluruh katalog dapat berubah saat seeder berubah; gunakan file seeder itu sebagai sumber mutakhir ketika mengedit otorisasi.

Lihat [Role & Channel Matrix](../00-product/ROLE_CHANNEL_MATRIX.md) dan [PWA Contract](PWA_API_CONTRACT_BY_ROLE_AND_MENU.md).
## 6. Hubungan permission dengan resource panel

| Area panel | Resource/Page aktual | Batas yang berlaku |
|---|---|---|
| Profil Akademi | `TenantResource` dan halaman pengaturan | `tenant.profile.*`, `tenant.settings.*`, `tenant.attendance_settings.*`; titik absensi ada di profil tenant. |
| Identitas | `UserResource`, `RoleResource`, `EmployeeResource`, `CoachResource`, `StudentResource` | Permission CRUD terkait ditambah batas tenant. Wali dan dokumen dikelola melalui Student. |
| Tim/latihan | `AgeClassResource`, `SquadResource`, `TrainingPeriodResource`, `PromotionRunResource`, `ScheduleResource`, `TrainingSessionResource`, `CalendarEventResource` | Coach melihat record sesuai assignment meski mempunyai permission baca; kalender memakai permission `calendar.*`. |
| Absensi/izin | `StudentAttendanceResource`, `EmployeeAttendanceResource`, `CoachAttendanceResource`, `StudentLeaveResource`, `EmployeeLeaveResource` | Override/review memakai kode khusus, terpisah dari izin melihat. |
| Penilaian/kegiatan | `PlayerReportResource`, `PlayerAchievementResource`, `AchievementTypeResource`, `TournamentResource`, `TournamentTeamResource`, `TournamentMatchResource` | Data terkait siswa/tim tetap tenant scoped. |
| Keuangan | `BillTypeResource`, `BillingRuleResource`, `StudentFeeOverrideResource`, `ScholarshipResource`, `FinanceBillResource`, `FinancePaymentAttemptResource`, `FinancePaymentResource`, `PaymentMethodResource` | Pembuatan attempt, konfirmasi pembayaran, dan tagihan adalah langkah berbeda. |
| Toko/konten | `MarketplaceCategoryResource`, `MarketplaceProductResource`, `MarketplaceOrderResource`, `MarketplaceQrisResource`, `AnnouncementResource`, `HomeBannerResource`, `NotificationResource` | Katalog/order panel memakai permission manajemen; pembelian milik user dilakukan lewat PWA. |

`InjuryResource` dan `HealthPartnerResource` masih mempunyai tabel pendukung. `InjuryReferralResource` masih ada di source dan `referral.*` masih ada di katalog, tetapi tabel `injury_referrals` dihapus oleh migrasi lanjutan. Menu/aksi rujukan tidak boleh dianggap operasional tanpa perbaikan skema/kode.

Permission katalog adalah daftar kode, bukan bukti setiap aksi mempunyai route REST. Untuk akses PWA, periksa [role dan kanal](../00-product/ROLE_CHANNEL_MATRIX.md) serta [route PWA](PWA_API_CONTRACT_BY_ROLE_AND_MENU.md).
