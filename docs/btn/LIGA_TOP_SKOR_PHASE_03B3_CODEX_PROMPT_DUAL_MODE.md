# Liga Top Skor — Phase 03B.3A: Global Phone Write-Path Integration (Dual-Mode Aware)

**Mode:** Controlled implementation, code and tests only. **Do not apply production/application migrations or backfill.**
**Starting point:** Phase 03A, 03B.1, 03B.2, and 03B.2.1 were reported complete by Codex; BTN contract internally revised to v2.1 (bank PDF still v2.04). Confirm each claim in the actual repository.
**Authoritative curated bank/product reference:** `docs/btn/LIGA_TOP_SKOR_BTN_SNAP_VA_CONTRACT_v2.04.md` (replace its contents with the revised dual-mode contract before running this prompt).

## ROLE / GOAL

Act as a Senior Laravel 13 / Filament 5 / PostgreSQL Backend Engineer. Integrate the existing E.164 phone registry into **all proven production phone-writing paths** while preserving existing contracts. Prepare a documented, separately approved cutover/backfill; do **not** activate a half-migrated installation.

Keep the design compatible with BOTH future deployment modes:
- `dedicated_tenant`: the dedicated SSB organization owns `tenants.phone`; no subscription VA is required.
- `saas_multi_tenant`: each Tenant organization owns `tenants.phone`, which will be used to derive its **SaaS payer VA**; Students own their phone numbers and use them for student invoices.

**DO NOT create the operational-mode switch or BTN bank routes in this phase.** Those are in Phase 04A.

## Mandatory verified requirements

1. Phone numbers are **UNIQUE globally** across all distinct identities/tenants/countries, independently of input formatting. Normalize with the existing `giggsey/libphonenumber-for-php` 9.0.41 service to E.164.
2. The registry (`canonical_identities`, `identity_phones`, nullable `canonical_identity_id` on actual phone owners) and `PhoneClaimService` already exist per prior report. Verify actual files/interfaces/constraints before modifying them; do not rebuild them.
3. The PostgreSQL 16.15 isolated tests reportedly passed (31 tests, 178 assertions, including real concurrency). Don't waste time rerunning unrelated architecture audits; add focused tests for the integration you implement.
4. **`tenants.phone` is the official ORGANIZATION phone**, not a copy of the first contact. **`tenants.admin_contacts` are distinct CONTACT PEOPLE**, not automatic aliases. Phase 03B.2.1 removed automatic copying; PRESERVE this behavior.
5. Do not merge a Tenant organization with its admin; do not merge two Guardians, Student and Guardian, or HealthPartner contacts merely based on equal phone/name. Conflicts between distinct owners must be explicit and safely rejected.
6. A Student and Employee may share a canonical identity ONLY if actual relationships explicitly prove the same person; never infer it from a coinciding number. A Coach's phone belongs to the Employee profile.
7. Existing E.164 registry currently does not globally protect **legacy write paths**; do not report full global enforcement until every path is cut over and existing records reconciled.
8. Exactly three legacy nonempty local-format phone values were found in the earlier read-only preview without country region context. Do not assume those values are Indonesian. Require user-approved parsing context/owner resolution for their backfill.
9. `tenant.phone` may be E.164-valid but ineligible for BTN 12-digit customerNo: permit registration/profile saving; block only the future specific BTN VA checkout. Do not silently modify numbers to fit bank format.
10. No bank-account verification workflows, BTN provider operations, subscription invoice creation or routing mode switching in this phase. Future optional BTN account-check is roadmap-only, never a prerequisite to store the Giro. Do not implement Tenant Giro UI in this phone-only phase.

## TASK A — Inspect and enumerate ALL write paths

Review the real code, including actual routes/actions/models/resources/tests. Previous review identified:

- Tenant profile (`TenantProfile.php`), platform Tenant CRUD, Tenant model; independent `tenants.phone` and `admin_contacts` JSON.
- Student Filament create/edit, account creation, registration action, Student PWA profile API, Student import.
- Employee Filament create/edit, Employee PWA, Coach PWA (writing Employee), Employee import.
- StudentGuardian Filament relation manager and API service.
- HealthPartner Filament/admin and all its callers.
- Any factories, seeders, jobs, observers, general `update()` / `fill()` paths, bulk imports, administrative interfaces or model-level writes that can bypass the service.
- Special read-only synthetic PWA `admin-contacts` fallback: when admin contacts are empty, existing API may display `tenants.phone` as a synthetic record. This is a backwards-compatibility view ONLY and MUST NOT be treated as a different real admin phone claim.

Produce a short internal inventory before editing. Search for actual `phone`, `no_telp`, `telepon`, `admin_contacts` assignments. No invented file paths.

## TASK B — Central registry-backed persistence

- Reuse/extend `PhoneClaimService` and `PhoneNumberNormalizer`, not parallel parsers. Ensure every changing phone write is in a transaction with its real profile, identity and registry claim, and conflicts become consistent user-facing domain/validation failures.
- For a new identity create a canonical identity when authorized, and claim its E.164. For existing identity reuse its linked canonical identity. Never duplicate a claim for mirrored profile of the **same verified owner**.
- Phone changes must protect old claims/histories. Do not release or reassign old numbers automatically; leave an explicit documented reserved/historical policy compatible with future VA generations.
- Handle null, unchanged, duplicate same-identity input, invalid local/international, malformed, shared-input and cross-tenant conflicts. Never swallow PostgreSQL unique violations or expose raw SQL/complete phone values in errors.
- Region: `+` international number self-describes country; national format requires explicit configured/confirmed input region. For Indonesian-only form whose business context is explicitly established as ID, provide a documented default `ID` region in that form/service. Do not infer nationality or assume all existing records are ID.
- For admin contacts JSON: each distinct contact must receive its own attributable claim/ownership mapping. If the current JSON structure has **no stable identity**, DO NOT arbitrarily generate/rotate canonical IDs on every array reorder or edit; design stable contact IDs or a carefully justified contact table/mapping with additive migration subject to test approval. Preserve read/API shape. Do not create duplicate claims for an unchanged contact on reorder.
- For existing unbackfilled records, do not transparently bypass registry in a way that allows duplicate claims. Use a guarded/not-ready error or a separately approved cutover mechanism; do not quietly discard user edits.

## TASK C — Compatibility and staged rollout

- Keep API response/request schema unchanged where possible; use server-side normalization without leaking internal identity tables.
- Preserve existing student/employee/guardian/tenant permissions, tenant scoping, manual Finance payment workflows, Filament navigation and PWA endpoints.
- Introduce migration/feature guards default OFF until a verified full backfill/cutover; guard MUST NOT allow legacy instance writes to escape registry enforcement once ON.
- Distinguish **code integrated** from **production activated**. Include a concrete method to avoid mixed old/new worker deployments (write freeze or a proven compatibility layer). Record initial registry baseline and run compare audit in preview-only mode.
- Implement the backfill executor ONLY if separately authorized. This phase is **NOT** authorized to apply data changes or activate the feature on connected DBs.

## TASK D — Focused tests and proof

Create tests for every affected real write path, with permission checks and DB rollback behavior: Student / Employee / Coach / Guardian / HealthPartner / Tenant official phone / Tenant admin contacts / platform Tenant CRUD / import / relevant PWA. Verify:

- Equivalent `08`/`62`/`+62` when explicit Indonesian region is valid; +33/+44/+1 international where valid.
- Tenant official phone cannot be overwritten when admin contacts add/delete/reorder/change.
- Two distinct admin contacts cannot claim the same number unless explicitly the same proven person; Tenant organization and admin same phone is a conflict, not mirror.
- Synthetic admin-contact API fallback does not create a claim.
- Same verified owner uses the same canonical identity on legitimate profile mirrors.
- Import row conflicts do not corrupt earlier accepted rows or skip violations silently.
- Concurrent conflicting claims fail safely at PostgreSQL constraint layer; rely on existing isolated PG tests for underlying registry and add integration tests as needed.
- A valid E.164 international number does not have to produce BTN 12-digit customerNo.
- No payment/finance regression is introduced.

Use isolated test DB. Run relevant tests, Pint, scoped PHPStan as supported, and report unrelated existing test failures separately.

## Hard constraints

- Never run application/staging/production migrations or backfill; never modify existing application phone data.
- Do not change or access actual `.env` values, `storage/keys`, BTN secret files, or credentials.
- Do not call BTN API; do not create bank account, merchant, VA, mode settings or subscription tables.
- Do not modify Finance, subscription or unrelated frontend.
- Do not invent identity ownership or auto-fix conflicts based only on matching values.
- Do not hide implementation failures by silently falling back to legacy phone-only writes.
- Do not automatically proceed to cutover/Phase 04A.

## Required Indonesian report

1. Verified paths and line references.
2. Changed files and why.
3. What paths now use canonical registry and what paths remain uncovered.
4. Contact identity/stability solution and backward compatibility.
5. Feature/cutover guard behavior, default OFF and how fail-closed works.
6. Tests executed and actual results, including isolated PG where applicable.
7. Preview of unresolved phone/region/identity conflicts with masked values only.
8. Exact proposed DBA/deployment instructions for **Phase 03B.3B**, requiring explicit approval, including 3 ambiguous original numbers.
9. Explicit **GO/NO-GO** for production activation.

**DONE:** code prepared and tested, data unchanged, global write-path uniqueness **NOT CLAIMED ACTIVE** until approved backfill/cutover. STOP.

## Phase handoff

Do NOT start Phase 04A before reviewing 03B.3A results. Phase 04A will store a multi-tenant BTN Giro immediately with no internal verification, while the BTN account lookup, if provided later by the bank, remains a separate OPTIONAL feature. Phone registry work must not implement it.
