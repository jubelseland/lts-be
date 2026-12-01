# Liga Top Skor — BTN Backend Integration Handoff

Status dokumen: ringkasan implementasi backend Phase 04B.5 berdasarkan source repository. Mock dan fixture lokal tidak membuktikan penerimaan BTN DEV/UAT.

Dokumentasi API client tersedia di [`docs/api/student-billing-btn-va.md`](../api/student-billing-btn-va.md). Kontrak BTN terkurasi tersedia di [`LIGA_TOP_SKOR_BTN_SNAP_VA_CONTRACT_v2.04.md`](LIGA_TOP_SKOR_BTN_SNAP_VA_CONTRACT_v2.04.md).

## Arsitektur dan batas domain

1. Finance billing membuat `finance_bills` per Tenant, Student, tipe tagihan, dan periode. Endpoint Student hanya membaca invoice yang dimiliki pasangan Tenant/Student actor.
2. POST Student `pay` menerima `payment_method=btn_va` dan `Idempotency-Key`. Backend mengambil nominal dari invoice, menyiapkan satu `finance_payment_attempts` `provider=btn_snap`, lalu memanggil `BtnVirtualAccountLifecycle`.
3. Lifecycle menyimpan VA dan operasi dengan snapshot tenant, invoice, attempt, mode deployment, merchant, dan tujuan penerima. VA aktif yang sama digunakan kembali; operasi Create yang rejected hanya dapat dicoba ulang eksplisit dengan key baru. Hasil unknown tetap memblokir retry otomatis.
4. Payment status PWA membaca status Finance/VA lokal. GET tidak memanggil BTN.
5. Settlement hanya dapat berjalan dari `BtnPaymentEventProcessor` setelah menerima DTO internal `VerifiedBtnPaymentNotification`. Processor mencocokkan merchant, VA, customer, trx, invoice, attempt, currency, dan nominal, kemudian mengunci event/VA/invoice/attempt dalam transaksi.
6. `FinancePaymentPostingService` membuat satu `finance_payments` yang ditautkan unik ke attempt, mengubah attempt menjadi paid, dan menghitung status invoice. Pembayaran BTN menerima `paid_at` dari waktu event tetapi `settled_at=null`; bukti pembayaran masuk tidak menyatakan dana telah settled ke rekening.
7. Rekonsiliasi CLI hanya menghitung kondisi audit. Ia tidak mengirim request BTN dan tidak mengubah record.

## Mode dan konfigurasi operasional

- `dedicated_tenant`: satu konfigurasi BTN deployment; semua Tenant memakai routing `currentAccountNo=""`; tidak ada SaaS invoice payable.
- `saas_multi_tenant`: Student memakai Giro Tenant tersimpan; subscription memakai rute merchant default; Student tanpa Giro diblokir.
- Mode disimpan dalam `platform_settings` bersama version dan audit history. Merchant credential confirmation terikat fingerprint; mode switch tidak mengedit kredensial.
- Provider enablement terpisah dari mode dan memiliki audit status sendiri. Readiness memeriksa provider, konfirmasi fingerprint, key, host DEV, prefix, tenant isolation, dan syarat rute.
- Nama variabel yang dibaca `config/btn.php`: `BTN_BASE_URL`, `BTN_INSTITUTION_CODE`, `BTN_OAUTH_ID`, `BTN_API_KEY`, `BTN_API_SECRET`, `BTN_PUBLIC_KEY_PATH`, `BTN_PRIVATE_KEY_PATH`, `BTN_ORIGIN`, `BTN_CHANNEL_ID`, `BTN_PARTNER_SERVICE_ID`. Nilai rahasia tidak dicatat di dokumen.
- Signing key harus tersedia pada filesystem yang dibatasi aksesnya dan APP_KEY diperlukan untuk encrypted casts. Client harus menghindari payload/credential/token/signature pada log; audit menyimpan payload provider yang dilindungi encrypted casts dan pesan yang disanitasi.

## Trust boundary dan keamanan

- Tidak ada route publik callback BTN di source saat ini.
- `BtnInboundPaymentAuthenticator` di-bind ke `UnavailableBtnInboundPaymentAuthenticator`, yang selalu menolak callback.
- `VerifiedBtnPaymentNotification` hanya mempunyai constructor private dan factory sintetis yang melempar exception di luar environment `testing`.
- Tidak ditemukan input frontend `verified=true`, jalur HTTP untuk memanggil processor, atau development bypass produksi pada routes yang diaudit.
- Inquiry dan Status hanya mengubah state lifecycle/observasi. Status flag yang belum dipetakan tidak memposting Finance. Create VA juga tidak membuat FinancePayment.
- Action Finance manual tidak tersedia bagi attempt `btn_snap`; service settlement menolak provider tersebut. Attempt offline tetap mengikuti alur manual existing.
- Mock HTTP digunakan oleh test, tidak melalui flag runtime yang dapat diaktifkan dari request.

## Migrasi dan deployment

Urutan migrasi ditentukan timestamp: skema deployment/VA lebih dulu, `btn_payment_events` setelah VA/Finance, kemudian kolom snapshot state Update VA. Migrasi event memiliki foreign key restrict dan unique event key, correlation ID, serta finance payment link; status event dibatasi di PostgreSQL. Kolom snapshot Update dienkripsi oleh cast model.

Checklist rilis lokal/deployment:

1. Backup target dan verifikasi environment, host, port, serta nama database.
2. Pastikan seluruh migration files tersedia dan status migration target konsisten; jangan menghapus baris migration historis.
3. Jalankan migration lewat pipeline deployment yang disetujui; fase ini tidak menjalankan migration di database aplikasi.
4. Verifikasi constraint/index, provider default nonaktif, dan UI readiness tanpa membuka secret/key.
5. Simpan bukti hasil tests serta readiness; jangan mengaktifkan callback sampai BTN memberi spesifikasi inbound lengkap.

Rollback: hentikan pemrosesan checkout/provider lebih dulu melalui kontrol aplikasi yang tersedia, backup database, lalu gunakan rollback migration yang telah direview hanya bila tidak ada data turunan di tabel yang akan dihapus. Jangan rollback/drop `btn_payment_events`, VA, audit, atau Finance rows setelah data riil masuk tanpa rencana pemulihan dan rekonsiliasi khusus. Migration `previous_state_encrypted` dapat dihapus hanya jika belum ada data Update yang perlu diaudit. Jangan gunakan `migrate:fresh` pada database aplikasi.

## Blocker dan pertanyaan BTN/PIC

Satu daftar blocker yang memerlukan jawaban BTN sebelum inbound/settlement live:

1. Siapa pemilik/issuer inbound OAuth token, credential/key untuk signature verification, algoritma dan string-to-sign persis?
2. Signature header/body canonicalization, timestamp window, timezone, replay cache/nonce, rotasi key, dan respons untuk signature/timestamp invalid?
3. ACK schema, response code, timeout, retry/backoff bank, event ordering, delivery guarantees, serta perilaku duplikasi dan conflicting duplicate?
4. Identifier pembayaran yang stabil/unik dan field yang authoritative untuk mencocokkan transaksi; batas dan format aktual field pada contoh callback?
5. Semantik `paidAmount`, `totalAmount`, biaya/fee, potongan, pajak, over/underpayment, partial payment, dan pembulatan; apakah total amount harus sama dengan outstanding invoice?
6. Mengapa Create DEV mengembalikan `4002702 Invalid Mandatory Field additionalInfo paymentCode`, sementara PDF menyebut `paymentCode` optional? Apa nilai/aturan resmi merchant yang harus dipakai, tanpa kode tebakan?
7. Untuk Status, service code tabel dan response code sample berbeda; minta daftar response code dan pemetaan penuh `paymentFlagStatus`, termasuk status final/lunas.
8. Apakah Update VA dapat diproses bersamaan dengan pembayaran eksternal, dan bagaimana BTN mengurutkan/menjamin hasilnya?
9. Konfirmasi merchant settlement routing: `currentAccountNo`, default Giro, merchant provisioning, fee, dan perbedaan Dedicated Binna Banua versus LTS SaaS Multi Tenant.

Sebelum jawaban diberikan, callback tetap fail-closed dan Status tidak dianggap sebagai settlement proof.

## Penutupan Phase 04B.5 — verifikasi lokal 2026-10-18

- **Finance History:** resource `FinancePaymentResource` sekarang mendeklarasikan grouping berdasarkan `financeBill.student.name`, dibuat collapsible, dan menyembunyikan pengaturan grouping. Perilaku ini sesuai dengan assertion `FinancePaymentHistoryTest` serta pola tabel Payment Attempts. Regression telah diperbaiki pada resource; assertion tidak dilemahkan.
- **Regression test:** suite terfokus akhir menghasilkan **173 passed, 1 skipped, 0 failed (1.139 assertions)**. Suite kwitansi Finance terpisah menghasilkan **2 passed, 0 skipped, 0 failed (5 assertions)**. Skip tetap ada pada test CHECK E.164 yang hanya dijalankan pada PostgreSQL terisolasi. Kegagalan sementara Marketplace yang ditemukan sebelum hasil akhir berasal dari fixture dua `AgeClass` yang memilih umur acak sama; fixture kini menetapkan umur unik 12 dan 13, tanpa mengubah aturan aplikasi.
- **API:** Student Billing REST/PWA mock tests lulus; kontrak response dan route tidak diubah pada penutupan ini.
- **BTN lifecycle dan payment event:** Create/Inquiry/Update/Status mock lifecycle dan pemrosesan event internal lulus pada suite terfokus. Tidak ada BTN request atau transaksi nyata dalam verifikasi ini.
- **PostgreSQL concurrency:** bukti suite terisolasi sebelumnya tetap **23 passed (137 assertions)**, mencakup VA lifecycle, payment-event settlement/duplikasi, phone registry, dan checkout/payment-attempt concurrency. Tidak dijalankan ulang karena perubahan penutupan ini hanya menyentuh konfigurasi grouping tabel dan data fixture test; tidak menyentuh lock, transaksi, posting, atau settlement.
- **Static analysis/style:** Pint lulus. PHPStan level 8 pada seluruh `app/` saat ini melaporkan **1.953 diagnostic**; hasilnya tetap gagal. Tidak ada suppression atau perubahan konfigurasi. Rincian closure terbaru dicatat di bagian **Static analysis closure** di bawah. `git diff --check` lulus; output hanya berisi peringatan normalisasi CRLF pada working tree Windows.
- **Migration readiness:** tidak ada migration atau database aplikasi yang dijalankan pada penutupan ini. Source migration Phase 04B tersedia di repository, tetapi status penerapan schema target belum diverifikasi dalam langkah penutupan ini; lakukan pemeriksaan backup/environment dan `migrate:status` melalui prosedur deployment sebelum rilis.
- **Status lokal:** **PASS untuk functional backend regression berbasis mock yang tercakup di atas.** Penutupan Phase 04B.5 belum memenuhi seluruh kriteria final karena PHPStan seluruh `app/` masih melaporkan 1.000+ error; target resource yang berubah sendiri lulus.
- **Status BTN DEV:** **NO-GO untuk alur VA end-to-end yang dikonfirmasi bank.** Bukti sebelumnya hanya token DEV berhasil; Create VA dummy ditolak `4002702` karena perbedaan paymentCode antara kontrak PDF (optional) dan validasi DEV. Tidak ada percobaan ulang.
- **Status production:** **NO-GO.** Inbound authenticator tetap fail-closed dan belum ada bukti autentikasi callback/settlement production.

Blocker bank yang masih memerlukan kontrak/konfirmasi tertulis: aturan paymentCode merchant walau PDF menyebut optional; kontrak signature/token inbound dan anti-replay; ACK/retry/idempotency serta identifier event; pemetaan final status; semantik jumlah/fee/partial payment; race Update VA dengan pembayaran; dan provisioning/settlement routing merchant.

## Status pengujian dan kesiapan

Komponen yang telah memiliki implementasi dan mock/local tests: PWA Student billing, BTN OAuth/RSA/HMAC client, VA Create/Inquiry/Update/Status lifecycle, phone registry, payment event ledger/processor, Finance posting adapter, reconciliation report, dan PostgreSQL locking. Status DEV bank verification hanya berlaku untuk smoke test token yang sebelumnya tercatat; tidak ada klaim Create VA/Status/callback DEV berhasil. Production enablement tidak dibuktikan oleh test lokal.

Handoff berikutnya adalah **Phase 04B.3B inbound contract implementation**, dimulai setelah BTN menyerahkan spesifikasi inbound autentikasi, signature, anti-replay, ACK, dan event identifier yang otoritatif. Sampai itu tersedia: **NO-GO untuk callback publik, automatic live settlement, dan production enablement**.

## Static analysis closure — 2026-10-18

PHPStan dijalankan dengan konfigurasi existing `phpstan.neon` (level 8, seluruh `app/`): **1.953 diagnostic; exit 1**. Tidak ada file baseline/ignore atau perubahan konfigurasi.

Perbandingan terhadap working tree menunjukkan:

- **1.866 diagnostic** berada pada source file yang tidak berubah menurut `git status`.
- **87 diagnostic** berada pada file source yang berubah: `TenantProfile.php` (37), `Student.php` (16), `Tenant.php` (11), `StudentPwaEndpoints.php` (11), `Employee.php` (6), `StudentGuardian.php` (3), dan `HealthPartner.php` (3).
- File `StudentPwaEndpoints.php` memiliki 11 diagnostic pada endpoint dokumen, sesi latihan/absensi, achievement, dan report. Baris tersebut tidak berada pada tambahan Student Billing BTN di diff; bagian BTN pada file yang sama tidak lagi memiliki diagnostic.
- File Finance yang disentuh untuk settlement/posting/history tidak memiliki diagnostic. Satu diagnostic Finance yang tersisa pada `CancelFinanceBill.php` berada di file yang tidak berubah pada working tree.
- Di luar hitungan tersebut, dua diagnostic generics `HasFactory` pada model baru `CanonicalIdentity` dan `IdentityPhone` berhasil diperbaiki. Mereka tidak lagi muncul pada hasil terbaru.

Lima diagnostic yang dikoreksi selama closure: perbandingan status operasi BTN menggunakan enum `BtnVaOperationStatus::Rejected`; refresh invoice memakai `refresh()` agar tipe FinanceBill non-null; agregat `withSum` dibaca melalui `getAttribute()`; serta anotasi factory generik pada `CanonicalIdentity` dan `IdentityPhone`. Source diagnostic sebelumnya berkurang dari 1.958 menjadi 1.953.

**Baseline:** Git diff memverifikasi 11 diagnostic PWA tersisa berada pada kode endpoint yang tidak ditambahkan oleh integrasi BTN; file Finance `CancelFinanceBill.php` juga tidak berubah. Percobaan membuat worktree pembanding HEAD ditolak oleh kebijakan eksekusi. Karena PHPStan belum berhasil dijalankan terhadap checkout HEAD yang terisolasi, 1.866 diagnostic pada file yang tidak berubah dicatat sebagai **kemungkinan baseline**, bukan seluruhnya diklaim terbukti baseline. Diagnostic pada file Tenant/phone/profile yang berubah dari fase lebih lama tetap menjadi debt yang asalnya belum dipastikan pada closure ini.

**PHPStan terarah:** seluruh hasil run full mencakup file BTN dan Finance yang diminta. Tidak ada diagnostic tersisa pada BTN SNAP client/signers, VA lifecycle, payment event processor, Finance settlement adapter, posting service, reconciliation, `FinancePaymentResource`, `FinancePaymentAttemptResource`, atau file Finance model yang disentuh. PWA controller memiliki 11 diagnostic lama di endpoint lain sebagaimana dirinci di atas.

Setelah perbaikan aplikasi, regression terfokus menghasilkan **61 passed (517 assertions)** untuk Finance API, Student BTN Billing API, BTN payment events, dan VA lifecycle. Phone Registry regression menghasilkan **32 passed, 1 skipped (143 assertions)**; skip adalah CHECK E.164 yang khusus diverifikasi di PostgreSQL. Sebelumnya seluruh suite Phase 04B.5 menghasilkan **173 passed, 1 skipped, 0 failed**. Bukti PostgreSQL terisolasi **23 passed (137 assertions)** tetap berlaku; perubahan closure tidak mengubah transaksi atau locking. Pint passed. Full `git diff --check` passed dengan peringatan CRLF Windows.

**Status kualitas:** implementasi BTN/Finance yang menjadi fokus bebas diagnostic pada full analysis, tetapi **PHPStan repository belum PASS** karena 1.953 diagnostic tetap terlapor. Local functional backend tetap terverifikasi oleh test di atas; status static-quality closure adalah **belum selesai**, tanpa klaim full repository pass.

## Handoff Phase 04B.3B — 2026-10-18

- Callback root routes now exist at `POST /snap/v1/transfer-va/inquiry` and `POST /snap/v1/transfer-va/payment`. Inquiry only reads a unique active VA plus its payable Finance bill. Payment delegates to the existing BTN payment event processor and Finance posting adapter; only a confirmed processed event receives success ACK, and duplicate processed events reuse the existing effect.
- Local synthetic-auth tests cover Inquiry response/no Finance effects and Payment success/idempotent duplicate. Production authenticators still resolve to unavailable fail-closed services; endpoint auth errors use v2.04 examples. Actual BTN callback requests cannot currently reveal invoices or reach Finance.
- The v2.04 PDF does not prove inbound bearer-token issuance, callback key/secret ownership, token-to-merchant binding, signed raw-body canonicalization, timestamp/replay rules, required callback headers, or ACK/retry semantics. Obtain those details from BTN before replacing unavailable authenticators or enabling DEV/UAT callback delivery. Do not reuse outbound credentials by inference.
- BTN DEV callback compatibility and production activation remain **NO-GO**. Local route tests are not bank compatibility evidence. No live request, payment, credential change, or operational database mutation was performed in this phase.
# Addendum: Inquiry VA payment refresh (19 Okt 2026)

- Inbound `POST /snap/v1/transfer-va/inquiry` now records the bank-provided `inquiryRequestId` with merchant/mode, tenant, VA account, invoice, payment attempt when present, customer number, VA number, and the account `trxId` snapshot. Repeated identical Inquiry callbacks are idempotent; reuse of a scoped identifier for conflicting account data is rejected.
- Inbound `POST /snap/v1/transfer-va/payment` continues through the existing `BtnPaymentEventProcessor`. After the event is matched and processed, the actual `paymentRequestId` is associated with an Inquiry only when merchant, partner service, tenant, VA, customer, transaction, invoice, and attempt context match. Payment event duplicate controls and Finance settlement protections remain in the existing processor.
- Outbound `POST /snap/v1/transfer-va/status` remains available for transaction-specific queries but requires a valid `inquiryRequestId`; this identifier path is separate from Student pay refresh.
- A later request to the Student pay API now calls outbound `POST /snap/v1/transfer-va/inquiry-va` with the exact stored `trxId`, merchant service ID and VA identity. The request left-pads `partnerServiceId` to 8 characters and `virtualAccountNo` to 19 characters per the Inquiry VA table. This path does not require callback IDs.
- BTN PIC confirmation shared by the user on 2026-10-19: compare `virtualAccountData.paidBill` with `virtualAccountData.totalAmount.value`; exact equality means fully paid and `paidBill="0"` means unpaid. On exact full equality, the application locks the associated VA, invoice and pending BTN payment attempt, validates the identifiers and amount, then posts a Finance payment through `FinancePaymentPostingService`. This updates payment history, attempt status and invoice status atomically. Missing, malformed, partial, overpaid or mismatched amounts do not settle Finance.
- Inquiry VA responses are encrypted in the lifecycle operation record. Repeated calls use distinct Idempotency-Key values, while replaying a key reuses its prior operation. An unresolved earlier Inquiry VA operation blocks a new request until reconciled.
- The additive `btn_va_inquiries` table remains for inbound callback/status support, but is not required for this Student pay refresh. Callback authenticators remain fail-closed. Local HTTP tests use a fake BTN response and do not count as a live BTN DEV compatibility test.

## Validation for this addendum

Run the focused callback, lifecycle, and Student Billing test suites after this change. No production activation is implied: BTN callback authentication remains unconfigured, so external callbacks still receive the fail-closed auth response.

