# Rencana Implementasi: Langganan SaaS SSB

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** SSB berlangganan paket bulanan atau tahunan, dengan trial, pembayaran QRIS berbukti, penguncian, pembatasan modul, dan upgrade mandiri.

**Architecture:** Aturan bisnis ada di `app/Services/Subscription*`; Filament, API, dan route hanya memanggilnya. Status terkunci dan hak modul dihitung langsung dari data lewat satu kelas, `SubscriptionAccess`. Semua fitur mati bila `DeploymentModePolicy::subscriptionBillingEnabled()` bernilai salah.

**Tech Stack:** Laravel 12, Filament 5, Livewire 4, Pest 3, PostgreSQL (test memakai SQLite).

**Spec:** `docs/superpowers/specs/2026-12-11-saas-subscription-design.md`

## Global Constraints

- Fitur hanya aktif di mode `DeploymentMode::SaaSMultiTenant`.
- Nominal disimpan sebagai bilangan bulat rupiah. Persentase dalam basis poin.
- Tanggal langganan adalah tanggal kalender `Asia/Jakarta` (`TenantTimezone::DEFAULT`), karena `app.timezone` bernilai UTC. `active_until` termasuk hari terakhir yang masih aktif.
- Bulanan: `month_count` 1 sampai 11. Tahunan: 12 bulan.
- Hari pengingat awal 7, masa tenggang awal 0. Keduanya diatur di Platform.
- Penanggung MDR awal: Platform (`payer_share_basis_points = 0`).
- Tanpa dependensi baru. BTN VA tidak disentuh.
- Rencana ini hanya backend: dashboard dan API, untuk semua fase. Kontrak API untuk tim FE ditulis terakhir (Task 16) berdasarkan kode yang sudah jadi.
- Teks antarmuka berbahasa Indonesia.
- Ikuti `CLAUDE.md`: buat file dengan `php artisan make:* --no-interaction`, setiap model baru punya factory, jalankan `vendor/bin/pint --dirty --format agent`, dan cari dokumentasi dengan `search-docs` sebelum memakai API Filament.
- Working tree sudah berisi perubahan lain yang belum di-commit. Commit hanya bila pengguna mengizinkan, dan hanya `git add` file milik task. Jangan menimpa perubahan di `PlatformPanelProvider.php`, `PlatformQrisResource.php`, dan `PaymentFeeConfiguration.php`.

## Review Focus

1. Tanggal akhir bulan: mulai 31 Januari selama 1 bulan harus berakhir 27 Februari, bukan melompat ke Maret (Task 3).
2. Tombol setujui ditekan dua kali atau oleh dua admin: masa aktif hanya bertambah sekali (Task 6).
3. Invoice dibatalkan karena upgrade, sementara SSB masih membuka halaman lama dan mengunggah bukti ke invoice itu: ditolak (Task 6).
4. SSB tanpa baris langganan, atau mode Dedicated dengan data langganan tersisa: tidak terkunci dan semua modul terbuka (Task 8).
5. Resource atau halaman SSB yang baru dibuat tetapi tidak dipetakan ke modul: test gagal, bukan diam-diam terbuka (Task 12).

## Setup test bersama

Task 1 menambah helper ini di `tests/Pest.php`, dipakai semua task:

```php
function enableSubscriptionBilling(): void
{
    App\Models\PlatformSetting::query()->whereKey(1)->update([
        'deployment_mode' => App\Enums\DeploymentMode::SaaSMultiTenant->value,
    ]);
}
```

---

# Fase 1: Paket, QRIS, trial, dan pendaftaran

Hasil: Platform mengelola paket, dan SSB baru punya langganan trial sesuai paket yang dipilih.

### Task 1: Paket langganan dan menu Platform

**Files:**
- Create: `app/Enums/SubscriptionFeature.php`, `app/Enums/BillingCycle.php`, `app/Models/SubscriptionPlan.php`, factory, migration `create_subscription_plans_table`, `app/Filament/Platform/Resources/SubscriptionPlans/`
- Modify: `app/Providers/Filament/PlatformPanelProvider.php` (grup `Langganan SaaS`), `tests/Pest.php`
- Test: `tests/Feature/SubscriptionPlanTest.php`

**Interfaces — Produces:**
- `SubscriptionFeature: string` (HasLabel): `students`, `personnel`, `training`, `student_billing`, `competition`, `announcement`, `personnel_attendance`, `achievement`, `advanced_finance`, `public_content`, `marketplace`, `tournament`, `health`
- `BillingCycle: string` (HasLabel): `monthly`, `yearly`; `months(int $monthCount = 1): int`
- `SubscriptionPlan` kolom: `name`, `description`, `monthly_price`, `yearly_price`, `trial_days`, `features` (array), `is_active`, `is_public`, `sort_order`
- `SubscriptionPlan::price(BillingCycle $cycle, int $monthCount = 1): int`, `SubscriptionPlan::hasFeature(SubscriptionFeature $feature): bool`

Migration mengisi tiga paket Basic, Medium, Full dengan modul sesuai tabel spec bagian 4, harga 0, `is_active = true`, `is_public = false`.

- [ ] **Step 1: Tulis test**

```php
it('seeds the three default plans, hidden until priced', function (): void {
    $plans = SubscriptionPlan::query()->orderBy('sort_order')->get();

    expect($plans->pluck('name')->all())->toBe(['Basic', 'Medium', 'Full'])
        ->and($plans->pluck('is_public')->unique()->all())->toBe([false])
        ->and($plans[0]->features)->toHaveCount(6)
        ->and($plans[1]->features)->toHaveCount(10)
        ->and($plans[2]->features)->toHaveCount(13);
});

it('prices monthly by month count and yearly flat', function (): void {
    $plan = SubscriptionPlan::factory()->make(['monthly_price' => 100_000, 'yearly_price' => 1_000_000]);

    expect($plan->price(BillingCycle::Monthly, 3))->toBe(300_000)
        ->and($plan->price(BillingCycle::Yearly, 3))->toBe(1_000_000);
});

it('rejects a month count outside 1 to 11', function (int $count): void {
    SubscriptionPlan::factory()->make()->price(BillingCycle::Monthly, $count);
})->with([0, 12])->throws(ValidationException::class);
```

Tambah test Livewire: resource tersembunyi (`canViewAny()` salah) di mode Dedicated; paket `is_public` dengan harga 0 ditolak dengan error di `monthly_price` dan `yearly_price`; checklist `features` tersimpan.

- [ ] **Step 2: Jalankan, pastikan gagal** — `php artisan test --compact tests/Feature/SubscriptionPlanTest.php`
- [ ] **Step 3: Implementasi.** Resource memakai `CheckboxList` untuk `features`. `canViewAny()` = `parent::canViewAny() && app(DeploymentModePolicy::class)->subscriptionBillingEnabled()`; semua resource dan halaman Platform di rencana ini memakai aturan yang sama. Hapus paket yang sudah dipakai ditolak (nonaktifkan saja).
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: add subscription plans`

### Task 2: QRIS per kegunaan

**Files:**
- Create: `app/Enums/PlatformQrisUsage.php`, migration `add_usages_to_platform_qris_table`
- Modify: `app/Models/PlatformQris.php`, `app/Filament/Platform/Resources/PlatformQris/PlatformQrisResource.php`, `app/Services/StudentBillQrisPaymentService.php:84`, `app/Http/Controllers/Api/V1/Concerns/StudentPwaEndpoints.php:704`, factory
- Test: `tests/Feature/PlatformQrisUsageTest.php`

**Interfaces — Produces:**
- `PlatformQrisUsage: string` (HasLabel): `student_bill`, `subscription`
- `PlatformQris::activeFor(PlatformQrisUsage $usage): ?self` menggantikan `active()`

- [ ] **Step 1: Tulis test**

```php
it('keeps one active QRIS per usage', function (): void {
    $both = PlatformQris::factory()->create(['usages' => ['student_bill', 'subscription']]);
    $billing = PlatformQris::factory()->create(['usages' => ['subscription']]);

    expect(PlatformQris::activeFor(PlatformQrisUsage::Subscription)->is($billing))->toBeTrue()
        ->and(PlatformQris::activeFor(PlatformQrisUsage::StudentBill)->is($both))->toBeTrue()
        ->and($both->refresh()->usages)->toBe(['student_bill']);
});

it('keeps the subscription QRIS available when the QRIS method is switched off for SSBs', function (): void {
    PlatformQris::factory()->create(['usages' => ['student_bill', 'subscription']]);
    PlatformPaymentMethod::query()->where('code', 'qris')->update(['is_active' => false]);

    expect(PlatformQris::activeFor(PlatformQrisUsage::StudentBill))->toBeNull()
        ->and(PlatformQris::activeFor(PlatformQrisUsage::Subscription))->not->toBeNull();
});
```

Sesuaikan nama kolom status di `PlatformPaymentMethod` dengan modelnya. Tambah test Livewire: QRIS kedua bisa dibuat.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** Kolom `usages` JSON, data lama diisi `["student_bill"]`. Saat menyimpan, kegunaan yang sama dicabut dari QRIS lain; `is_active` = `usages` tidak kosong. Hapus `canCreate()` yang membatasi satu record, ganti label menu menjadi `QRIS Platform`, factory default `usages => ['student_bill']`.
- [ ] **Step 4: Jalankan** test baru dan `tests/Feature/StudentBillQrisPaymentTest.php`, semua lulus
- [ ] **Step 5: Commit** — `feat: allow one platform QRIS per usage`

### Task 3: Langganan SSB dan perhitungan periode

**Files:**
- Create: `app/Models/TenantSubscription.php`, `app/Models/SubscriptionHistory.php`, factory, migration `create_tenant_subscriptions_table`, `app/Services/SubscriptionCalculator.php`, `app/Services/SubscriptionService.php`
- Modify: `app/Models/Tenant.php` (relasi `subscription(): HasOne`)
- Test: `tests/Unit/SubscriptionCalculatorTest.php`, `tests/Feature/SubscriptionServiceTest.php`

**Interfaces — Produces:**
- `tenant_subscriptions`: `tenant_id` unik, `plan_id`, `billing_cycle`, `month_count`, `period_starts_on?`, `active_until?`, `period_value`, `trial_ends_on?`, `next_plan_id?`, `next_billing_cycle?`, `next_month_count?`
- `subscription_histories`: `tenant_subscription_id`, `actor_type?`, `actor_id?`, `action`, `before?`, `after`, `created_at`
- Relasi `TenantSubscription`: `tenant()`, `plan()`, `nextPlan()`, semuanya `BelongsTo`
- `SubscriptionCalculator::periodEnd(CarbonImmutable $start, BillingCycle $cycle, int $monthCount): CarbonImmutable`
- `SubscriptionCalculator::unusedValue(int $periodValue, int $periodDays, int $remainingDays): int` (pembulatan ke bawah)
- `SubscriptionCalculator::bonusDays(int $periodValue, int $periodDays, int $remainingDays, int $newPrice, int $newPeriodDays): int`
- `SubscriptionService::start(Tenant $tenant, SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount = 1): TenantSubscription` — trial bila `trial_days > 0`, selain itu `active_until` null
- `SubscriptionService::assign(Tenant $tenant, SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount, ?CarbonImmutable $activeUntil, PlatformUser $actor): TenantSubscription`
- `SubscriptionService::extend(TenantSubscription $subscription, CarbonImmutable $activeUntil, PlatformUser $actor): TenantSubscription`
- `SubscriptionService::today(): CarbonImmutable`

Bonus hari dibulatkan ke atas:

```php
return $newPrice === 0 ? 0 : intdiv(
    $periodValue * $remainingDays * $newPeriodDays + $periodDays * $newPrice - 1,
    $periodDays * $newPrice,
);
```

- [ ] **Step 1: Tulis test**

```php
it('ends a period the day before the same date next month without overflowing', function (string $start, BillingCycle $cycle, int $count, string $end): void {
    expect((new SubscriptionCalculator)->periodEnd(CarbonImmutable::parse($start), $cycle, $count)->toDateString())->toBe($end);
})->with([
    ['2026-12-11', BillingCycle::Monthly, 1, '2027-01-10'],
    ['2027-01-31', BillingCycle::Monthly, 1, '2027-02-27'],
    ['2026-12-11', BillingCycle::Yearly, 1, '2027-12-10'],
]);

it('turns unused value into bonus days', function (): void {
    $calculator = new SubscriptionCalculator;

    expect($calculator->bonusDays(100_000, 30, 15, 300_000, 30))->toBe(5)
        ->and($calculator->bonusDays(100_000, 30, 1, 300_000, 30))->toBe(1)
        ->and($calculator->bonusDays(0, 30, 15, 300_000, 30))->toBe(0);
});

it('starts a trial counted from today in Jakarta', function (): void {
    CarbonImmutable::setTestNow('2026-12-10 18:00:00'); // 11 Des 01:00 WIB
    $plan = SubscriptionPlan::factory()->create(['trial_days' => 14]);

    $subscription = app(SubscriptionService::class)->start(Tenant::factory()->create(), $plan, BillingCycle::Monthly);

    expect($subscription->active_until->toDateString())->toBe('2026-12-24')
        ->and($subscription->trial_ends_on->toDateString())->toBe('2026-12-24')
        ->and($subscription->period_value)->toBe(0);
});
```

Tambah test: `trial_days = 0` menghasilkan `active_until` null; `start` kedua untuk SSB yang sama melempar `ValidationException`; `assign` dan `extend` menulis `subscription_histories`.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** `periodEnd` = `addMonthsNoOverflow($cycle->months($monthCount))->subDay()`.
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: add tenant subscriptions with trial`

### Task 4: Pilih paket di pendaftaran dan di Platform

**Files:**
- Create: migration `add_subscription_choice_to_tenant_applications_table`, `app/Filament/Platform/Resources/TenantSubscriptions/`
- Modify: `app/Models/TenantApplication.php`, `app/Http/Requests/StoreTenantApplicationRequest.php`, `app/Http/Controllers/PublicTenantApplicationController.php`, `resources/views/tenant-application.blade.php`, `app/Actions/TenantApplications/ProvisionTenantAccount.php`, infolist pengajuan di panel LTS
- Test: `tests/Feature/SubscriptionSignupTest.php`

**Interfaces — Consumes:** `SubscriptionPlan::price`, `SubscriptionService::start|assign|extend`.
**Produces:** kolom `tenant_applications.subscription_plan_id`, `billing_cycle`, `month_count` (semuanya nullable).

- [ ] **Step 1: Tulis test** (pakai helper di `TenantApplicationTest.php`; pindahkan ke `tests/Pest.php` bila perlu dipakai bersama)

```php
it('creates the trial subscription when LTS approves the application', function (): void {
    enableSubscriptionBilling();
    Notification::fake();
    $plan = SubscriptionPlan::factory()->create(['trial_days' => 14, 'is_public' => true]);
    $application = makeTenantApplication(['subscription_plan_id' => $plan->id, 'billing_cycle' => 'monthly', 'month_count' => 3]);

    app(ReviewTenantApplication::class)->review($application, tenantApplicationSuperAdmin(), TenantApplication::STATUS_APPROVED);

    $subscription = $application->refresh()->tenant->subscription;
    expect($subscription->plan_id)->toBe($plan->id)->and($subscription->month_count)->toBe(3);
});
```

Tambah test: mode SaaS mewajibkan `subscription_plan_id` dan menolak paket yang tidak publik; `month_count` 12 ditolak untuk bulanan; mode Dedicated, atau tanpa paket publik, bagian "Pilih paket" tidak tampil dan formulir tetap bisa dikirim; Platform bisa memberi paket ke SSB lama.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** Bagian "04 Pilih paket" diletakkan setelah Lokasi; kotak persetujuan dipindah ke bawahnya. Resource "Langganan SSB" menampilkan semua SSB (yang belum punya paket tertulis "Belum diberi paket") dengan aksi `Beri paket` dan `Perpanjang`.
- [ ] **Step 4: Jalankan** test baru dan `TenantApplicationTest.php`, lulus
- [ ] **Step 5: Commit** — `feat: choose a plan at SSB signup`

---

# Fase 2: Invoice, pembayaran, dan verifikasi

Hasil: SSB bisa membayar dan Platform bisa memverifikasi. Belum ada yang terkunci.

### Task 5: Konfigurasi MDR langganan dan penerbitan invoice

**Files:**
- Create: `app/Enums/SubscriptionInvoiceType.php`, `app/Enums/SubscriptionInvoiceStatus.php`, `app/Models/SubscriptionInvoice.php`, factory, migration `create_subscription_invoices_table`, migration `add_subscription_fee_purpose_and_settings`, `app/Services/SubscriptionInvoiceService.php`
- Modify: `app/Enums/PaymentFeePurpose.php`, `app/Filament/Platform/Pages/PaymentFeeConfiguration.php` (tab Langganan), `app/Models/PlatformSetting.php`, `tests/Feature/PlatformPaymentFeePolicyTest.php:36-48`
- Test: `tests/Feature/SubscriptionInvoiceTest.php`

**Interfaces — Produces:**
- `PaymentFeePurpose::Subscription = 'subscription'` (pembayar `SSB`, penerima `Platform`, tanpa override per SSB, contoh 300_000)
- `platform_settings.subscription_reminder_days` (default 7), `subscription_grace_days` (default 0)
- `SubscriptionInvoiceType`: `renewal`, `upgrade`. `SubscriptionInvoiceStatus`: `open`, `pending_verification`, `paid`, `cancelled`
- `subscription_invoices`: `number` unik, `tenant_id`, `subscription_id`, `plan_id`, `type`, `status`, `plan_name`, `plan_features`, `billing_cycle`, `month_count`, `price_amount`, `mdr_basis_points`, `payer_share_basis_points`, `payer_fee_amount`, `total_amount`, `due_on`, `period_starts_on?`, `period_ends_on?`, `bonus_days`, `paid_at?`, `cancelled_at?`
- `SubscriptionInvoiceService::issueRenewal(TenantSubscription $subscription): SubscriptionInvoice` — idempoten, memakai `next_plan_id` bila ada
- `SubscriptionInvoiceService::issueRenewalIfDue(TenantSubscription $subscription): ?SubscriptionInvoice`

Migration harus mengganti check constraint PostgreSQL `payment_fee_policies_purpose_check` supaya menerima `subscription`, lalu menyisipkan kebijakan global dengan `payer_share_basis_points = 0`. Index unik parsial: satu invoice `open`/`pending_verification` per `tenant_id`.

- [ ] **Step 1: Tulis test**

```php
it('adds the payer share of MDR on top of the plan price', function (int $share, int $total): void {
    PaymentFeePolicy::query()->where('purpose', 'subscription')->update(['payer_share_basis_points' => $share]);
    $subscription = TenantSubscription::factory()->for(
        SubscriptionPlan::factory()->create(['monthly_price' => 300_000]), 'plan'
    )->create();

    $invoice = app(SubscriptionInvoiceService::class)->issueRenewal($subscription);

    expect($invoice->price_amount)->toBe(300_000)->and($invoice->total_amount)->toBe($total);
})->with([[0, 300_000], [10_000, 302_115]]);

it('issues the invoice only inside the reminder window and only once', function (): void {
    CarbonImmutable::setTestNow('2026-12-11 03:00:00');
    $subscription = TenantSubscription::factory()->create(['active_until' => '2026-12-19']);
    $service = app(SubscriptionInvoiceService::class);

    expect($service->issueRenewalIfDue($subscription))->toBeNull();

    CarbonImmutable::setTestNow('2026-12-12 03:00:00');
    $first = $service->issueRenewalIfDue($subscription);

    expect($first)->not->toBeNull()
        ->and($service->issueRenewalIfDue($subscription)->is($first))->toBeTrue()
        ->and($first->due_on->toDateString())->toBe('2026-12-19');
});
```

Tambah test: `active_until` null langsung menerbitkan invoice dengan `due_on` hari ini; mengubah harga paket tidak mengubah invoice lama; `next_plan_id` dipakai invoice perpanjangan. Perbarui test lama menjadi 3 kebijakan, dengan `payer_share_basis_points` 0 untuk `subscription`.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi** memakai `PaymentFeePolicyResolver` dan `PaymentFeeCalculator`. Format nomor: `INV-SUB-{Ym}-{6 karakter acak}`. `SubscriptionService::start` dan `assign` memanggil `issueRenewalIfDue`. Modal `Beri paket` memperingatkan bahwa tanpa tanggal masa aktif, SSB akan terkunci sampai invoice dibayar (berlaku setelah Fase 3).
- [ ] **Step 4: Jalankan** test baru dan `PlatformPaymentFeePolicyTest.php`, lulus
- [ ] **Step 5: Commit** — `feat: issue subscription invoices`

### Task 6: Bukti bayar dan verifikasi

**Files:**
- Create: `app/Models/SubscriptionPaymentProof.php`, factory, migration `create_subscription_payment_proofs_table`, `app/Services/SubscriptionPaymentService.php`
- Test: `tests/Feature/SubscriptionPaymentTest.php`

**Interfaces — Produces:**
- `subscription_payment_proofs`: `invoice_id`, `tenant_id`, `platform_qris_id?`, `proof_path`, `proof_original_name`, `proof_mime_type`, `proof_file_size`, `status` (`pending`/`approved`/`rejected`), `rejection_reason?`, `submitted_by_user_id?`, `reviewed_by_platform_user_id?`, `reviewed_at?`
- `SubscriptionPaymentService::submit(User $user, SubscriptionInvoice $invoice, UploadedFile $file): SubscriptionPaymentProof`
- `SubscriptionPaymentService::approve(SubscriptionPaymentProof $proof, PlatformUser $actor): void`
- `SubscriptionPaymentService::reject(SubscriptionPaymentProof $proof, PlatformUser $actor, string $reason): void`

Aturan `approve`, dalam satu transaksi dengan `lockForUpdate` pada bukti, invoice, dan langganan:

```
hariIni   = tanggal Jakarta
sisaHari  = active_until >= hariIni ? (active_until - hariIni) + 1 : 0
totalHari = (active_until - period_starts_on) + 1
terbawa   = sisaHari > 0 ? unusedValue(period_value, totalHari, sisaHari) : 0

perpanjangan:
    terkunci = active_until null, atau hariIni melewati active_until + tenggang
               tanpa bukti yang dikirim sebelum batas itu
    mulai    = terkunci ? hariIni : active_until + 1
    akhir    = periodEnd(mulai, siklus, jumlahBulan)
    bonus    = 0

upgrade:
    mulai = hariIni
    akhir = periodEnd(mulai, siklus, jumlahBulan)
    bonus = sedang trial ? sisaHari
          : bonusDays(period_value, totalHari, sisaHari, price_amount, hari(mulai..akhir))
    akhir = akhir + bonus

langganan: period_starts_on = min(mulai, hariIni), active_until = akhir,
           period_value = price_amount + terbawa, trial_ends_on = null,
           plan/siklus/bulan = milik invoice, next_* = null
```

- [ ] **Step 1: Tulis test**

```php
it('extends from the old end when a renewal is paid before expiry', function (): void {
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');
    $subscription = TenantSubscription::factory()->create([
        'period_starts_on' => '2026-12-01', 'active_until' => '2026-12-30', 'period_value' => 100_000,
    ]);
    $proof = SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 100_000)->create();

    app(SubscriptionPaymentService::class)->approve($proof, PlatformUser::factory()->create());

    expect($subscription->refresh()->active_until->toDateString())->toBe('2027-01-30')
        ->and($subscription->period_value)->toBe(150_000);
});

it('applies a plan change only once when approved twice', function (): void {
    $proof = SubscriptionPaymentProof::factory()->create();
    $actor = PlatformUser::factory()->create();
    app(SubscriptionPaymentService::class)->approve($proof, $actor);
    $activeUntil = $proof->invoice->subscription->refresh()->active_until;

    expect(fn () => app(SubscriptionPaymentService::class)->approve($proof->refresh(), $actor))->toThrow(ValidationException::class)
        ->and($proof->invoice->subscription->refresh()->active_until->equalTo($activeUntil))->toBeTrue();
});
```

Factory state `forRenewal(TenantSubscription $subscription, int $price)` membuat invoice `pending_verification` berikut buktinya. Tambah test: dibayar setelah terkunci memulai periode dari hari ini; `submit` ke invoice `cancelled` atau `paid`, milik SSB lain, atau saat masih ada bukti pending ditolak tanpa meninggalkan file di `Storage::fake('s3')`; `reject` mengembalikan invoice ke `open` dan menyimpan alasan.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** Penyimpanan bukti meniru `StudentBillQrisPaymentService::submit` (private, direktori `subscription-payment-proofs/{tenant}/{invoice}`, hapus file bila transaksi gagal). `submit` hanya untuk admin SSB pemilik invoice, dan gagal bila `PlatformQris::activeFor(Subscription)` kosong.
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: verify subscription payments`

### Task 7: Halaman Paket SSB dan verifikasi Platform

**Files:**
- Create: `app/Filament/App/Pages/Subscription.php` dan view, `app/Filament/Platform/Resources/SubscriptionInvoices/`, controller unduh bukti dan PDF invoice
- Modify: `routes/web.php`
- Test: `tests/Feature/SubscriptionScreensTest.php`

**Interfaces — Consumes:** service Task 5 dan 6.
**Produces:** halaman `Subscription` (slug `paket`, label `Paket`); route `app.subscription-proofs.download`, `platform.subscription-proofs.download`, `app.subscription-invoices.pdf`.

- [ ] **Step 1: Tulis test Livewire**, dengan assertion:
  - Admin SSB melihat nama paket aktif, tanggal berakhir, total invoice, dan QRIS; mengunggah bukti mengubah status invoice menjadi `pending_verification`.
  - Staf non-admin tidak melihat nominal maupun tombol bayar.
  - Platform menyetujui dan menolak (alasan wajib) lewat aksi tabel; badge menu menghitung bukti pending.
  - Admin SSB lain mendapat 403 atau 404 saat mengunduh bukti dan PDF.
- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** Verifikasi mengikuti pola `StudentPaymentVerificationResource`, unduhan mengikuti `SsbWithdrawalProofDownloadController`, PDF mengikuti `FinanceBillReceiptPdfService`. Halaman berisi kartu status, kartu bayar QRIS, dan tabel riwayat.
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: add subscription pages`

---

# Fase 3: Pengingat dan penguncian

Hasil: peringatan muncul dan SSB yang habis masa aktifnya terkunci.

### Task 8: Status langganan, pengingat, dan pengaturan

**Files:**
- Create: `app/Enums/SubscriptionState.php`, `app/Services/SubscriptionAccess.php`, `app/Console/Commands/ProcessSubscriptions.php`, `app/Filament/Platform/Pages/SubscriptionSettings.php`, view banner
- Modify: `routes/console.php`, `app/Providers/Filament/AppPanelProvider.php` (banner `PAGE_START`), `app/Services/SubscriptionPaymentService.php` (pakai `SubscriptionAccess` untuk "terkunci")
- Test: `tests/Feature/SubscriptionAccessTest.php`

**Interfaces — Produces:**
- `SubscriptionState`: `Unmanaged`, `Trial`, `Active`, `Expiring`, `Grace`, `Locked`
- `SubscriptionAccess::state(Tenant $tenant): SubscriptionState`
- `SubscriptionAccess::isLocked(Tenant $tenant): bool`
- `SubscriptionAccess::daysLeft(Tenant $tenant): ?int`
- `SubscriptionAccess::allows(Tenant $tenant, SubscriptionFeature $feature): bool`
- Command `subscriptions:process`, `dailyAt('00:20')`

- [ ] **Step 1: Tulis test**

```php
it('locks the day after the last active day, honouring grace and a proof sent in time', function (string $today, int $grace, ?string $proofSentAt, bool $locked): void {
    enableSubscriptionBilling();
    PlatformSetting::query()->whereKey(1)->update(['subscription_grace_days' => $grace]);
    CarbonImmutable::setTestNow($today . ' 03:00:00');
    $subscription = TenantSubscription::factory()->create(['active_until' => '2026-12-20']);

    if ($proofSentAt !== null) {
        SubscriptionPaymentProof::factory()->forRenewal($subscription, price: 100_000)->create(['created_at' => $proofSentAt]);
    }

    expect(app(SubscriptionAccess::class)->isLocked($subscription->tenant))->toBe($locked);
})->with([
    'hari terakhir' => ['2026-12-20', 0, null, false],
    'lewat sehari' => ['2026-12-21', 0, null, true],
    'masih tenggang' => ['2026-12-23', 3, null, false],
    'bukti sebelum habis' => ['2026-12-25', 0, '2026-12-19 03:00:00', false],
    'bukti setelah habis' => ['2026-12-25', 0, '2026-12-22 03:00:00', true],
]);

it('never locks an unmanaged SSB or a dedicated deployment', function (): void {
    $unmanaged = Tenant::factory()->create();
    $expired = TenantSubscription::factory()->create(['active_until' => '2020-01-01']);
    $access = app(SubscriptionAccess::class);

    expect($access->isLocked($expired->tenant))->toBeFalse();

    enableSubscriptionBilling();

    expect($access->isLocked($unmanaged))->toBeFalse()
        ->and($access->allows($unmanaged, SubscriptionFeature::Marketplace))->toBeTrue()
        ->and($access->isLocked($expired->tenant))->toBeTrue();
});
```

Tambah test: command menerbitkan invoice dan satu notifikasi `subscription_reminder` ke admin SSB, tidak berulang saat dijalankan dua kali; banner tampil pada `Expiring`; hari pengingat di halaman pengaturan menerima angka 1 sampai 60.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** Notifikasi lewat `NotificationService::createForUsers(admins(...))`; daftarkan tujuannya di `NotificationDestinationResolver` bila perlu. Status tidak disimpan di database.
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: add subscription reminders and lock state`

### Task 9: Penguncian dashboard web

**Files:**
- Create: `app/Http/Middleware/EnsureSubscriptionActive.php`
- Modify: `bootstrap/app.php` (alias `subscription`), `app/Providers/Filament/AppPanelProvider.php` (`authMiddleware` dan `persistentMiddleware`), `routes/web.php` (grup export, import, kuitansi, dan unduhan bukti `/app/*`)
- Test: `tests/Feature/SubscriptionWebLockTest.php`

**Interfaces — Consumes:** `SubscriptionAccess::isLocked`.

- [ ] **Step 1: Tulis test**, dengan assertion untuk SSB terkunci:
  - GET dashboard, data siswa, dan `route('students.export')` dialihkan ke halaman Paket.
  - Halaman Paket, Dompet Digital, Rekening Pencairan, unduhan bukti penarikan, dan logout tetap bisa diakses.
  - Aksi Livewire pada halaman yang sudah terbuka sebelum terkunci ikut ditolak.
  - Operator LTS yang menyamar sebagai SSB itu mendapat perlakuan sama.
  - Setelah `approve`, dashboard terbuka pada request berikutnya.
- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi** dengan daftar nama route yang diizinkan di dalam middleware. Halaman Paket menampilkan pesan "Hubungi admin SSB" untuk non-admin.
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: lock the SSB panel when unpaid`

### Task 10: Penguncian API PWA dan pendaftaran kompetisi

**Files:**
- Modify: `routes/api/auth.php`, `routes/api/pwa/{shared,student,coach,employee}.php`, `app/Http/Middleware/EnsureSubscriptionActive.php`, `app/Services/TenantCompetitionRegistrationService.php`
- Test: `tests/Feature/SubscriptionApiLockTest.php`

**Interfaces — Produces:** respons API terkunci `ApiException(errorCode: 'SUBSCRIPTION_LOCKED', status: 403, message: 'Layanan SSB sedang dinonaktifkan. Hubungi admin SSB Anda.')`.

- [ ] **Step 1: Tulis test** untuk SSB terkunci:
  - Siswa: `GET /api/v1/pwa/student/me`, `/student/bills`, `/student/payment-history`, `/notifications` berstatus 200; unggah bukti tagihan tetap berhasil; `GET /student/sessions` berstatus 403 dengan kode `SUBSCRIPTION_LOCKED`.
  - Pelatih dan official: endpoint sesi dan check-in berstatus 403.
  - Login, logout, dan `GET /pwa/me` tetap berhasil.
  - `TenantCompetitionRegistrationService::register` melempar `ValidationException`.
  - Halaman publik SSB dan formulir pendaftaran siswa tetap 200.
- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** Pasang alias `subscription` setelah `api-access`; daftar yang diizinkan memakai pola path.
- [ ] **Step 4: Jalankan** test baru dan `StudentBillQrisPaymentTest.php`, lulus
- [ ] **Step 5: Commit** — `feat: lock the PWA API when unpaid`

### Task 11: Info langganan di API

**Files:**
- Modify: `AuthSessionResource`
- Test: `tests/Feature/SubscriptionPwaContractTest.php`

**Interfaces — Consumes:** `SubscriptionAccess::state|isLocked|daysLeft|allows`.
**Produces:** field `subscription` pada respons login, `GET /auth/me`, dan `GET /pwa/me`, tanpa nominal apa pun:

```json
{
  "managed": true,
  "state": "expiring",
  "locked": false,
  "days_left": 5,
  "active_until": "2026-12-16",
  "features": ["students", "training"]
}
```

SSB tanpa langganan dan mode Dedicated: `managed` false, `state` `unmanaged`, `locked` false, `days_left` dan `active_until` null, `features` berisi semua modul.

- [ ] **Step 1: Tulis test**

```php
it('tells the PWA that an unmanaged SSB has every feature and is not locked', function (): void {
    // login sebagai siswa dari SSB tanpa langganan
    $this->getJson('/api/v1/pwa/me')
        ->assertOk()
        ->assertJsonPath('data.subscription.managed', false)
        ->assertJsonPath('data.subscription.locked', false)
        ->assertJsonCount(count(SubscriptionFeature::cases()), 'data.subscription.features');
});
```

Tambah test: SSB terkunci mengembalikan `locked` true lewat login dan `/pwa/me`; SSB paket Basic hanya mengembalikan modul Basic.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**
- [ ] **Step 4: Jalankan** test baru dan test API auth yang sudah ada, lulus
- [ ] **Step 5: Commit** — `feat: expose subscription status to the PWA`

---

# Fase 4: Modul per paket, upgrade, dan ringkasan

Hasil: seluruh spec selesai.

### Task 12: Pembatasan modul di panel SSB

**Files:**
- Create: `app/Support/SubscriptionFeatureMap.php`, `app/Filament/Concerns/RequiresSubscriptionFeature.php`
- Modify: resource dan halaman di `app/Filament/App/`, controller export yang termasuk modul berbayar
- Test: `tests/Feature/SubscriptionFeatureGateTest.php`

**Interfaces — Produces:**
- `SubscriptionFeatureMap::CLASSES` (`array<class-string, SubscriptionFeature>`) dan `SubscriptionFeatureMap::ALWAYS_OPEN` (`list<class-string>`: dashboard, profil akademi, pengguna, peran, Dompet Digital, Rekening Pencairan, Paket)
- Trait yang mengubah `canAccess()` menjadi `parent::canAccess() && allows(...)`. Kelas yang sudah punya `canAccess()` sendiri memanggil `SubscriptionAccess` di dalamnya.

- [ ] **Step 1: Tulis test**

```php
it('maps every SSB resource and page to a module or marks it always open', function (): void {
    $panel = Filament::getPanel('ssb');
    $classes = [...$panel->getResources(), ...$panel->getPages()];
    $known = [...array_keys(SubscriptionFeatureMap::CLASSES), ...SubscriptionFeatureMap::ALWAYS_OPEN];

    expect(array_values(array_diff($classes, $known)))->toBe([]);
});

it('hides a module the plan does not include, even from an SSB admin', function (): void {
    // admin SSB dengan paket Basic
    expect(MarketplaceProductResource::canAccess())->toBeFalse()
        ->and(StudentResource::canAccess())->toBeTrue();
    $this->get(MarketplaceProductResource::getUrl())->assertForbidden();
});
```

Tambah test: kompetisi LTS terbuka tetapi turnamen internal tertutup pada Basic (keduanya memakai izin `tournament.*`); mencentang modul di paket membukanya tanpa deploy; export modul tertutup berstatus 403.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi** mengikuti pemetaan spec bagian 4. Admin melewati cek izin, jadi cek paket harus terpisah dari `hasPermission`.
- [ ] **Step 4: Jalankan** test baru dan `Phase9AuthorizationTest.php`, lulus
- [ ] **Step 5: Commit** — `feat: gate SSB modules by plan`

### Task 13: Pembatasan modul di API PWA

**Files:**
- Create: `app/Http/Middleware/EnsureSubscriptionFeature.php`
- Modify: `bootstrap/app.php` (alias `feature`), `routes/api/pwa/*.php`
- Test: `tests/Feature/SubscriptionApiFeatureTest.php`

**Interfaces — Produces:** `->middleware('feature:achievement')`; respons `ApiException(errorCode: 'FEATURE_NOT_IN_PLAN', status: 403, message: 'Fitur ini tidak termasuk dalam paket SSB Anda.')`.

Pemetaan: rapor dan prestasi → `achievement`; turnamen → `tournament`; cedera → `health`; sesi, jadwal, absensi → `training`; izin → `personnel_attendance`; marketplace → `marketplace`; tagihan → `student_billing`; pengumuman → `announcement`; banner → `public_content`.

- [ ] **Step 1: Tulis test** dataset endpoint per modul: 403 dengan `FEATURE_NOT_IN_PLAN` pada paket tanpa modul, 200 pada paket dengan modul, dan 200 untuk SSB tanpa langganan.
- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi**
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: gate PWA endpoints by plan`

### Task 14: Upgrade dan turun paket

**Files:**
- Modify: `app/Services/SubscriptionService.php`, `app/Services/SubscriptionInvoiceService.php`, `app/Filament/App/Pages/Subscription.php`, resource "Langganan SSB"
- Test: `tests/Feature/SubscriptionPlanChangeTest.php`

**Interfaces — Produces:**
- `SubscriptionService::changePlan(TenantSubscription $subscription, SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount, User|PlatformUser $actor): ?SubscriptionInvoice` — harga bulanan lebih tinggi menghasilkan invoice upgrade; selain itu mengisi `next_*` dan mengembalikan null
- `SubscriptionInvoiceService::issueUpgrade(TenantSubscription $subscription, SubscriptionPlan $plan, BillingCycle $cycle, int $monthCount): SubscriptionInvoice`
- `SubscriptionInvoiceService::cancelUpgrade(SubscriptionInvoice $invoice): void`

- [ ] **Step 1: Tulis test**

```php
it('grants bonus days for the unused value when an upgrade is approved', function (): void {
    CarbonImmutable::setTestNow('2026-12-16 03:00:00');
    $basic = SubscriptionPlan::factory()->create(['monthly_price' => 100_000]);
    $full = SubscriptionPlan::factory()->create(['monthly_price' => 300_000]);
    $subscription = TenantSubscription::factory()->for($basic, 'plan')->create([
        'period_starts_on' => '2026-12-01', 'active_until' => '2026-12-30', 'period_value' => 100_000,
    ]);

    $invoice = app(SubscriptionService::class)->changePlan($subscription, $full, BillingCycle::Monthly, 1, PlatformUser::factory()->create());

    expect($invoice->total_amount)->toBe(300_000)
        ->and($subscription->refresh()->plan_id)->toBe($basic->id);

    approveInvoice($invoice); // helper lokal: buat bukti pending lalu approve

    // Periode baru 16 Des s.d. 15 Jan = 31 hari, bonus = ceil(50.000 × 31 ÷ 300.000) = 6.
    expect($subscription->refresh()->plan_id)->toBe($full->id)
        ->and($invoice->refresh()->bonus_days)->toBe(6)
        ->and($subscription->active_until->toDateString())->toBe('2027-01-21');
});
```

Setiap perubahan paket menulis `subscription_histories` beserta pelakunya. Tambah test: upgrade membatalkan invoice perpanjangan `open`; ditolak bila ada bukti pending; `cancelUpgrade` memunculkan lagi invoice perpanjangan bila sudah dalam masa pengingat; upgrade saat trial membawa sisa hari trial sebagai bonus; turun paket hanya mengisi `next_*` dan mengganti invoice perpanjangan `open` dengan harga paket baru.

- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi.** Halaman Paket menampilkan kartu paket lain dengan tombol `Upgrade` atau `Turun paket`, serta estimasi bonus hari berlabel perkiraan.
- [ ] **Step 4: Jalankan, pastikan lulus**
- [ ] **Step 5: Commit** — `feat: let SSBs change plans`

### Task 15: Ringkasan Platform dan pemeriksaan akhir

**Files:**
- Create: `app/Filament/Platform/Resources/TenantSubscriptions/Widgets/SubscriptionSummaryStats.php`
- Test: `tests/Feature/SubscriptionSummaryTest.php`

**Interfaces — Consumes:** `SubscriptionAccess::state`.

- [ ] **Step 1: Tulis test:** dengan data berisi satu SSB aktif, satu trial, satu terkunci, satu invoice lunas Rp300.000 bulan ini, dan satu invoice `open` Rp100.000, widget menampilkan `1`, `1`, `1`, `Rp 300.000`, `Rp 100.000`.
- [ ] **Step 2: Jalankan, pastikan gagal**
- [ ] **Step 3: Implementasi** mengikuti `SsbWalletSummaryStats`
- [ ] **Step 4: Jalankan** `php artisan test --compact`; bandingkan dengan hasil sebelum Task 1, tidak boleh ada kegagalan baru
- [ ] **Step 5: Commit** — `feat: add subscription summary`

---

# Fase 5: Serah terima ke tim FE

Dikerjakan setelah semua fase backend lulus test.

### Task 16: Kontrak API langganan untuk tim FE

**Files:**
- Create: `docs/02-contract/PWA_SUBSCRIPTION_CONTRACT.md`
- Modify: `docs/02-contract/PWA_API_CONTRACT_BY_ROLE_AND_MENU.md` (tautan ke dokumen baru)

**Interfaces — Consumes:** field `subscription` (Task 11), `SUBSCRIPTION_LOCKED` (Task 10), `FEATURE_NOT_IN_PLAN` dan pemetaan `feature:` (Task 13).

Isi dokumen, mengikuti bentuk `PWA_STUDENT_QRIS_PAYMENT_CONTRACT.md`:

1. Field `subscription` pada login, `GET /auth/me`, dan `GET /pwa/me`, dengan arti tiap `state`.
2. Contoh respons: SSB tanpa langganan, aktif, hampir habis, terkunci.
3. Contoh respons error `SUBSCRIPTION_LOCKED` dan `FEATURE_NOT_IN_PLAN` (HTTP 403).
4. Endpoint yang tetap terbuka per peran saat terkunci.
5. Tabel setiap endpoint PWA ke kode modul.
6. Perilaku yang diharapkan: menu disembunyikan, layar terkunci, tagihan siswa tetap bisa dibayar.

- [ ] **Step 1: Cocokkan** daftar endpoint dengan `php artisan route:list --path=api/v1`
- [ ] **Step 2: Tulis dokumen**, ambil contoh respons dari hasil request nyata di test, bukan karangan
- [ ] **Step 3: Verifikasi** setiap kode modul sama dengan `SubscriptionFeature` dan setiap `feature:` di `routes/api/pwa/` muncul di tabel
- [ ] **Step 4: Commit** — `docs: add the PWA subscription contract`

**Catatan rilis:** paket tetap tidak publik dan SSB yang sudah berjalan belum diberi paket sampai FE menerapkan kontrak ini.
