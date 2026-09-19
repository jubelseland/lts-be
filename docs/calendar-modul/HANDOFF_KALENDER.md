# Handoff: Modul Kalender (Libur & Kegiatan SSB)

> Scope: Tenant Web Filament panel `ssb` (`/app/calendar-events`)  
> Stack: Laravel 12 · Filament 5 · `guava/calendar` ^3 · Pest  
> Domain: SIMS-SSB — **bukan** port 1:1 dari Sekolah Yuk Schedule Exceptions  
> Tanggal handoff: 2026-09-04

---

## Verdict singkat

Modul Kalender SSB adalah **calendar-first admin UX** di atas domain yang sudah ada: `calendar_events`.

`guava/calendar` hanya **UI shell** (Filament wrapper untuk vkurko/calendar). Nilai bisnis SSB:

1. **Model** — `CalendarEvent` (libur / kegiatan, rentang tanggal, `affects_training`)
2. **Service** — `CalendarEventService` create/update + batalkan sesi latihan terkait
3. **Generator guard** — `blocksTraining()` mencegah generate session di hari yang diblok

**Tidak ada** `schedule_exceptions`, scope kelas/slot, atau `ScheduleResolverService` ala Sekolah Yuk. Cancel/reschedule slot individual tetap di `training_sessions` (lihat PRD/ERD).

---

## 1. Mapping dari blueprint Sekolah Yuk → SSB

| Blueprint (Sekolah Yuk) | Keputusan SSB |
|---|---|
| Tabel `schedule_exceptions` | **Tidak** — pakai `calendar_events` (ERD §9.3) |
| Tipe `cancelled / replaced / added` | `holiday` / `event` |
| Scope school / classroom / slot via null FK | **Tidak** — event tenant-wide; tidak ada FK squad/slot di schema |
| 1 row per hari + expand multi-day di write | **1 row rentang** `start_date`–`end_date` |
| `ScheduleResolverService` merge jadwal | **Tidak** — `affects_training` → cancel session + block generator |
| Tombol “Tambah …” di header | **Dihapus** — create via klik/drag kalender |
| Locale heading Guava default | Locale app `id`; heading widget = `false` + lang ID cadangan |

Referensi produk wajib:

- `docs/00-product/PRD_SIMS-SSB.md` (kalender & training)
- `docs/01-architecture/ERD_SIMS-SSB.md` §9.3 `calendar_events`
- `docs/02-contract/WEB_MODULE_PERMISSION_MATRIX.md` (`calendar.*`)

---

## 2. Stack & wiring

| Item | Detail |
|---|---|
| Package | `guava/calendar` `^3.0` (terpasang 3.2.x) |
| Compat | Filament 5 → plugin 3.x |
| Underlying JS | [vkurko/calendar](https://github.com/vkurko/calendar) |
| Assets | `php artisan filament:assets` (publish `public/js/guava/calendar`, `public/css/guava/calendar`) |
| Theme panel `ssb` | `resources/css/filament/ssb/theme.css` |

Theme wajib:

```css
@import '../../../../vendor/guava/calendar/resources/css/theme.css';
/* ... */
@source '../../../../vendor/guava/calendar/resources/**/*';
```

Locale app = `id`. Package Guava **tidak** ship lang `id` → default heading `__('guava-calendar::translations.heading')` akan tampil raw key. Mitigasi:

- Widget: `$heading = false` (judul halaman Filament sudah “Kalender”)
- Cadangan: `lang/vendor/guava-calendar/id/translations.php`

---

## 3. Layer arsitektur SSB

| Layer | Komponen | Tanggung jawab |
|---|---|---|
| UI plugin | `guava/calendar` | `CalendarWidget` month grid |
| Admin UX | `CalendarEventCalendarWidget` | Click/drag → create; click event → edit/delete |
| Filament Resource | `CalendarEventResource` + `ManageCalendarEvents` | Nav “Kalender”, form shared, **tanpa** header create & **tanpa** table list |
| Domain model | `calendar_events` | Libur/kegiatan + `affects_training` |
| Business write | `CalendarEventService` | AuthZ permission, validasi range, cancel sessions |
| Generator | `TrainingSessionGenerator` + `CalendarEventRepository::blocksTraining` | Skip slot generate jika ada event blocking |
| API list | `CalendarEventService::list` + repo `inRange` | PWA/API rentang tanggal (envelope existing) |
| AuthZ | Permission `calendar.view/create/update/delete` | Via `TenantResource` + service checks |

---

## 4. Domain model

### Schema `calendar_events` (ERD)

| Field | Type | Catatan |
|---|---|---|
| `id` | uuid PK | |
| `tenant_id` | uuid FK | Wajib scope tenant |
| `title` | varchar(150) | |
| `type` | varchar(50) | `holiday` \| `event` |
| `start_date` / `end_date` | date | Inclusive range, 1 record |
| `affects_training` | boolean | Default false di DB; holiday create default true di UX/service |
| `notes` | text nullable | |
| index | `(tenant_id, start_date, end_date)` | |

Constants model: `CalendarEvent::TYPE_HOLIDAY`, `TYPE_EVENT`.

Model implements `Guava\Calendar\Contracts\Eventable` → `toCalendarEvent()`:

- All-day event
- End **exclusive** di calendar UI (`end_date + 1 day`) — konvensi vkurko/FullCalendar
- Warna: merah `#dc2626` jika holiday atau `affects_training`; biru `#2563eb` untuk kegiatan biasa

---

## 5. Side effects (bukan resolver)

### Create / update (`CalendarEventService`)

1. Cek tenant + permission (`calendar.create` / `calendar.update`)
2. Validasi `start_date <= end_date`
3. `affects_training` default `true` jika type holiday dan field tidak dikirim
4. Persist via repository
5. Jika `affects_training`: `cancelScheduledInRange(...)` lalu notify change per session

### Generate session (`TrainingSessionGenerator`)

Sebelum create slot dari template:

```text
blocksTraining(tenant, date, squad) === true  →  skip create
```

`blocksTraining` = ada `calendar_events` tenant dengan `affects_training=true` yang menutupi `date`.

---

## 6. UX flow (calendar-first)

### Page

- Route: `/app/calendar-events`
- Nav: group **Latihan** · label **Kalender**
- **Tidak ada** header action “Tambah Event”
- Table list **disembunyikan** (`content()` kosong); hanya header widget kalender

### Klik tanggal

- Modal create, `start_date` = `end_date` = tanggal klik
- Default: jenis Libur, `affects_training` on

### Drag range

- `start_date` = start select
- `end_date` = end select **− 1 detik** (end select exclusive all-day)
- Satu record rentang (bukan N rows)

### Klik event

- Default action: edit
- Hapus tersedia di footer modal edit
- Tanggal di form tetap bisa diubah (date picker enabled)

### Permissions

| Ability | Permission |
|---|---|
| Lihat page/widget | `calendar.view` (admin role biasanya punya katalog penuh) |
| Create via click/drag | `calendar.create` |
| Edit | `calendar.update` |
| Delete | `calendar.delete` |

---

## 7. Fitur Guava: dipakai vs idle

| Fitur | Status |
|---|---|
| Date click → create | ✅ |
| Date range select → create | ✅ |
| Event click → edit | ✅ |
| Delete dari modal edit | ✅ |
| Multi-day visual bar | ✅ (1 record range + exclusive end mapping) |
| Locale JS kalender `id` | ✅ (`$locale = 'id'`) |
| Widget heading Guava | ❌ Off (`$heading = false`) |
| Drag & drop / resize event | ❌ Off |
| Resource views (coach/room) | ❌ Off |
| Context menu event | ❌ Off (klik langsung edit) |
| Scope kelas/slot / replaced schedule | ❌ Di luar domain SSB |

---

## 8. File kunci

```
app/Filament/App/Resources/CalendarEvents/
  CalendarEventResource.php
  Pages/ManageCalendarEvents.php
  Widgets/CalendarEventCalendarWidget.php

app/Models/CalendarEvent.php
app/Services/CalendarEventService.php
app/Repositories/Contracts/CalendarEventRepositoryInterface.php
app/Repositories/Eloquent/EloquentCalendarEventRepository.php
app/Services/TrainingSessionGenerator.php          # blocksTraining consumer

database/migrations/2026_08_31_000400_create_tournament_schedule_tables.php  # create calendar_events
database/factories/CalendarEventFactory.php

lang/vendor/guava-calendar/id/translations.php
resources/css/filament/ssb/theme.css

tests/Feature/CalendarEventCalendarTest.php
tests/Feature/CalendarEventServiceTest.php

composer.json → "guava/calendar": "^3.0"
```

---

## 9. Checklist install / port ulang

1. `composer require guava/calendar:^3.0`
2. `php artisan filament:assets`
3. Import CSS + `@source` di theme panel `ssb`
4. Pastikan model `Eventable` + mapping all-day exclusive end
5. Widget: `dateClick` / `dateSelect` / `eventClick`; create/update lewat **service** (jangan bypass cancel sessions)
6. List page: header widget only; kosongkan header create + table content
7. Locale `id`: set `$heading = false` dan/atau publish `lang/vendor/guava-calendar/id`
8. Tests: page calendar-first, mapping exclusive end, service cancel vs non-blocking

---

## 10. Tests

| File | Isi |
|---|---|
| `CalendarEventCalendarTest` | Page OK + Livewire widget; mapping exclusive end; theme import Guava |
| `CalendarEventServiceTest` | Holiday blocking membatalkan session; event non-blocking tidak mengubah session |

Catatan lingkungan: `phpunit.xml` default sqlite, sementara migration constraint canonical bersifat Postgres. Jalankan feature calendar terhadap Postgres testing DB bila sqlite gagal di constraint migration.

Contoh:

```bash
DB_CONNECTION=pgsql DB_DATABASE=ssb_testing \
  php artisan test --compact \
  tests/Feature/CalendarEventCalendarTest.php \
  tests/Feature/CalendarEventServiceTest.php
```

---

## 11. Gaps / next (opsional)

| Severity | Item | Catatan |
|---|---|---|
| Med | Tombol UI kalender masih “today” (EN dari JS) | Locale Intl sudah `id` untuk header hari; label tombol native plugin |
| Med | Tidak ada soft-delete / audit trail event | Ikuti pola resource lain bila dibutuhkan |
| Low | Table Filament masih ada di Resource tapi tidak dirender | Sengaja; jangan aktifkan ulang tanpa keputusan UX |
| Low | Tidak ada notifikasi khusus “libur baru” terpisah | Hanya notify cancel session existing |
| Out of scope | Scope per squad / ganti pelatih via kalender | Lakukan di Training Session / template, bukan calendar_events |

---

## 12. Sticky note

> Pakai **`guava/calendar` v3** di Filament 5 sebagai UI. Domain SSB = **`calendar_events`** dengan tipe holiday/event + `affects_training`. Multi-hari = **satu row range**. Create dari klik/drag saja (tanpa tombol Tambah). Business value = **cancel + block generate** training sessions, bukan schedule resolver ala sekolah. Locale `id` → jangan biarkan heading default Guava menampilkan raw translation key.
