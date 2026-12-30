# Upgrade Paket Langsung atau Dijadwalkan: Rencana Pengerjaan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Upgrade paket bisa langsung (bayar penuh, sisa hari hangus) atau dijadwalkan ke periode berikutnya, dari menu Paket SSB maupun dari Platform.

**Architecture:** `SubscriptionService::changePlan` menerima enum `PlanChangeTiming`. Upgrade dengan `Immediately` memakai jalur tagihan upgrade yang sudah ada; upgrade dengan `Scheduled` memakai jalur `next_plan_id` yang sekarang dipakai downgrade. Saat tagihan upgrade di-ACC, periode dihitung dari tanggal ACC tanpa hari bonus dan tanpa nilai sisa. Modal SSB dan form Platform mendapat Radio pilihan waktu.

**Tech Stack:** Laravel 12, Filament v5, Pest 3, PostgreSQL.

**Spec:** `docs/superpowers/specs/2026-12-30-subscription-upgrade-now-or-scheduled-design.md`

## Global Constraints

- Upgrade/downgrade ditentukan `SubscriptionPlan::isPricierThan` (harga per bulan), termasuk ganti siklus.
- Upgrade langsung: periode mulai tanggal ACC, berakhir `SubscriptionCalculator::periodEnd($start, $months)`. `bonus_days` = 0. `period_value` = harga paket saja.
- Sisa hari paket lama, sisa trial, dan hari gratis hangus.
- Downgrade selalu dijadwalkan; `Immediately` untuk non-upgrade diabaikan.
- Kolom `bonus_days` tetap ada, dan kwitansi lama tetap menampilkannya.
- Teks UI berbahasa Indonesia. Label pilihan persis: `Langsung ganti`, `Jadwalkan`.
- Jalankan `vendor/bin/pint --dirty --format agent` sebelum commit. Test dengan `php artisan test --compact <file>`.

## Review Focus

- Upgrade terjadwal lalu SSB memilih upgrade langsung ke paket lain: jadwal lama harus terhapus (sudah oleh `NO_SCHEDULED_CHANGE`). Test di Task 1.
- Upgrade terjadwal saat ada tagihan perpanjangan terbuka: tagihan itu harus diterbitkan ulang dengan harga paket baru. Test di Task 1.
- Bukti perpanjangan sedang diverifikasi: upgrade langsung tetap ditolak, tetapi upgrade terjadwal boleh. Test di Task 1 dan Task 2.
- Langganan sudah habis (terkunci): sisa hari 0, jadi peringatan "hangus" tidak muncul. Test di Task 1 (`remainingDays`) dan Task 2.
- Platform memilih downgrade dengan `Langsung ganti`: tetap dijadwalkan, dan tidak ada tagihan. Test di Task 3.

---

### Task 1: Waktu ganti paket di layanan dan penghapusan hari bonus

**Files:**
- Create: `app/Enums/PlanChangeTiming.php`
- Modify: `app/Services/SubscriptionService.php` (`changePlan`, hapus `upgradeBonusDays` dan `estimatedBonusDays`, tambah `remainingDays`)
- Modify: `app/Services/SubscriptionPaymentService.php:101-189` (`submitUpgrade`, `approve`)
- Modify: `app/Services/SubscriptionCalculator.php` (hapus `bonusDays`)
- Test: `tests/Feature/SubscriptionPlanChangeTest.php`, `tests/Feature/SubscriptionPaymentTest.php`, `tests/Unit/SubscriptionCalculatorTest.php`

**Interfaces:**
- Produces: `enum PlanChangeTiming: string { case Immediately = 'immediately'; case Scheduled = 'scheduled'; }` dengan `label(): string` (`Langsung ganti` / `Jadwalkan`).
- Produces: `SubscriptionService::changePlan(TenantSubscription $subscription, SubscriptionPlan $plan, int $months, User|PlatformUser $actor, PlanChangeTiming $timing = PlanChangeTiming::Immediately): ?SubscriptionInvoice`. Mengembalikan invoice hanya untuk upgrade + `Immediately`.
- Produces: `SubscriptionService::remainingDays(TenantSubscription $subscription): int`, yaitu hari dari hari ini sampai `active_until` (keduanya dihitung, via `SubscriptionCalculator::days`), 0 bila `active_until` null atau sudah lewat.

- [ ] **Step 1: Tulis ulang test hari bonus menjadi test "hangus", dan tambah test baru**

Di `SubscriptionPlanChangeTest.php` (jam test 2026-12-16), ganti test lama berikut (perilakunya diganti oleh spec):
- `grants bonus days ...` → `forfeits the unused days when an upgrade is approved`: setelah `approveInvoice`, plan = full, `bonus_days` = 0, `active_until` = `2027-01-15`, `period_starts_on` = `2026-12-16`, `period_value` = 300_000.
- `carries the remaining trial days into the new plan as bonus` → `forfeits the remaining trial days on upgrade`: `bonus_days` 0, `trial_ends_on` null, `active_until` `2027-01-15`.
- `shows the estimated bonus days before upgrading` → `counts the days an immediate upgrade forfeits`: `remainingDays(paidSubscription($this->basic))` = 15; langganan dengan `active_until` `2026-12-10` → 0.
- `keeps the whole value of a month paid during the trial` → `forfeits a month paid during the trial on upgrade`: upgrade 2026-12-15 → `bonus_days` 0, `active_until` `2027-01-14`.
- `carries the free days left before a paid period day for day` → `forfeits the free days before a paid period on upgrade`: pada 2026-12-08, `remainingDays` = 38; setelah approve `bonus_days` 0, `active_until` `2027-01-07`.

Test baru:
- `schedules an upgrade for the next bill when asked`: `paidSubscription($this->basic, ['active_until' => '2026-12-20'])`, terbitkan perpanjangan, `changePlan(..., $this->full, 1, $actor, PlanChangeTiming::Scheduled)` mengembalikan null; `plan_id` tetap basic, `next_plan_id` = full; tagihan terbuka satu-satunya bertipe `Renewal` dengan `plan_id` full dan `price_amount` 300_000; ada history `change_scheduled`.
- `starts a scheduled upgrade when its renewal is paid`: lanjutan kasus di atas, `approveInvoice` tagihan perpanjangan pada 2026-12-16 → `plan_id` masih basic; set waktu 2026-12-21, `applyDueChanges` → `plan_id` full, `active_until` `2027-01-20`, `next_plan_id` null.
- `drops a scheduled upgrade when upgrading right away`: jadwalkan upgrade ke full, lalu `changeTo` full `Immediately` → invoice `Upgrade` dan `next_plan_id` null.
- `schedules an upgrade while a proof waits for verification`: seperti test `refuses an upgrade while a proof waits...`, tetapi dengan `Scheduled` → tidak melempar, `next_plan_id` full.
- `ignores an immediate choice for a downgrade`: `changeTo(paidSubscription($this->full), $this->basic)` dengan `Immediately` → null, `next_plan_id` basic, tidak ada invoice `Upgrade`.

Di `SubscriptionPaymentTest.php` (jam 2026-12-16):
- `turns what is left of a paid period into bonus days on upgrade` → `starts an approved upgrade on the approval day without bonus days`: `bonus_days` 0, `active_until` `2027-01-15`, `period_starts_on` `2026-12-16`, `period_value` 300_000, history `upgraded` ada.
- `adds the remaining trial days on upgrade and ends the trial` → `ends the trial on upgrade without adding its days`: `bonus_days` 0, `active_until` `2027-01-15`, `trial_ends_on` null.

Di `tests/Unit/SubscriptionCalculatorTest.php`: hapus test `turns unused value into bonus days of the new plan, rounded up` karena metodenya dihapus (spec §4, disetujui user 2026-12-30).

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/SubscriptionPlanChangeTest.php tests/Feature/SubscriptionPaymentTest.php`
Expected: FAIL (`PlanChangeTiming` belum ada, `bonus_days` masih > 0, `remainingDays` belum ada).

- [ ] **Step 3: Implementasi**

- Buat enum `PlanChangeTiming` dengan `php artisan make:enum PlanChangeTiming --string --no-interaction` (atau tulis manual mengikuti enum di `app/Enums`).
- `changePlan`: cabang upgrade (`$plan->isPricierThan($locked->plan)`) hanya bila `$timing === PlanChangeTiming::Immediately`. Selain itu lewat jalur jadwal yang ada (`next_plan_id`, `record('change_scheduled')`, `reissueOpen`). Perbarui PHPDoc.
- `SubscriptionPaymentService::submitUpgrade`: panggil `changePlan` dengan `PlanChangeTiming::Immediately`.
- `SubscriptionPaymentService::approve`: untuk `$isUpgrade`, `$carried` = 0 dan tanpa hari bonus (`bonus_days` 0). Hapus pemanggilan `upgradeBonusDays`.
- Hapus `upgradeBonusDays`, `estimatedBonusDays`, dan `SubscriptionCalculator::bonusDays`. Pastikan dengan grep bahwa tidak ada pemakai tersisa selain `Subscription.php:409`, yang diganti di Task 2. Sementara itu, baris 409 dan 417 di halaman Paket dihapus di task ini supaya kode tetap jalan.
- Tambah `remainingDays`.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/SubscriptionPlanChangeTest.php tests/Feature/SubscriptionPaymentTest.php tests/Unit/SubscriptionCalculatorTest.php tests/Feature/SubscriptionInvoiceTest.php tests/Feature/SubscriptionServiceTest.php`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add app/Enums/PlanChangeTiming.php app/Services/SubscriptionService.php app/Services/SubscriptionPaymentService.php app/Services/SubscriptionCalculator.php app/Filament/App/Pages/Subscription.php tests/Feature/SubscriptionPlanChangeTest.php tests/Feature/SubscriptionPaymentTest.php tests/Unit/SubscriptionCalculatorTest.php
git commit -m "Let an upgrade start now or with the next period, and forfeit unused days when it starts now"
```

### Task 2: Pilihan di modal upgrade menu Paket SSB

**Files:**
- Modify: `app/Filament/App/Pages/Subscription.php:321-458` (`changePlanAction`, `upgradePayment`, `applyPlanChange`, `cancelScheduledChangeAction`)
- Test: `tests/Feature/SubscriptionScreensTest.php`

**Interfaces:**
- Consumes: `PlanChangeTiming`, `changePlan(..., PlanChangeTiming $timing)`, `SubscriptionService::remainingDays` dari Task 1.

- [ ] **Step 1: Tulis test yang gagal**

Di `SubscriptionScreensTest.php`, memakai helper `subscriptionQris()`, `billedSubscription()`, `subscriptionAdmin()`, dan `subscriptionPage()` yang sudah ada:
- `schedules an upgrade from the Paket page without a payment`: mount `changePlan` untuk paket lebih mahal (`cycles([1 => 900_000])`), `set('mountedActions.0.data.timing', 'scheduled')`, `callMountedAction()`, lalu `assertNotified('Upgrade dijadwalkan')`. Langganan punya `next_plan_id` = paket itu, tidak ada invoice `Upgrade`, dan tidak ada `SubscriptionPaymentProof`.
- `warns which days an immediate upgrade forfeits`: langganan aktif sampai `2027-01-30` (jam test file ini). Mount `changePlan` → `assertMountedActionModalSee('akan hangus saat pembayaran disetujui')` dan nama paket aktif.
- `does not warn about forfeited days when the subscription has lapsed`: `active_until` di masa lalu → `assertMountedActionModalDontSee('akan hangus')`.
- `pays an upgrade with the QRIS in one step` yang sudah ada harus tetap lulus tanpa diubah (pilihan awal `Langsung ganti`).

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/SubscriptionScreensTest.php`
Expected: FAIL pada tiga test baru.

- [ ] **Step 3: Implementasi**

- Untuk upgrade, schema modal berisi:
  - `Radio::make('timing')` dengan opsi dari `PlanChangeTiming` (label `Langsung ganti` / `Jadwalkan`), `default('immediately')`, `->live()`, dan deskripsi singkat per opsi.
  - Bila `immediately`: tampilan pembayaran yang sekarang (`filament.app.pages.subscription-payment` lewat `Filament\Schemas\Components\View`) dan `proofUpload()`. Upload hanya muncul bila tidak diblokir, dan wajib bila `timing` = `immediately`.
  - Bila `scheduled`: ringkasan `filament.app.pages.subscription-change` yang sekarang dipakai downgrade.
  - `modalContent` untuk upgrade menjadi null.
- Ringkasan pembayaran upgrade: hapus baris "Bonus sisa masa aktif". Bila `remainingDays > 0`, tambah peringatan:
  `Sisa {X} hari paket {paket aktif} (berlaku sampai {j F Y}) akan hangus saat pembayaran disetujui. Paket {paket baru} berlaku {N} bulan sejak disetujui.`
- Label tombol submit untuk upgrade membaca `data_get($this->mountedActions, '0.data.timing')`: `Kirim bukti pembayaran` atau `Jadwalkan`. Tombol hanya dinonaktifkan karena `upgradeBlockedReason()` bila `timing` = `immediately`.
- `action`: `timing` = `scheduled` → `applyPlanChange($plan, $months, 'Upgrade dijadwalkan', PlanChangeTiming::Scheduled)`. Selain itu jalur bukti yang sekarang.
- `applyPlanChange(SubscriptionPlan $plan, int $months, string $title, PlanChangeTiming $timing = PlanChangeTiming::Scheduled): void` meneruskan `$timing` ke `changePlan`. Downgrade dan `cancelScheduledChangeAction` memakai default.
- `modalDescription` upgrade: `Pilih kapan paket baru berlaku.`

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/SubscriptionScreensTest.php tests/Feature/SubscriptionPlanChangeTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/App/Pages/Subscription.php tests/Feature/SubscriptionScreensTest.php
git commit -m "Offer Langsung ganti or Jadwalkan when an SSB upgrades from the Paket page"
```

### Task 3: Pilihan di "Ganti paket" Platform dan dokumen

**Files:**
- Modify: `app/Filament/Platform/Resources/TenantSubscriptions/TenantSubscriptionResource.php:169-220` (`changePlanAction`, `planFields`)
- Modify: `docs/02-contract/PWA_SUBSCRIPTION_CONTRACT.md` bila menyebut hari bonus atau aturan upgrade
- Modify: `docs/superpowers/specs/2026-12-11-saas-subscription-design.md`: tambah satu baris rujukan ke spec 2026-12-30 di bagian upgrade
- Test: `tests/Feature/SubscriptionPlanChangeTest.php`

**Interfaces:**
- Consumes: `PlanChangeTiming`, `changePlan(..., PlanChangeTiming $timing)` dari Task 1.

- [ ] **Step 1: Tulis test yang gagal**

- `lets Platform schedule an upgrade for an SSB`: seperti `lets Platform change the plan of an SSB`, dengan data `'timing' => 'scheduled'` → tidak ada `SubscriptionInvoice` bertipe `Upgrade`, dan `next_plan_id` = full.
- `ignores Platform's immediate choice for a downgrade`: `paidSubscription($this->full)`, callAction dengan `plan_id` basic dan `'timing' => 'immediately'` → `assertHasNoActionErrors`, tidak ada invoice `Upgrade`, `next_plan_id` basic.
- `lets Platform change the plan of an SSB` yang sudah ada tetap lulus tanpa `timing` (default `immediately`).

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/SubscriptionPlanChangeTest.php --filter=Platform`
Expected: FAIL pada test jadwal upgrade (masih menerbitkan tagihan).

- [ ] **Step 3: Implementasi**

- Tambah `Radio::make('timing')` ke schema `changePlanAction` (bukan ke `planFields()` bila dipakai aksi "Beri paket"), dengan opsi `PlanChangeTiming`, `default('immediately')`, dan `visible` hanya bila paket terpilih lebih mahal per bulan dari paket aktif record (`Get` + `Tenant $record`). `plan_id` perlu `->live()`.
- Teruskan `PlanChangeTiming::from($data['timing'] ?? 'immediately')` ke `changePlan`.
- `modalDescription`: `Upgrade bisa langsung (tagihan diterbitkan; setelah dibayar, sisa hari paket lama hangus) atau dijadwalkan ke tagihan berikutnya. Turun paket selalu berlaku mulai tagihan berikutnya.`
- Notifikasi tetap: `Tagihan upgrade diterbitkan.` / `Perubahan paket dijadwalkan.`
- Perbarui dokumen yang disebut di atas.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact tests/Feature/SubscriptionPlanChangeTest.php tests/Feature/SubscriptionScreensTest.php tests/Feature/SubscriptionPaymentTest.php tests/Feature/SubscriptionInvoiceTest.php tests/Feature/SubscriptionPwaContractTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Platform/Resources/TenantSubscriptions/TenantSubscriptionResource.php docs tests/Feature/SubscriptionPlanChangeTest.php
git commit -m "Let Platform upgrade an SSB right away or with the next period"
```
