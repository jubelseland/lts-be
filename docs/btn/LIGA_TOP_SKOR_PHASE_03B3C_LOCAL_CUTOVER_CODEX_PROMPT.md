# Liga Top Skor — Phase 03B.3C: LOCAL Phone Registry Cutover & Activation

## ROLE
You are a Senior Laravel Backend Engineer, PostgreSQL Engineer, and QA Engineer working in the actual existing `liga-top-skor-be` repository. Do the work, not another architecture-only report. Explain the result in Indonesian.

## AUTHORIZATION AND EXACT SCOPE
The project owner explicitly authorizes modifying, normalizing, replacing, seeding, and backfilling **DUMMY PHONE DATA IN A VERIFIED LOCAL DEVELOPMENT DATABASE**. They also authorize adjusting unapplied phone-registry migrations and rerunning migrations on a verified local disposable database when needed.

**This authorization DOES NOT apply to staging, production, remote databases, real customer records, real payment data, or shared databases.** The presence of `APP_ENV=local` alone does not prove the connected database is local. Before any write, inspect the configured connection, database host, database name, and environment without printing credentials. If the target is remote, shared, or cannot be conclusively identified as disposable local development: STOP; do not mutate it. Do not ask for confirmation just because three dummy phones lack region: the owner approves interpreting these specific historical local dummy numbers with region `ID`.

### Previously completed
- Phase 03A: `giggsey/libphonenumber-for-php` v9.0.41, E.164 normalizer, separate BTN customerNo eligibility, read-only phone audit.
- Phase 03B.1: `canonical_identities`, `identity_phones`, UUID references, `PhoneClaimService`.
- Phase 03B.2: PostgreSQL tests of initial registry/concurrency, backfill planner; historical number protection changed to unique `identity_phones.phone_e164` across all statuses.
- Phase 03B.2.1: `tenants.phone` (organization's official number) deliberately separate from `tenants.admin_contacts` (individual administrators). No automatic copy.
- Phase 03B.3A: `SyncsPhoneRegistry`, `PhoneRegistryWriter`, `TenantAdminContactPhoneWriter`, stable contact IDs, `tenant_admin_contact_phones`, flag `PHONE_REGISTRY_WRITES_ENABLED` default OFF.
- Phase 03B.3B: read-only preflight, 3 local dummy phone values without country region; PostgreSQL-specific test database unavailable during last session; flag OFF and no application migration/backfill yet.

Do not trust these claims blindly: verify relevant source, migration status, and test output. Do not repeat already completed work without a concrete reason.

## AUTHORITATIVE REFERENCES
Read local repository sources and (if present):
- `docs/btn/LIGA_TOP_SKOR_BTN_SNAP_VA_CONTRACT_v2.04.md`
- Phase 03A through Phase 03B.3A relevant implementation files
- `app/Services/PhoneNumberNormalizer.php`
- `app/Services/PhoneClaimService.php`
- `app/Services/PhoneRegistryWriter.php`
- `app/Services/TenantAdminContactPhoneWriter.php`
- `app/Models/Concerns/SyncsPhoneRegistry.php`
- `app/Services/PhoneBackfillPlanner.php` and related source reader
- Existing phone-registry migrations, models, Artisan commands, tests

Do not invent files, APIs, or migrations that do not exist. The BTN Markdown is a business reference, NOT authorization to call BTN APIs.

## DEFINITIVE BUSINESS RULES
1. E.164 phone uniqueness is GLOBAL across different identities, countries, tenants, and all phone-owning entities; it is enforced by the PostgreSQL database, not only Laravel validation.
2. `tenants.phone` belongs to the **Tenant organization**, used in the future as the Tenant SaaS VA identity. `tenants.admin_contacts[*].phone` belongs to **distinct individual contacts**; they are NOT mirrored tenant phones, even if old code previously copied them.
3. Student phone belongs to Student; Employee phone to Employee; Coach phone is Employee phone. Guardian and HealthPartner ownership must remain distinct unless actual evidence proves a shared owner.
4. A User/Student/Employee proven to represent the SAME person may share one canonical identity; never merge based on a matching number or similar name alone.
5. International E.164 phone numbers remain supported. Only historical local dummy phones in this verified local database may use operator-approved parsing region `ID`. Do not hardcode `ID` for every future foreign number.
6. Historical phone claims remain unique/reserved and must not silently be reassigned to another identity. Do not delete history just to pass a uniqueness test.
7. BTN's 12-digit `customerNo` eligibility remains a separate layer from E.164. Do not mutilate international numbers to fit VA format.
8. Existing Finance, invoices, offline payments, SaaS logic, Filament permissions, and PWA response contracts must remain unchanged.
9. Single-tenant Binna Banua and multi-tenant LTS payment routing are deferred to Phase 04A and later; do not implement BTN client or mode switch now.

## TASK 1 — POSITIVELY VERIFY LOCAL TARGET BEFORE MUTATION
- Verify the repository's actual Git branch/worktree status and identify existing changes from earlier phases.
- Identify Laravel connection driver, host, port, database name, and APP_ENV safely; do not display .env secrets.
- Prove the target database is local and disposable, and not a staging/production/shared database. Localhost host + known developer database + local-only environment, or isolated local Docker Postgres, must be verified together.
- Determine migration status and existing row counts relevant to phone sources.
- Preserve unrelated untracked files, particularly `storage/keys/` and `docs/btn/`; NEVER commit private keys.
- Capture a targeted local backup if practical; document whether it succeeded. In case of doubt about the target, STOP before any write.

## TASK 2 — PLAN AND FIX LOCAL DUMMY PHONE DATA
- Read the three currently ambiguous phone records through the established audit/planner: two Employee, one Student. They are authorized as Indonesian-region (`ID`) dummy records for this local cutover.
- Parse using the installed library; compare **full canonical values internally**, without displaying full phone numbers in ordinary output.
- If valid and unique after normalizing, retain their semantic numbers and backfill registry.
- If invalid, duplicate across distinct owners, or ambiguous after explicit `ID` context, replace ONLY the affected dummy values with clearly documented, unique, libphonenumber-valid Indonesian dummy test fixtures. Validate each candidate via the library and compare against every canonical claim and source first. Do not make up arbitrary invalid-looking numbers or truncate them.
- Record a masked before/after summary of changed dummy values.
- Do not alter real financial amounts, students' identity information unrelated to phone, tenant ownership, Finance data, or unrelated application data.
- Do not automatically merge identities for coinciding dummy numbers; resolve by giving distinct owners distinct valid dummy phone numbers where necessary.

## TASK 3 — REGISTRY / MIGRATIONS ON LOCAL DEVELOPMENT ONLY
- Inspect phone-related migration files and `php artisan migrate:status`.
- If unapplied locally, fix verified defects in the existing migrations safely and apply them in order. If a migration is already applied or could have run in shared environments, prefer a NEW additive corrective migration instead of rewriting historical migration behavior.
- Migrate the registry, nullable canonical identity owner references, and `tenant_admin_contact_phones` mapping.
- Use `php artisan migrate` first to preserve existing local dummy data so backfill can be verified.
- `php artisan migrate:fresh` is permitted **only if necessary**, once the database is conclusively proven isolated and disposable local dev; explain why a fresh migration is needed, inventory/backup local dummy data if needed, and reseed as appropriate. Do not run migrate:fresh on an uncertain target.
- Validate actual PostgreSQL constraints, UUID relationships, global E.164 unique index, protected historical claims, and restrict-on-delete behavior.

## TASK 4 — IMPLEMENT AND RUN IDEMPOTENT LOCAL BACKFILL
- Reuse existing planner/claim services and add a dedicated guarded local-only `phones:backfill-local` command (or equivalent explicit local command) if none exists.
- Require both verified local environment and an explicit `--apply` flag for data writes. Default must be DRY RUN. The command must refuse staging/production and unknown remote connections even if invoked with `--apply`.
- Allow an explicit region `ID` selection scoped to these local dummy records; do not introduce a global automatic country assumption.
- For Tenant, create/use the organization identity; for each distinct admin contact use a separate person identity linked by stable `contact_id`. Keep `tenants.phone` independent of contacts.
- For Student/Employee linked by proven `user_id`, apply canonical identity sharing only when actual relationships make it safe; report unresolved conflicts, do not merge by name.
- Coach uses linked Employee claim; Guardian/HealthPartner get appropriately distinct identities unless source evidence proves otherwise.
- Maintain original phone fields and JSON contact compatibility unless a specific dummy edit is needed; do not remove legacy columns yet.
- Make backfill idempotent, transactional, restartable, and observable with masked diagnostics; backfill running twice must not double identities, claims, or contacts.
- Validate foreign keys and exact source-to-registry coverage after execution; no nonempty valid phone source may remain unmapped.

## TASK 5 — FIX VERIFIED WRITE-PATH BYPASS / CONCURRENCY ISSUES
- Before enabling the feature flag, inspect `SyncsPhoneRegistry`, Eloquent save lifecycle, registry writer, legacy direct updates, imports, admin contact JSON writer, and null-to-value / value-to-null updates.
- Ensure registry claim and owner save are atomic for every covered Eloquent path. Test rollback when claim fails.
- Address races where two concurrent requests try to create separate canonical identities for one legacy owner with `canonical_identity_id=null`; implement safe locking/retry if demonstrated.
- Ensure import conflicts are surfaced safely; all-or-nothing batch behavior is acceptable if documented and tested.
- Any uncovered active phone write path must be fixed or explicitly blocked before turning the flag ON. A raw SQL bypass cannot be declared safe just because model hooks exist.
- Preserve existing external PWA request/response contracts and Finance actions.

## TASK 6 — POSTGRESQL INTEGRATION AND CONCURRENCY TESTS
- Use a dedicated isolated PostgreSQL test database/container if needed. Last preflight reported PostgreSQL test port 55432 unavailable; you may start a LOCAL disposable test container, but never connect destructively to a remote/shared database.
- Run migrations and real concurrent transactions against PostgreSQL, not SQLite, for:
  a. same E.164 claimed by distinct identities;
  b. concurrent `changePrimary` operations for the same identity;
  c. competing claims by Tenant and admin contact;
  d. concurrent updates to the same legacy owner initially lacking identity;
  e. claim failure rolling back owner phone and identity reference;
  f. historical claims remaining unique even when status is released;
  g. duplicate second local backfill run creating no new duplicates.
- If a reliable isolated PostgreSQL test environment cannot be created, do not assert these tests passed; report the blocker and do not declare cutover fully ready.

## TASK 7 — ACTIVATE LOCAL REGISTRY AND RUN SMOKE TESTS
Only after local migration/backfill/coverage/concurrency tests succeed:
- Enable `PHONE_REGISTRY_WRITES_ENABLED=true` **for the verified local app environment only**.
- Rebuild Laravel config cache or clear it as appropriate; restart locally-running queues/Octane/workers so they actually load the same configuration.
- Exercise actual local models/entrypoints with positive and negative cases: Student, Tenant official phone, Tenant admin contact, Employee/Coach, Guardian, HealthPartner, and imports where possible.
- Verify equivalent `08`, `62`, and `+62` forms map to one E.164; verify international `+1` and `+44` equivalence with valid fixtures; verify a second DIFFERENT identity claiming same phone is rejected.
- Verify admin contact reorder/edit never overwrites `tenants.phone` and does not create new identities for the same stable contact ID.
- Verify phone change reserves the old number safely, primary changes correctly, and no VA integration is accidentally triggered.
- Ensure local PWA responses, offline Finance behavior, and permissions are unchanged.
- If smoke tests fail, leave the system in a safe disabled/write-blocked state until corrected rather than pretending activation succeeded.

## TASK 8 — REGRESSIONS AND REPORT
- Run focused tests, Pint, PHPStan for changed files, and `git diff --check`.
- Known historical unrelated test failures may include username punctuation expectations, Coach active team response, and Finance history test. Re-run to classify; do not alter unrelated business logic merely to make tests green.
- Before finishing, show `git status --short`, schema/migration status, backfill audit totals, and **actual local flag effective value** (without dumping sensitive environment variables).
- Report in Indonesian:
  1. Verified exact local DB target and backup status (no passwords)
  2. Migration actions run; whether `migrate:fresh` was used and why
  3. Before/after masked phone data and records updated
  4. Backfill identity/claim/contact counts and conflicts
  5. Test commands and actual PostgreSQL concurrency results
  6. Write-path coverage and remaining bypasses
  7. Effective local feature flag and smoke-test results
  8. Files changed and unrelated regressions
  9. Explicit GO/NO-GO for **local-only** registry activation
  10. Remaining steps before staging/production and Phase 04A

## ABSOLUTE RESTRICTIONS
- NO staging, production, remote, or shared DB writes/reset.
- NO external BTN API calls, credential changes, switching deployment modes, subscription finance implementation, or VA provisioning.
- NO leaking secrets, private keys, full phone values, or arbitrary personal information in reports.
- NO deleting unrelated data/files or editing Finance/Filament/PWA business behavior outside the minimal scoped phone integration.
- NO automatically advancing to Phase 04A.

## DONE WHEN
The verified disposable local PostgreSQL database has the registry migrated, local dummy phone data normalized/corrected and backfilled, every source owner mapped, real PostgreSQL concurrency tested, `PHONE_REGISTRY_WRITES_ENABLED` effectively ON on the local instance, smoke tests pass, and no unrelated Finance/PWA behavior was changed. If any gate fails, stop safely, report the precise blocker, and do not claim DONE.
