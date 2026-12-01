# Codex task — Liga Top Skor Phase 03A: Phone Foundation

**Read this prompt and the companion `LIGA_TOP_SKOR_BTN_SNAP_VA_CONTRACT_v2.04.md` first.** Do not require the confidential PDF. The curated Markdown is the reference for confirmed rules; items labeled `[UNCONFIRMED]` are **not** licensed assumptions. If a provider requirement is missing, flag it, do not guess or search unrelated aggregators.

## ROLE & GOAL

Act as a senior Laravel/PHP/PostgreSQL engineer in the **existing** Liga Top Skor backend repository. Implement only foundational phone parsing/normalization and a **READ-ONLY** phone conflict audit. **DO NOT** create/execute schema migrations, enforce database UNIQUE yet, or connect to BTN.

## VERIFIED CONTEXT TO RECHECK IN REPO

Prior audit found phone sources in `tenants.phone`, `tenants.admin_contacts` JSON, `students.phone`, `employees.phone`, `student_guardians.phone`, `health_partners.phone`; User/Student/Employee can mirror the same person; Coach uses Employee profile; existing student Finance uses `finance_bills`, `finance_payment_attempts`, `finance_payments`. These findings are hints, **not authority**. Inspect actual migrations/models/forms/imports/requests/tests. Record real paths/lines. Follow project naming and test conventions.

## APPROVED REQUIREMENTS

1. Use Composer package **`giggsey/libphonenumber-for-php`** (install a stable version compatible with actual runtime; update only composer.json/lock + relevant files). If installation fails, stop cleanly.
2. Canonical phone form is **E.164**, globally comparable across countries and tenants. Equivalent formats of the same number normalize to the same string, e.g. Indonesian `08...`, `62...`, `+62...` after unambiguous region handling. Library validity rules apply; use valid library fixtures.
3. Handle international inputs including `+1`, `+44` and others; use `+` country code or **explicit** region context. An Indonesian form with an input context of `ID` may default to `ID`; never infer unknown foreign region from user nationality or tenant location. Reject ambiguous, malformed and invalid numbers.
4. Keep original phone (for legacy/read-only diagnostics) conceptually distinct from E.164 canonical value. Avoid logging unmasked full phone data and sensitive identity details.
5. `BTN` selected visible VA is **17 numeric digits = 5-digit prefix + 12-digit phone-based customerNo** per PIC. This is distinct from E.164 uniqueness. Create a **separate, testable eligibility boundary** that returns either eligible 12-digit `customerNo` or an explicit rejection; never invent international conversion, truncate, hash, randomize or arbitrarily pad numbers.
6. Do **not** implement actual global uniqueness DB constraints in this phase. Registry schema and historical phone claims are Phase 03B.
7. Mirrored phones from verified same identity are **not** separate owners; an identical number for unrelated identities **is** a conflict. Ambiguous ownership must be reported as `NEEDS_REVIEW`, not auto-merged.
8. No change to `Finance`, BTN API clients, gateway routes, Filament UI, PWA contracts, phone write flows, production jobs or data.

## TASKS

### A. Repo preflight

Inspect PHP/Laravel versions, Composer files, database driver, existing phone fields/write paths, tests. Provide a concise scope list before edits; do not invent paths.

### B. Install package

Install `giggsey/libphonenumber-for-php` safely, without unrelated dependency upgrades. Record resolved version and changed Composer files.

### C. PhoneNumberNormalizer

Implement a reusable PHP service consistent with repo conventions. Input: string phone and optional explicit country/region. Output: validated E.164 or predictable domain validation failure. Handle national `08...`, regional `62...`, international `+62...`, spaces/hyphens, international +1/+44, invalid and ambiguous input. Do not silently choose an unknown country or strip meaningful digits.

### D. BTN CustomerNoEligibility

Implement a **separate** pure, unit-testable validator/converter only for representations unambiguously matching the *agreed* 12-digit local payer phone convention. For other valid E.164s, return `INELIGIBLE`/`UNSUPPORTED` explicitly, not a fabricated 12-digit value. No need to implement API serialization/padding, VA CRUD, or real bank checks. Document edge cases and do not imply all E.164 numbers can pay via this merchant yet.

### E. Read-only audit command

Scan all actual phone sources, including tenant JSON contacts. Report counts: nonempty, successfully normalized, invalid, ambiguous region, equivalent-format groups, possible cross-table/cross-tenant collisions, confirmed identity mirror groups, `NEEDS_REVIEW` ownership groups. Use read-only queries **only**; no insert, update, delete, migration, automatic merge or backfill. Mask phone values in output by default; include stable source table + UUID/ID for authorized reconciliation. If DB connection unavailable, document the blocker without inventing counts.

### F. Automated tests

At minimum: 08/62/+62 normalizing equivalently under ID; valid +1/+44 and formatted international cases; invalid/ambiguous rejection; no international truncation; strict 12-digit BTN eligibility; deterministic results; read-only audit; mirror vs conflict classification; no data mutation. Match real library behavior and use known valid test fixtures.

## PROHIBITED

- No create or execute migration.
- No existing-data modification, identity merges, or adding DB unique indices.
- No BTN network request; no credentials, private keys, `.env` inspection or secret output.
- No addition/edit to subscription/Finance schemas, actions, payment attempts, API response shapes, PWA, Filament, or existing write validation yet.
- No silently invented repository files/relationships, international BTN customerNo rule, signed/callback contract, merchant/account routing, or unproven bank behavior.
- No auto-progression to Phase 03B.

## DONE WHEN & REPORT

Run project-appropriate unit/feature tests, lint/static analysis if available, and report exact commands/results. In Indonesian, provide (1) files inspected/changed, (2) Composer installed version, (3) normalized API examples with test fixtures, (4) eligibility rules and limitations, (5) audit counts and collision/NEEDS_REVIEW summary, (6) evidence no migrations/data mutations, (7) regression test evidence, (8) proposed Phase 03B migration risks. Label non-implemented aspects as **NOT IMPLEMENTED**. Stop and wait for approval.
