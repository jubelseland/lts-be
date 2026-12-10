# ERD & Spesifikasi Skema Database — Liga Top Skor

**Snapshot source migration:** 24 Oktober 2026; migration terbaru di repo bertanggal 20 Oktober 2026. **DB utama yang ditargetkan:** PostgreSQL. Inventaris ini mengikuti definisi migration/model; status migration dan schema database live belum diperiksa.

## 1. Prinsip dan relasi inti

Mayoritas tabel domain menggunakan PK UUID dan `tenant_id`. `permissions` adalah katalog global; `platform_users` tidak terhubung tenant. Relasi lintas tabel dalam satu tenant juga divalidasi di service/policy, karena FK UUID sendiri tidak menjamin tenant yang sama. `passkeys` memakai ID numerik bawaan paket.

```mermaid
erDiagram
  tenants ||--o{ users : owns
  tenants ||--o{ tenant_locations : has
  users ||--o{ user_roles : has
  roles ||--o{ user_roles : assigned
  roles ||--o{ role_permissions : grants
  permissions ||--o{ role_permissions : included
  users o|--o| students : account
  users o|--o| employees : account
  canonical_identities ||--o{ identity_phones : claims
  canonical_identities ||--o| btn_payer_identities : payer
  tenants ||--o{ tenant_admin_contact_phones : contacts
  employees ||--o| coach_profiles : extension
  students ||--o{ student_squad_memberships : joins
  squads ||--o{ student_squad_memberships : contains
  coach_profiles ||--o{ coach_squad_assignments : assigned
  squads ||--o{ coach_squad_assignments : coached
  squads o|--o{ training_sessions : regular
  tournament_teams o|--o{ training_sessions : tournament
  training_sessions ||--o{ student_attendance_entries : records
  training_sessions ||--o{ coach_attendance_entries : records
  students ||--o{ finance_bills : billed
  finance_bills ||--o{ finance_payment_attempts : submitted
  finance_bills ||--o{ finance_payments : confirmed
  btn_payer_identities ||--o| btn_va_lifecycle_accounts : owns
  btn_va_lifecycle_accounts ||--o{ btn_va_lifecycle_operations : operations
  btn_va_lifecycle_accounts ||--o{ btn_payment_events : receives
  users ||--o{ marketplace_carts : owns
  users ||--o{ marketplace_orders : buys
  marketplace_orders ||--o{ marketplace_order_items : snapshots
```

Untuk `training_schedule_templates` dan `training_sessions`, pemiliknya adalah salah satu `squad_id` atau `tournament_team_id`. Diagram tidak memuat semua FK audit (`created_by`, `reviewed_by`, dan lain-lain).

## 2. Platform, tenant, dan identitas

| Tabel | Kolom/relasi utama dan keadaan akhir |
|---|---|
| `platform_users` | name, email unik, password, is_active, last_login_at; tanpa tenant |
| `tenants` | name, slug unik, logo_path, status; identitas `academy_code`, `owner_name`, `founded_at`, `short_name`, `official_nickname`, `description`, `admin_contacts`; alamat utama `main_address`, `main_province`, `main_city`, `main_district`, `main_postal_code`. Kolom `homebase_*` dan `is_verified` sudah dihapus |
| `tenant_settings` | satu row per tenant, timezone |
| `tenant_locations` | banyak row per tenant dengan `slot` unik per tenant, name, address, wilayah, `maps_place_id`, `maps_formatted_address`, `maps_embed_url`, `maps_latitude`, `maps_longitude`; UI profil membatasi 10 slot |
| `attendance_settings` | satu row per tenant; latitude/longitude lama, `radius_meters`, `require_selfie`, `is_active`, `work_start_time`, `late_tolerance_minutes`. Titik operasional sekarang ada di `tenant_locations` |
| `home_banners` | image_path, `description` bilingual JSON, sort_order, is_active |
| `users` | tenant_id, name, username, email, password, avatar_path, is_active, last_login_at, remember_token; username/email unik dalam tenant bila terisi |
| `roles` | tenant_id, code unik per tenant, name, is_system |
| `permissions` | code unik global, module, action, description |
| `user_roles` | user_id + role_id unik; satu User bisa beberapa role |
| `role_permissions` | role_id + permission_id unik |
| `passkeys` | ID numerik, authenticatable_id → users, name, credential_id unik, data JSON, last_used_at |
| `personal_access_tokens`, `password_resets` | Infrastruktur Sanctum dan reset password |
| `canonical_identities` | UUID identity person/organization untuk registry nomor telepon lintas tabel |
| `identity_phones` | Klaim telepon E.164, input asal, region, status active/reserved/released, dan penanda primary; nomor unik seumur hidup |
| `tenant_admin_contact_phones` | Pemetaan nomor kontak admin tenant ke canonical identity; nomor, tenant, dan waktu penghapusan |
| `platform_settings` | Singleton mode deployment, tenant dedicated opsional, versi mode, dan kontrol provider BTN |
| `deployment_mode_changes` | Audit transisi mode, aktor platform, credential owner, versi, dan snapshot preflight |
| `tenant_btn_giro_destinations` / `_versions` | Tujuan rekening BTN terenkripsi per tenant dan histori versi rekening |
| `btn_credential_ownership_confirmations` / `btn_provider_state_changes` | Konfirmasi ownership credential berbasis fingerprint dan audit perubahan kontrol provider |
| `btn_payer_identities` | Identitas payer BTN yang merujuk canonical identity |
| `btn_va_lifecycle_accounts` / `btn_va_lifecycle_operations` | VA payer dan operasi provider dengan tenant, invoice, attempt, mode, merchant, rute, dan snapshot hasil |
| `btn_payment_events` / `btn_va_inquiries` | Event payment terverifikasi untuk posting/reconciliation dan record Inquiry BTN |

## 3. Personel, siswa, tim, dan promosi

| Tabel | Kolom/relasi utama dan keadaan akhir |
|---|---|
| `employees` | tenant_id, user_id nullable unik, full_name, employee_number/type, identitas/profil, foto, status |
| `coach_profiles` | employee_id unik, tenant_id, license_number, photo_path; `specialization` dan `coaching_notes` lama dihapus |
| `students` | tenant_id, user_id nullable unik, nik, nisn, name, birth_date, gender, nationality, foto/profil, `registration_status`, `player_status`; `player_number` lama dihapus |
| `student_guardians` | student_id, name, relation, kontak, occupation, address, primary/emergency flags |
| `student_documents` | student_id, document_type, file_path, nama asli, MIME, ukuran; tidak ada verifikasi per file |
| `age_classes` | tenant_id, code/age unik per tenant, name, is_active |
| `squads` | tenant_id, age_class_id, name, code unik per tenant bila diisi, is_active |
| `student_squad_memberships` | student_id, squad_id, starts_at, ends_at, status, source, notes; riwayat perpindahan |
| `coach_squad_assignments` | coach_profile_id, squad_id, assignment_type, tanggal, is_active |
| `squad_progression_rules` | from_squad_id → to_squad_id, is_active |
| `training_periods` | name, start_date, end_date, is_active; `reference_year` sudah dihapus |
| `promotion_runs` | effective_date, executed_by/at, promoted_count, summary; FK `training_period_id`, `from_reference_year`, `to_reference_year`, dan `idempotency_key` lama sudah dihapus |

## 4. Jadwal, turnamen, kalender, dan absensi

| Tabel | Kolom/relasi utama dan keadaan akhir |
|---|---|
| `tournaments` | age_class_id nullable, name, location, start/end, status, notes |
| `tournament_teams` | tournament_id, name, squad_id nullable |
| `tournament_rosters` | tournament_team_id + student_id unik, jersey_number, position, assigned_by/at |
| `tournament_matches` | tournament_id, tournament_team_id, opponent, match_date, score_for/against, result |
| `training_schedule_templates` | salah satu squad_id/tournament_team_id, training_period_id nullable, coach_profile_id nullable, day_of_week, jam, rentang tanggal, location, training_focus + description |
| `training_sessions` | template_id nullable, owner Squad/Tournament Team, coach, session_date/jam/lokasi, training_focus + description, status, `attendance_opened_at/by`, `attendance_closed_at`, `attendance_qr_code` nullable (5 digit; service mengecek benturan kode, kolom tidak memiliki UNIQUE DB), notes |
| `calendar_events` | type `holiday` atau `event`, start/end date inklusif, affects_training, notes; indeks tenant/rentang |
| `student_attendance_entries` | training_session_id + student_id unik, status, source, checked_at, recorded_by; GPS, jarak, radius snapshot, selfie path untuk alur check-in lokasi; `source` dapat bernilai `qr`, `manual`, atau `selfie` |
| `employee_attendance_entries` | employee_id + attendance_date unik; waktu, GPS, jarak, radius snapshot, selfie untuk check-in dan check-out |
| `coach_attendance_entries` | training_session_id + coach_profile_id unik; waktu, GPS, jarak, radius snapshot, selfie check-in/out, status |
| `student_leave_requests` | student_id, rentang tanggal, reason, attachment, status, metadata review Coach/Admin, auto_approve_at, approval_source |
| `employee_leave_requests` | employee_id, rentang tanggal, reason, attachment, `leave_type`, status, reviewed_by/at/notes |

Kode QR tidak mempunyai tabel tersendiri; nilainya disimpan di Session. Tidak ada window QR 60 detik pada implementasi ini.

## 5. Raport, kesehatan, finance, dan komunikasi

| Tabel | Kolom/relasi utama dan keadaan akhir |
|---|---|
| `player_reports` | student_id + training_period_id unik per tenant, average_score, file_path, metadata file, uploaded_by |
| `achievement_types` | name, is_active |
| `player_achievements` | student_id, achievement_type_id, title, tanggal, level/rank, certificate_path, dan field scope yang ditambah migrasi |
| `injuries` | student_id, category, detail, image_path, status `pending/approved/rejected`, reviewed_by/at, review_note; skema lama telah diganti |
| `health_partners` | name, facility_type, phone, address, jam operasional, is_active |
| `bill_types` | code unik per tenant, `billing_cycle`, `cycle_mode`, `recurring_slot`, `recipient_type`/`recipient_ids`, `due_day`, `due_date_mode`, default_amount, description, is_active |
| `billing_rules` | bill_type_id, age_class_id/squad_id nullable, amount, tanggal berlaku, is_active |
| `student_fee_overrides` | student_id, bill_type_id, amount, tanggal berlaku, is_active |
| `scholarships` | discount_type/value, name, is_active |
| `scholarship_bill_types` | scholarship_id + bill_type_id unik |
| `student_scholarships` | student_id, scholarship_id, starts_on, ends_on, is_active |
| `finance_bills` | student_id, bill_type_id, `training_period_id` nullable, `period_key` nullable, `invoice_number`, title/notes bilingual, original_amount, discount_amount, amount_due, due_date, status |
| `payment_methods` | katalog metode pembayaran tenant: code, name, sort_order, is_active; detail kanal pembayaran tidak disimpan pada tabel ini |
| `finance_payment_attempts` | finance_bill_id, `payment_method_id`, provider, external_reference, amount, status, expires_at, callback_payload, snapshot deployment mode/merchant/rute |
| `finance_payments` | finance_bill_id, payment_attempt_id unik, amount_paid, fee_amount, paid_at, settled_at, snapshot deployment mode/merchant/rute |
| `announcements` | created_by, title/content bilingual, attachment, status, published_at, expires_at |
| `announcement_targets` | announcement_id, target_type, target_id nullable |
| `notifications` | user_id, type, title/message bilingual, data, source, read_at |
| `user_push_tokens` | user_id, token unik, platform, status, metadata push/installation, last_used_at |

`injury_referrals` dibuat oleh migrasi lama lalu dihapus saat skema cedera diganti. Model/resource lama tidak berarti tabel itu tersedia setelah migrasi penuh.

## 6. Marketplace

| Tabel | Kolom/relasi utama dan keadaan akhir |
|---|---|
| `marketplace_categories` | tenant_id, name bilingual, metadata katalog, sort_order, is_active |
| `marketplace_products` | category_id, name/description bilingual, SKU, price dasar, stock_quantity lama/sinkronisasi, image_path + image_paths, sort_order, is_active |
| `marketplace_product_sizes` | product_id, size, price nullable, stock_quantity, is_active; kombinasi product + size unik |
| `marketplace_product_variants` | product_id, name, SKU unik, image_path + image_paths, is_active |
| `marketplace_product_variant_sizes` | variant_id, size, price nullable, stock_quantity, is_active; kombinasi variant + size unik |
| `marketplace_favorites` | user_id + product_id unik per tenant |
| `marketplace_carts` | user_id, status; satu cart per status per user/tenant |
| `marketplace_cart_items` | cart_id, product_id, variant_id/variant_size_id/product_size_id nullable, quantity |
| `marketplace_orders` | buyer_user_id, order_number unik per tenant, status, payment_method, sale_note, completed_by/at, cancelled_at |
| `marketplace_order_items` | order_id, product_id, referensi size/variant nullable, snapshot nama/harga/varian/ukuran, quantity |
| `marketplace_qris` | tenant_id dan photo_qris |

Checkout dan cancel memakai transaksi untuk stok dan pesanan. Histori harga/nama tetap di item pesanan walau katalog berubah. Tidak ada tabel marketplace payment gateway, pengiriman, atau lokasi stok.

## 7. Tabel infrastruktur dan penghapusan

`jobs`, `job_batches`, dan `failed_jobs` dipakai antrian. `users_new` dan `student_attendance_entries_new` yang muncul di migrasi tertentu adalah tabel sementara saat transformasi, bukan tabel domain akhir. Tidak ada `player_registrations`, `assessment_*`, `schedule_exceptions`, atau tabel turnamen schedule terpisah. Lihat [arsitektur](architecture.md) untuk alur dan [PRD](../00-product/PRD_LIGA-TOP-SKOR.md) untuk perilaku produk.

## 8. Rincian kolom dan constraint penting

Inventaris di bawah melengkapi peta tabel di atas. `id` UUID dan timestamp `created_at`/`updated_at` berlaku untuk tabel domain kecuali yang disebut berbeda. Kolom bertanda `?` nullable. Relasi FK tetap harus satu tenant di service walaupun DB memiliki foreign key biasa.

### 8.1 Identitas dan profil tenant

| Tabel | Kolom terpenting dengan tipe | Constraint / catatan |
|---|---|---|
| `tenants` | `id uuid`, `name varchar(150)`, `slug varchar(150)`, `address text?`, `main_address text?`, `main_province/main_city/main_district varchar(100)?`, `main_postal_code varchar(20)?`, `phone varchar(30)?`, `email varchar(150)?`, `logo_path varchar(255)?`, `academy_code varchar(30)?`, `owner_name varchar(150)?`, `founded_at date?`, `short_name varchar(80)?`, `official_nickname varchar(100)?`, `description text?`, `admin_contacts json?`, `status varchar(20)` | `slug` unik; alamat utama berbeda dari titik absensi |
| `tenant_locations` | `tenant_id uuid`, `slot unsigned tinyint`, `name varchar(100)?`, `address text?`, province/city/district/postal_code, `maps_place_id varchar(255)?`, `maps_formatted_address text?`, `maps_embed_url text?`, `maps_latitude decimal(10,7)?`, `maps_longitude decimal(11,7)?` | unik (`tenant_id`, `slot`); batas 10 slot adalah validasi UI, bukan constraint DB |
| `tenant_settings` | `tenant_id uuid`, `timezone varchar(64)` | unik per tenant; default `Asia/Makassar` |
| `attendance_settings` | `tenant_id uuid`, `latitude decimal(10,7)`, `longitude decimal(11,7)`, `work_start_time time`, `late_tolerance_minutes unsigned smallint`, `radius_meters int`, `require_selfie bool`, `is_active bool` | unik per tenant; lokasi operasional berulang berada di `tenant_locations` |
| `users` | `tenant_id uuid`, `name varchar(150)`, `username varchar(150)?`, `email varchar(150)?`, `password varchar(255)`, `avatar_path varchar(255)?`, `remember_token varchar(100)?`, `is_active bool`, `last_login_at timestamp?` | `username` dan `email` unik dalam tenant bila terisi |
| `roles` / `permissions` | `roles(tenant_id, code, name, is_system)`; `permissions(code, module, action, description?)` | unik (`tenant_id`, `code`) untuk role; `permissions.code` unik global |
| `user_roles` / `role_permissions` | pasangan `user_id, role_id` dan `role_id, permission_id` | masing-masing pasangan unik |
| `passkeys` | `id bigint`, `authenticatable_id` → users, `credential_id text`, `name text`, `data json`, `last_used_at timestamp?` | `credential_id` unik; ID tidak mengikuti UUID domain |

### 8.2 Siswa, personel, dan latihan

| Tabel | Kolom terpenting dengan tipe | Constraint / catatan |
|---|---|---|
| `students` | `user_id uuid?`, `nik/nisn varchar(32)?`, `name varchar(150)`, `birth_date date`, `birth_place varchar(150)?`, `nationality varchar(3)`, `religion varchar(50)?`, `gender varchar(20)?`, `address text?`, `phone varchar(30)?`, `photo_path varchar(255)?`, `registration_status varchar(30)`, `player_status varchar(20)` | `user_id` unik nullable; nationality default `wni`; tidak ada tabel registrasi terpisah |
| `student_guardians` | `student_id uuid`, `name varchar(150)`, `relation varchar(50)`, phone/email, occupation/address, `is_primary_contact bool`, `is_emergency_contact bool` | tidak memiliki `user_id` |
| `student_documents` | `student_id uuid`, `document_type varchar(100)`, `file_path varchar(255)`, `original_name varchar(255)?`, `mime_type varchar(100)?`, `file_size unsigned bigint?` | file milik Student; tidak ada status verifikasi per dokumen |
| `employees` | `user_id uuid?`, `full_name varchar(150)`, `employee_number varchar(50)?`, `employee_type varchar(50)?`, NIK/KTP/KTA, gender/religion/birth_place, phone/address, `photo_path varchar(255)?`, tanggal kerja, `is_active bool` | `user_id` unik nullable |
| `coach_profiles` | `employee_id uuid`, `license_number varchar(100)?`, `photo_path varchar(255)?` | satu profil per Employee; `specialization` dan `coaching_notes` telah dihapus |
| `student_squad_memberships` | `student_id uuid`, `squad_id uuid`, `starts_at date`, `ends_at date?`, `status varchar(20)`, `source varchar(20)`, `notes text?` | membership aktif per siswa dibatasi invariant/indeks migrasi |
| `coach_squad_assignments` | `coach_profile_id uuid`, `squad_id uuid`, `assignment_type varchar(20)`, `starts_at date`, `ends_at date?`, `is_active bool` | nilai head/assistant dan histori tetap ada; indeks parsial membatasi satu assignment aktif per tenant+Squad |
| `training_periods` | `name varchar(100)`, `start_date date`, `end_date date`, `is_active bool` | tidak mempunyai `reference_year` |
| `promotion_runs` | `effective_date date`, `executed_by uuid`, `executed_at timestamp`, `promoted_count int`, `summary jsonb?` | unik (`tenant_id`, `effective_date`); tidak mempunyai FK periode latihan |
| `training_schedule_templates` | owner `squad_id uuid?` atau `tournament_team_id uuid?`, `training_period_id uuid?`, `coach_profile_id uuid?`, `day_of_week smallint`, `start_time/end_time time`, `starts_on/ends_on date`, `location varchar(150)?`, `training_focus json?`, `training_focus_description json?`, `is_active bool` | satu owner per template; periode hanya membatasi rentang bila terisi |
| `training_sessions` | `schedule_template_id uuid?`, owner Squad/Tournament Team, coach, `session_date date`, `start_time/end_time time`, lokasi/materi/notes, `status varchar(20)`, `attendance_opened_at/by`, `attendance_closed_at`, `attendance_qr_code varchar(5)?` | unik (`schedule_template_id`, `session_date`); QR unik diperiksa service, tidak ada UNIQUE DB untuk QR |
| `calendar_events` | `title varchar(150)`, `type varchar(50)`, `start_date/end_date date`, `affects_training bool`, `notes text?` | rentang inklusif; indeks tenant + tanggal |

### 8.3 Absensi, izin, dan cedera

| Tabel | Kolom terpenting dengan tipe | Constraint / catatan |
|---|---|---|
| `student_attendance_entries` | `training_session_id uuid`, `student_id uuid`, `status/source varchar(20)`, `checked_at timestamp?`, `recorded_by uuid`, `check_in_latitude decimal(10,7)?`, `check_in_longitude decimal(11,7)?`, `check_in_distance_meters decimal(10,2)?`, `check_in_radius_snapshot int?`, `check_in_selfie_path varchar(255)?` | unik (session, student); source PostgreSQL dibatasi `qr/manual/selfie` |
| `employee_attendance_entries` | `employee_id uuid`, `attendance_date date`, `check_in_at/check_out_at timestamp?`, lat/long, jarak, radius snapshot, selfie path untuk masing-masing aksi | unik (employee, date) |
| `coach_attendance_entries` | `training_session_id uuid`, `coach_profile_id uuid`, waktu check-in/out, GPS, jarak, radius snapshot, selfie, `status varchar(20)` | unik (session, coach) |
| `student_leave_requests` | `student_id uuid`, `start_date/end_date date`, `reason text`, `attachment_path varchar(255)?`, `status varchar(30)`, metadata review Coach/Admin, `auto_approve_at timestamp?`, `approval_source varchar(20)?` | kolom `auto_approve_at` masih ada, tetapi tidak dipakai alur auto-approve aktif |
| `employee_leave_requests` | `employee_id uuid`, `leave_type varchar(30)`, rentang date, reason, attachment, status, reviewed_by/at/notes | `leave_type` default `permission`; nilai aplikasi: `permission/sick/annual_leave` |
| `injuries` | `student_id uuid`, `category varchar(100)`, `detail text`, `image_path varchar(255)?`, `status varchar(20)`, `reviewed_by uuid?`, `reviewed_at timestamp?`, `review_note text?` | status awal `pending`, lalu `approved/rejected` |
| `health_partners` | name, facility_type, phone, address, operating_hours, is_active, notes | tabel tetap ada; `injury_referrals` telah dihapus |

### 8.4 Finance dan marketplace

| Tabel | Kolom terpenting dengan tipe | Constraint / catatan |
|---|---|---|
| `finance_bills` | `student_id uuid`, `bill_type_id uuid`, `training_period_id uuid?`, `period_key varchar(50)?`, `invoice_number varchar(30)`, `title json`, `notes json?`, `original_amount/discount_amount/amount_due decimal(14,2)`, `issued_at timestamp?`, `due_date date?`, `status varchar(30)` | nomor invoice unik; recurring billing menggunakan `period_key` unik bersama tenant/student/bill type; training period nullable |
| `bill_types` | `billing_cycle` (`one_time`, `weekly`, `monthly`, `quarterly`, `four_monthly`, `yearly`), `cycle_mode` (`calendar`/`join_date`), `recurring_slot`, `recipient_type` (`all`/`age_class`/`squad`/`student`), `recipient_ids json?`, `due_day`, `due_date_mode` (`fixed`/`period_end`) | maksimal dua bill type recurring per tenant; nilai mengikuti `BillType` |
| `payment_methods` | `tenant_id uuid`, `code varchar(50)`, `name varchar(100)`, `sort_order unsigned smallint`, `is_active bool` | unik (tenant, code) |
| `finance_payment_attempts` | `finance_bill_id uuid`, `payment_method_id uuid`, `provider varchar(50)`, `external_reference varchar(150)?`, `amount decimal(14,2)`, `status varchar(20)`, `expires_at timestamp?`, `callback_payload jsonb?` | `channel` dan `idempotency_key` lama telah dihapus |
| `finance_payments` | `finance_bill_id uuid`, `payment_attempt_id uuid`, `amount_paid/fee_amount decimal(14,2)`, `paid_at timestamp`, `settled_at timestamp?`, snapshot mode/merchant/rute/destination version nullable | `payment_attempt_id` unik |
| `marketplace_categories` | `name json`, `code varchar(50)`, `icon varchar(100)`, `sort_order int`, `is_active bool` | unik (tenant, code) |
| `marketplace_products` | `marketplace_category_id uuid`, `name/description json`, `sku varchar(100)?`, `price decimal(14,2)`, `stock_quantity int`, `image_path varchar(255)?`, `image_paths json?`, `sort_order int`, `is_active bool` | SKU unik per tenant bila terisi; harga dasar dan stok dapat mempunyai ukuran dasar/varian |
| `marketplace_product_sizes` | `marketplace_product_id uuid`, `size varchar(40)`, `price decimal(14,2)?`, `stock_quantity unsigned int`, `is_active bool` | unik (product, size); `ALL_SIZE` tidak dicampur ukuran lain |
| `marketplace_product_variants` | `marketplace_product_id uuid`, `name varchar(100)`, `sku varchar(100)?`, `image_path varchar(255)?`, `image_paths json?`, `is_active bool` | varian tidak lagi menyimpan color/size/price/stock langsung |
| `marketplace_product_variant_sizes` | `marketplace_product_variant_id uuid`, `size varchar(40)`, `price decimal(14,2)?`, `stock_quantity unsigned int`, `is_active bool` | unik (variant, size) |
| `marketplace_carts` / `marketplace_cart_items` | cart: tenant_id, user_id, status; item: cart_id, product_id, variant_id?, variant_size_id?, product_size_id?, quantity | cart unik per (tenant,user,status); item menunjuk pilihan katalog |
| `marketplace_orders` / `marketplace_order_items` | order: buyer, nomor, status, payment_method, sale_note, completion/cancel timestamps; item: product/size/variant FK, `product_name_snapshot json`, `variant_name_snapshot?`, `size_snapshot?`, `unit_price_snapshot decimal(14,2)`, quantity | nomor unik per tenant; snapshot historis tetap ada setelah katalog berubah |
| `marketplace_qris` | `tenant_id uuid`, `photo_qris varchar(255)` | gambar QRIS untuk pembayaran manual; tidak ada tabel payment gateway marketplace |

### 8.5 Raport, prestasi, turnamen, dan komunikasi

| Tabel | Kolom terpenting | Constraint / catatan |
|---|---|---|
| `player_reports` | `student_id`, `training_period_id`, `average_score decimal(5,2)`, `file_path`, nama/MIME/ukuran file, `uploaded_by` | unik (tenant, student, training period); check skor 0..100 |
| `achievement_types` | `name varchar(150)`, `is_active` | katalog tipe milik tenant |
| `player_achievements` | `student_id?`, `squad_id?`, `achievement_type_id`, `type`, `title`, `level`, `organizer`, `location?`, `achievement_date`, `rank`, `certificate_path`, `notes` | scope prestasi individual/tim setelah migrasi tambahan; FK Student dapat null |
| `tournaments` | `age_class_id?`, `name varchar(200)`, `location?`, `start_date`, `end_date`, `status`, `notes` | turnamen berada pada tenant |
| `tournament_teams` | `tournament_id`, `name`, `squad_id?` | satu tournament memiliki banyak team |
| `tournament_rosters` | `tournament_team_id`, `student_id`, `jersey_number?`, `position?`, `assigned_by`, `assigned_at` | unik (tournament_team, student) |
| `tournament_matches` | `tournament_id`, `tournament_team_id`, `opponent`, `match_date`, `score_for/against?`, `result?` | pertandingan terkait team turnamen |
| `announcements` | `created_by`, `title/content json`, `attachment_path?`, `status`, `published_at?`, `expires_at?` | target penerima ada di tabel anak |
| `announcement_targets` | `announcement_id`, `target_type`, `target_id?` | target bertipe aktor/kelompok sesuai service |
| `notifications` | `user_id`, `type`, `title/message json`, `data jsonb?`, `source_type?`, `source_id?`, `read_at?` | notifikasi per user; `created_at` tanpa `updated_at` pada migrasi awal |
| `user_push_tokens` | `user_id`, `token text`, `platform?`, `is_active`, `last_used_at?` | token unik; data perangkat tambahan ditambah migrasi berikutnya |

### 8.6 Registry telepon dan integrasi BTN

| Tabel | Kolom terpenting dengan tipe | Constraint / catatan |
|---|---|---|
| `canonical_identities` | `identity_kind enum(person, organization)` | UUID; identitas bersama lintas pemilik nomor |
| `identity_phones` | `canonical_identity_id uuid`, `phone_e164 varchar(16)`, `original_input text`, `region char(2)?`, `claim_status enum(active, reserved, released)`, `is_primary bool` | Nomor E.164 unik seumur hidup; satu nomor primary active/reserved per identity; nomor tetap reserved/released untuk riwayat klaim |
| `tenant_admin_contact_phones` | `tenant_id uuid`, `canonical_identity_id uuid`, `phone_e164 varchar(16)`, `removed_at timestamp?` | Nomor unik pada pemetaan kontak; FK identity dan tenant restrict |
| `platform_settings` | singleton `id=1`, `deployment_mode`, `dedicated_tenant_id?`, `version`, `btn_provider_enabled` | Constraint PostgreSQL membatasi mode; provider off secara default |
| `deployment_mode_changes` | actor platform, previous/new mode, credential owner, resulting version, `preflight_snapshot jsonb` | Audit append-only; versi mode unik pada singleton setting |
| `tenant_btn_giro_destinations` / `_versions` | Tenant, encrypted account/name, `account_number_last4`, `version`, actor, timestamp | Satu tujuan saat ini per tenant dan histori versi terpisah; rekening tidak disimpan plaintext |
| `btn_payer_identities` | `canonical_identity_id uuid`, `payer_type`, `payer_id`, `customer_no varchar(14)` | Satu identity/payer; nomor customer unik |
| `btn_va_lifecycle_accounts` | payer, generation, phone, VA numerik/wire, partner/customer/trx IDs, invoice/attempt, deployment/merchant/rute/destination snapshots, encrypted account and provider response, status | Generation unik per payer; response/account sensitif dienkripsi. Migration 19 Oktober menghapus unique index global pada nomor VA; gunakan scope merchant/tenant saat pencocokan |
| `btn_va_lifecycle_operations` | tenant/payer/account, invoice/attempt, operation, idempotency/external/trx IDs, status/code, provider request IDs, mode/merchant/rute snapshot, encrypted request/response, sent/completed times | Idempotency key unik per tenant; unresolved non-Inquiry dibatasi satu per VA dengan partial unique index PostgreSQL |
| `btn_payment_events` | merchant/mode, tenant/account/invoice/attempt/payment refs, bank identifiers and amounts, event key/fingerprint, verification/processing/reconciliation state, safe metadata | Event key dan correlation ID unik; hanya event `verified` diterima oleh constraint PostgreSQL; payment link unik |
| `btn_va_inquiries` | merchant/mode, tenant/account/invoice/attempt/event refs, bank identifiers, inquiry/payment request IDs, request fingerprint | Request ID unik dalam scope merchant/service; satu payment event tidak dapat dipakai lebih dari satu inquiry |
| `btn_credential_ownership_confirmations` / `btn_provider_state_changes` | mode/fingerprint/actor/time; previous/new provider state and readiness snapshot | Audit konfirmasi ownership dan perubahan provider terpisah dari rahasia credential |

Kolom `deployment_mode`, versi mode, merchant owner, rute penerima, dan versi tujuan juga ditambahkan ke `finance_payment_attempts` serta `finance_payments` oleh migration 20 Oktober 2026 untuk menyimpan konteks transaksi historis.

### 8.7 Aturan indeks dan penghapusan migrasi

Migrasi canonical membuat unique index parsial untuk satu membership `status=active` per tenant+Student. Migrasi penugasan pelatih terakhir membuat unique index parsial satu `is_active=true` per tenant+Squad. Kedua aturan ini menjaga histori row selesai tetap tersimpan. `promotion_runs` unik per tenant+tanggal efektif. `marketplace_products.sku` unik per tenant bila terisi, sedangkan `marketplace_product_variants.sku` mempunyai unique index global.

Kolom/tabel awal yang dihapus oleh migrasi lanjutan tidak boleh dihidupkan kembali dari dokumentasi lama: `training_periods.reference_year`, kolom promosi berbasis periode, dan `injury_referrals`. `finance_bills.period_key` pernah dihapus pada September 2026, lalu ditambahkan kembali oleh migration recurring billing 19 Oktober 2026. Migrasi bilingual mengubah sebagian kolom string menjadi JSON objek `id`/`en`, termasuk nama/deskripsi produk, konten pengumuman/notifikasi, fokus latihan, banner, dan judul/catatan tagihan.

## 9. Constraint aplikasi yang tidak seluruhnya diwakili FK

- `student_attendance_entries` memerlukan roster yang relevan dan absensi sesi terbuka; constraint unik hanya mencegah duplikat siswa+sesi.
- `promotion_runs` mencegah run kedua untuk tenant/tanggal efektif dengan unique index dan transaction lock.
- Checkout marketplace mengunci pilihan stok aktif; ukuran varian dan ukuran dasar tidak boleh dipilih bersama.
- `student_leave_requests.auto_approve_at` adalah kolom warisan; tindakan Coach saat ini mengisinya `null`.
- Tabel sementara migrasi dan kolom yang dihapus pada migrasi lanjutan tidak masuk skema akhir. Karena DB lokal tidak tersedia, rincian ini diverifikasi terhadap migrasi dan model, bukan hasil `information_schema` live.
