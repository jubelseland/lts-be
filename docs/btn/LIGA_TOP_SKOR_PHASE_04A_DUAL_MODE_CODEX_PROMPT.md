# Liga Top Skor — Phase 04A: Dual Deployment Mode and Safe BTN Receiving-Account Routing

**Work phase:** Implement mode foundation, settings UI, IMMEDIATELY saved tenant Giro (NO lookup/verification/approval), and deterministic route-selection policy, **WITHOUT sending BTN requests or switching an active production installation**. This follows successfully completed local Phone Registry Phase 03B.3C.

> **Entry criteria as reported 16 Oct 2026:** Phase 03B.3C local `ssb` cutover is complete; all four registry migrations Ran; 3 phone claims linked; `PHONE_REGISTRY_WRITES_ENABLED=true` locally; isolated PostgreSQL concurrency tests reported 8 passed/32 assertions. Re-check in the repository/runtime before editing. This permits a local Phase 04A implementation only, NOT BTN transactions or remote/staging/production changes. Never backfill phones again unless the verified repo state requires and a separate approval is given.

## ROLE AND PRIMARY GOAL

Act as a Senior Laravel 13, Filament 5, PostgreSQL, Payment Architect. Reuse existing dashboard, APIs and Finance modules. Add one application-wide operational mode with a Platform Owner sidebar action, and safe payment-route resolution that supports two bank credential ownership models from the **same codebase**.

Read `docs/btn/LIGA_TOP_SKOR_BTN_SNAP_VA_CONTRACT_v2.04.md` **completely, especially Section 1A**. This is the curated implementation contract; do not require the original BTN PDF, do not invent any bank behavior missing from that reference, and verify existing repository code before adding schema or classes.

## CONFIRMED BANK AND BUSINESS FACTS

- `[BTN-PDF]` Create/Update VA `additionalInfo.currentAccountNo`: OPTIONAL String max 16, "Nomor Giro Tujuan".
- `[BTN-SENIOR]` According to the user's senior BTN contact, each provisioned credential maps to a default beneficiary account. Dedicated Binna Banua credential defaults to Binna Banua. Future LTS/Jubelse credential defaults to Jubelse.
- Do not pretend the PDF alone proves the default account mapping; it is bank-staff-reported merchant provisioning. Check actual credential configuration in non-secret metadata before payment activation.
- `[BTN-SENIOR / LTS-DECISION]` LTS Student VA uses the Tenant’s SAVED BTN Giro as `currentAccountNo`, and BTN judges the actual destination during Create/Update. **No pre-check, verification flag or preapproval to save a Giro.** `[UNCONFIRMED]` Actual multi-destination settlement on this Jubelse merchant still needs DEV/UAT evidence before real payments; bank PDF optional field alone is not proof.
- Payer VA format: customer-facing 17 digits = partnerServicePrefix (5) + 12-digit payer phone-based customerNo; E.164 global storage is separate from bank customerNo eligibility.
- `tenants.phone` is an independent Tenant organization phone and the future Tenant SaaS payer phone; `tenants.admin_contacts` are independent contact people. Never auto-copy, auto-merge or choose the first admin phone for payer VA.

## DEFINITIVE MODE MATRIX

| Mode | Credential owner/default receiving account | Student fee VA | Tenant subscription VA/invoices | Who enters bank account? | `currentAccountNo` rule |
|---|---|---|---|---|---|
| `dedicated_tenant` | Binna Banua / Binna Banua | Yes, to credential default | None; dedicated tenant gets service free | Nobody: neither Platform Owner nor dedicated Tenant | Student: send explicit `""` (DEV validation required; omit only if bank test requires) |
| `saas_multi_tenant` | Jubelse / Jubelse | Yes, to relevant Tenant's giro destination | Yes, Tenant payer VA receives SaaS invoice for Jubelse | Each Tenant enters its own receiving account; Platform Owner does not | Student: REQUIRED NONEMPTY SAVED Tenant Giro; SaaS: send explicit `""` (DEV validation required) |

**Absolute requirement:** In LTS mode, student checkout MUST NOT use Jubelse's default receiving account if tenant account is missing, empty, or rejected by BTN during a provider operation. Never transform an account rejection into a retry with `currentAccountNo` omitted. Saving a Tenant Giro is immediately successful locally and is NOT contingent upon BTN acceptance; Create/Update later can still reject the request. Do not interpret saved state as evidence of provider acceptance.

## TASK 1 — Repository reconnaissance

- Inspect actual Platform and Tenant panel providers, authorization rules, Tenant model, Settings design/persistence, tenant creation/multi-tenancy scopes, Finance Student flows, existing/missing SaaS modules, existing/missing BTN service/merchant tables, API and PWA shapes.
- Identify pre-existing schema or Phase 04 design work before creating anything. Prefer minimal additive change and reuse where safe. Distinguish **existing** from **proposed** in the implementation report.
- Confirm that Phase 03B.3C local phone registry is active and that the completed Phase 03B.2.1 Tenant official phone separation remains present. Do not modify phone registry internals as a side effect of Phase 04A.

## TASK 2 — One global mode, robust ownership checks

- Introduce enum e.g. `dedicated_tenant` or `saas_multi_tenant`, persisted as ONE platform/deployment-wide setting with strict validation. Do not let Student/Tenant choose it via request.
- Define non-secret provisioned merchant owner metadata **outside the dashboard**, e.g. `BTN_CREDENTIAL_OWNER_TYPE=tenant|platform` and `BTN_CREDENTIAL_OWNER_TENANT_ID` for dedicated, or an existing more appropriate configuration mechanism. These identifiers are an application-level mapping, not proof of bank settlement by themselves. Do not expose secrets. Backend should validate this mapping against mode.
- Dedicated requires one explicitly configured Tenant ID, enforced by backend tenant creation/enrollment/billing controls, NOT only hidden UI. Treat existing additional tenant records as a switch blocker unless a documented non-destructive migration is approved.
- Multi mode permits multiple tenants. Route ownership must be authorized and a Tenant Giro must be nonempty before Student checkout; **do not require per-account bank verification, approval or a special verified flag**. BTN accepts/rejects only when provider operation is called in a later phase.
- Mode affects billing and routing, NOT existing student/employee/coach/guardian modules or PWA endpoint contracts.
- Historical invoices, VA generations, operations, notifications and payments must carry sufficient immutable mode + merchant/route/account snapshots to avoid being reinterpreted under today's setting. If the actual tables aren't implemented, specify the required future fields rather than creating a fake populated history.

## TASK 3 — Platform sidebar Switch Mode

- Add **Platform Owner-only** page in existing Platform Filament navigation, e.g. `Pengaturan Platform → Mode Operasional`, respecting existing UI conventions.
- Show mode name, bank credential OWNER (Binna Banua / Jubelse, nonsecret logical label), SaaS status (FREE/DISABLED for dedicated; ENABLED for multi), routing destinations by type, and operation status/readiness.
- Provide a **Switch Mode** control with target mode and explicit impact preview + confirmation. Never permit unauthenticated or Tenant Admin access.
- Run server-side preflight BEFORE changing mode: correct credential-owner metadata; dedicated tenant ID; eligible tenant topology; no pending/payable/unknown BTN operations; no unprocessed callbacks/unmatched bank transactions; no unresolved reconciliation; no pending scheduled billing generation or concurrent payment jobs; no unsafe historical merchant obligations; any other repository-derived blockers. Do not fabricate empty/success bank state when BTN tables are absent: if bank safety cannot be evaluated, the switch remains BLOCKED unless the deployment is explicitly a clean, never-used development initialization with provider traffic disabled and zero provider history, proven by repository/database evidence.
- Enforce deny-by-default if a prerequisite cannot be checked (e.g. missing BTN tables/services). Use safe development-only controls if those components do not exist.
- Apply in a database transaction under appropriate lock/version check with audit actor/time/old/new config. Avoid infinite toggle race. If required credential rotation or data conversion is incomplete, show BLOCKED with exact reasons; never switch secret credentials in Filament.
- User may switch mode through UI ONLY once the complete preflight passes. This is NOT a one-click bank merchant migration in a live site. No history deletion or automatic transfer of account bindings.
- Do not expose actual credential values or key material. Mask account values.

## TASK 4 — Tenant receiving bank account UI (multi only)

- In `saas_multi_tenant`, let Tenant Admin save bank identifier (BTN Giro), account number/Giro destination and account name in a tenant-scoped form using existing profile/finance group patterns. **On authorized Save, persist immediately. Do not contact BTN. No check button in this phase.**
- The bank destination field is optional for tenant registration and saved instantly with only normal syntactic checks (e.g. string length max 16, nonblank when provided, tenant ownership); do NOT infer giro validity from formatting. It becomes **REQUIRED when starting a Student BTN checkout**, not at Tenant registration or on profile save. Preserve Tenant SaaS payment access even when Tenant has not saved a receiving account.
- In dedicated mode, hide/disable this entire account input and do not require any account from Tenant or Platform Owner. Avoid storing redundant default account values in the DB.
- Encrypt at rest if consistent with Laravel app encryption, mask in display/logs/API, authorize per Tenant. Handle account updates as versioned/traceable where a payment attempt might refer to an old account. Do not mutate the routing of historical attempts.
- **NO BANK ACCOUNT VERIFICATION FEATURE NOW.** No verified/unverified status, no SDK/API lookup to check account ownership, no additional Platform approval workflow, no "BTN approved" flag. Save the Giro directly. A future OPTIONAL "Cek Rekening" button may be researched ONLY after BTN supplies an explicit approved lookup API/SDK contract; it is ROADMAP ONLY and must NOT be implemented or become save-blocking. Failed bank provider operation is a payment operation error, not an account-profile verification status. On provider rejection keep the Giro record and surface safe error/correlation ID.
- Use the documented `currentAccountNo` max length of 16 and "Nomor Giro Tujuan" meaning; never assume arbitrary interbank payouts. No per-account bank approval step. Treat the Jubelse merchant’s real multi-destination behavior as a later DEV/UAT readiness check for actual payments, NOT as a precondition for saving Giro values or implementing the route resolver.

## TASK 5 — Pure payment route resolver (no bank requests)

Introduce a server-side route resolver with explicit inputs `deploymentMode`, actual payer entity type+ID, invoice context, originating Tenant, provisioned merchant metadata and account policy. Return a typed immutable value object or clear result, **never an arbitrary client-specified bank account**.

Expected outcomes:

1. Dedicated Student bill -> dedicated Binna Banua merchant; recipient BANK_DEFAULT_BINNA_BANUA; `currentAccountNo` is explicitly `""` as the intended bank-default payload (verify DEV; omission only if documented acceptance differs), no account input.
2. Dedicated Tenant subscription request -> NOT_SUPPORTED/FREE, no invoice/VA creation path.
3. LTS Student bill -> Jubelse merchant; recipient TENANT_ACCOUNT; `currentAccountNo` must be the actual billed Tenant's saved Giro account; reject missing/blank/cross-tenant/wrong-owner. Never fall back to bank default.
4. LTS SaaS subscription invoice -> Tenant organization's own phone payer and Jubelse merchant; recipient BANK_DEFAULT_JUBELSE, `currentAccountNo` explicit `""` as intended (verify DEV), no Owner account input.
5. Cross-tenant attempt -> forbidden; Student PWA cannot select other Tenant's account and Tenant Admin cannot view/change another Tenant's account.
6. A historical callback must use merchant+VA+mode/route captured at its creation, never current global mode.

Default-Giro policy is explicitly `""` per the user’s confirmed intended JSON request. Omission is NOT considered equivalent without a bank test; if DEV proves omission required, explicitly version this setting and update documentation. Do not silently fall back between representations; do not actually serialize an outbound VA request before provider phase unless unit tests with dummy data.

## TASK 6 — SaaS dedicated-mode policy

- Dedicated deployment = **free for the configured tenant**. Do not create payable SaaS invoice, Tenant subscription VA, unpaid subscription lock, platform fee billing, or bank account input for Owner.
- Multi mode = subscription package/billing framework can be enabled later; Tenant subscription fees payable using its Tenant VA to Jubelse BANK DEFAULT, not the Tenant receiving bank account.
- If subscription tables/modules have not yet been created, implement a small explicit mode capability/policy interface; DO NOT invent a full SaaS subscription domain as a hidden side effect of this Phase 04A task. Any existing billing cron/job must consult the mode policy.

## TASK 7 — Tests and provider blockers

- Test Platform-only switch visibility and authorization, preflight fail-closed, mismatched credential ownership, attempt in progress, unsafe historical mode change, multiple tenants in dedicated mode, race/lock/idempotent toggle, successful switch in isolated valid configuration, audit history.
- Test route matrix thoroughly, including Student A Tenant A vs Student B Tenant B; no account in multi; `currentAccountNo` rejected (simulated operation result); missing merchant configuration; default-misrouting prevention; Tenant phone vs admin phone; valid international number not automatically BTN-eligible; no Owner VA.
- Test that an LTS Tenant can SAVE a dummy Giro immediately with **zero BTN HTTP calls**, zero verified/unverified flag, zero Owner approval; a later simulated rejected Create/Update keeps the saved account unchanged and returns safe error. Test that future optional check UI is absent.
- Test explicit `currentAccountNo: ""` intended serialization policy for dedicated Student and LTS SaaS contexts in pure dummy-value serializer tests, and nonempty Tenant Giro for LTS Student; no provider calls.
- Test no regressions in existing Student Finance, Filament/PWA Tenant profile, and offline payment flow.
- Use isolated databases/mocks; no DEV or PROD BTN network calls, no actual credential changes. Run Pint, relevant Pest tests and scoped PHPStan; report unrelated failures without changing unrelated files.

## STRICT CONSTRAINTS

- Do NOT call BTN, create VA, send payment, invoke real bank status, issue real SaaS invoice, or alter active deployment credentials.
- Create additive Phase 04A migrations and test on an isolated database first. Applying only those additive migrations to the explicitly verified local disposable Docker PostgreSQL `ssb` database is permitted after backing up, confirming `current_database()`, host and environment, ensuring no remote/shared connections, and avoiding table drops or `migrate:fresh`. Never touch staging/production/remote/shared databases. If the local target cannot be verified, stop before applying migrations and report the blocker.
- Do NOT change or read secret values, access `storage/keys`, or commit credentials.
- Do NOT add bank account verification/approval/status OR the future optional self-check button; Tenant Giro must be immediately stored with normal local syntactic validation.
- Do NOT add an Owner bank-account field or a dedicated Tenant bank-account field.
- Do NOT automatically switch mode for actual Binna Banua / LTS production environments.
- Do NOT let invalid missing Tenant account silently route money to Jubelse.
- Do NOT weaken E.164 registry uniqueness or modify unrelated Finance/PWA behavior.
- Do NOT auto-create SaaS invoices in dedicated mode.
- Do NOT claim multi-destination `currentAccountNo` bank routing works in DEV without evidence; **do not require DEV proof just to save a Giro or build a pure route resolver**.
- Do NOT proceed into Phase 04B provider integration after this task.

## MANDATORY LOCAL PRECHECK AND INITIAL MODE BEHAVIOR

- Begin with a scoped `git status --short`, actual `.env` **non-secret metadata check only** (never print secrets), `php artisan migrate:status` and real database identity inspection (`current_database`, PostgreSQL host/port). Avoid printing secret/credential values. Confirm `PHONE_REGISTRY_WRITES_ENABLED=true` effectively only for local `ssb` as reported; do not change it.
- Before adding new migrations, inspect existing Platform settings mechanism: reuse rather than duplicate. Preserve UUID and `restrictOnDelete` conventions. The saved Giro and mode setting must not alter legacy Student Finance API contracts.
- Support a safe explicit initial deployment mode in a clean local dev installation, but DO NOT silently choose or switch live mode based on available credentials. Switching across credential owners requires operator-managed credential configuration outside the UI; mismatch blocks the switch.
- Avoid global `APP_ENV=local` alone as proof of a disposable database. Require database host, name and an explicit confirmation that no shared connection is targeted.
- Verify `PHONE_REGISTRY_WRITES_ENABLED` and phone uniqueness remain effective in local tests; never create Tenant SaaS VA during this phase.
- Run isolated mode/route tests and focused Filament authorization/UI and Tenant save tests; verify repeated saves and tenant isolation. Include a test for empty Giro on LTS student route returning a DENIED result, never a bank-default route.

## REQUIRED OUTPUT (BAHASA INDONESIA)

1. Exact existing files, schema, panel and payment service evidence.
2. Change list with actual paths; distinction between schema/app logic/Filament/tests.
3. Current mode and switch preflight behavior (including blocked transition states).
4. Mode-aware receiving account UI visibility/authorization and secure storage.
5. Pure route resolver truth table and test proof.
6. Dedicated free-service policy and what SaaS billing remains NOT IMPLEMENTED.
7. Actual commands/test counts and results; unrelated regressions separately.
8. Deployment runbook to install Binna Banua vs Jubelse credential outside UI, without revealing values.
9. Explicit merchant-routing DEV/UAT open question for LTS dynamic Tenant Giro destinations, without treating it as a current Giro-save blocker. Include future optional account-check as NOT IMPLEMENTED.
10. GO/NO-GO for Phase 04B BTN provider network calls.

DONE: Same codebase can represent both modes; LTS Tenant Giro saves immediately without bank verification, and Student checkout never defaults to Jubelse when the Tenant Giro is absent. Existing Finance/PWA preserved. Switch UI is permissioned/preflighted. No real bank calls; no accidental money movement. Stop at Phase 04A.
