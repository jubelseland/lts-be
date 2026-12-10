# Handoff Modul Kalender — Libur dan Kegiatan SSB

**Snapshot implementasi:** 8 Oktober 2026. **Panel:** tenant Filament pada `/app/calendar-events`. **Stack terpasang:** Laravel 13.30.1, Filament 5.7.8, `guava/calendar` 3.2.2.

## 1. Tujuan dan data

Kalender tenant menampilkan `calendar_events` sebagai libur (`holiday`) atau kegiatan (`event`). Satu row mewakili rentang `start_date` sampai `end_date` inklusif, dengan `title`, `affects_training`, dan `notes`. Tidak ada relasi per Squad pada tabel ini. Tampilan Guava bersifat UI; aturan bisnis berada di `CalendarEventService` dan `EloquentCalendarEventRepository`.

## 2. Wiring aktual

| Lapisan | File dan fungsi |
|---|---|
| Resource | `app/Filament/App/Resources/CalendarEvents/CalendarEventResource.php`: permission, form, navigasi grup Latihan |
| Halaman | `Pages/ManageCalendarEvents.php`: hanya widget kalender; header create/table list tidak dirender |
| Widget | `Widgets/CalendarEventCalendarWidget.php`: query event tenant pada rentang tampilan, klik tanggal/drag untuk create, klik event untuk edit dan hapus |
| Model | `app/Models/CalendarEvent.php`: `Eventable` dan konversi rentang tanggal ke event visual |
| Service | `app/Services/CalendarEventService.php`: validasi tenant/permission, validasi rentang saat create (update divalidasi form), create/update, pembatalan sesi terjadwal dan notifikasi |
| Repository | `app/Repositories/Eloquent/EloquentCalendarEventRepository.php`: query rentang dan `blocksTraining()` |
| Generator | `app/Services/TrainingSessionGenerator.php` melalui `CalendarAvailabilityService`: melewati tanggal yang diblokir sebelum membuat sesi dari template |

Membuat event melalui widget menggunakan service. Hapus melalui action resource/widget menghapus row; menghapus event tidak otomatis mengembalikan sesi yang sebelumnya dibatalkan. Pengaturan ulang sesi dilakukan pada `training_sessions`.

## 3. Perilaku UI

- Klik satu tanggal membuka modal create untuk hari itu; default jenis Libur dan `affects_training=true`.
- Drag rentang membuat satu event; tanggal akhir seleksi UI bersifat eksklusif, sehingga widget mengurangi satu **hari kalender** untuk disimpan sebagai tanggal akhir inklusif.
- Klik event membuka edit; hapus berada di footer modal. Widget menampilkan bulan dengan locale `id` dan heading internal dimatikan.
- Permission `calendar.view`, `calendar.create`, `calendar.update`, `calendar.delete` mengendalikan akses halaman/aksi. Query event dibatasi tenant login.
- Model saat ini memetakan `end_date->startOfDay()` langsung ke akhir event all-day. Widget mengurangi satu hari saat memilih rentang. Karena API kalender memakai batas akhir eksklusif, tampilan hari terakhir perlu diperiksa bila perilaku visual berubah.

## 4. Efek ke sesi latihan

`CalendarEventService::create()` dan `update()` memanggil `cancelAffectedSessions()`. Sesi scheduled pada rentang dibatalkan bila jenis event `holiday` **atau** `affects_training=true`; notifikasi perubahan sesi dikirim. `blocksTraining()` juga memblokir hari Minggu dan tanggal yang ditutup event holiday/affects_training saat generator membuat sesi baru. Kalender tidak melakukan reschedule atau mengganti pelatih per slot; perubahan itu dikerjakan pada Session.

Perhatikan perbedaan penting: form membolehkan toggle `affects_training` pada holiday, tetapi service/repository tetap memperlakukan holiday sebagai penghalang latihan. Dengan demikian status jenis holiday sendiri sudah cukup untuk blokir.

## 5. Data dan pengujian terkait

Migrasi awal tabel berada di `database/migrations/2026_08_31_000400_create_tournament_schedule_tables.php`: UUID `id`, `tenant_id`, title/type, start/end, affects_training, notes, timestamps, indeks tenant/rentang. Pengujian yang tersedia: `tests/Feature/CalendarEventCalendarTest.php` dan `tests/Feature/CalendarEventServiceTest.php`. CSS panel mengimpor theme Guava dari `resources/css/filament/ssb/theme.css`; cadangan terjemahan ada di `lang/vendor/guava-calendar/id/translations.php`.

Tidak ada `schedule_exceptions` atau kalender per kelas/slot. Baca [PRD](../00-product/PRD_LIGA-TOP-SKOR.md), [ERD](../01-architecture/ERD_LIGA-TOP-SKOR.md), dan [Web Permission Matrix](../02-contract/WEB_MODULE_PERMISSION_MATRIX.md).
