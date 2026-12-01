# Task 10 — Competition Roster and Player Verification Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add approved-entry rosters, deterministic eligibility verification, and privately stored player evidence in the LTS panel.

**Architecture:** Keep CompetitionEntry as the only participant/team contract. Add roster lifecycle and eligibility services, category date/cap settings, and PlayerDocument metadata backed by a dedicated private local disk and LTS-authorized streaming. Preserve Task 04 RBAC and the Tenant/SSB domain boundary.

**Tech Stack:** Laravel 13, PHP 8.4, Filament 5, Livewire, Eloquent, PostgreSQL 16 and SQLite test support.

**Spec:** `C:\Users\USER\.codex\attachments\575358e7-187e-44cc-9660-ed81e836e683\Pasted text.txt`

## Global Constraints

- Roster records reference an APPROVED CompetitionEntry and Player only; do not add a parallel participant/team model.
- Never infer DOB rules from category labels; configured date bounds are inclusive and optional.
- Player documents remain private, use an allowlist of PDF/JPEG/PNG/WebP, and are downloadable only through authorized `/lts` flows.
- Use existing `players.verify`, `rosters.view`, `rosters.manage`, and `rosters.verify` permissions; add no roles or permissions.
- Do not modify Tenant/SSB roster or Student document workflows; no public football routes, matches, transfers, or ID card output.
- Never connect to the populated `ssb` database; use only the isolated `liga_top_skor_test` PostgreSQL database.
- Preserve unrelated working-tree changes; no dependency changes, commit, or push.

## Review Focus

- Concurrent roster additions at the configured entry cap — lock the Entry and assert the cap is not exceeded.
- Membership changes after approval — retain the exact verified membership ID on the roster.
- Rejected/withdrawn retries — allow a new row while enforcing one nonterminal Player/Entry row.
- Unauthorized document requests — assert both `players.view` and unauthenticated users cannot retrieve bytes.
- Competition activation racing roster creation/review — serialize against the Competition and reject activation with pending approved-entry rosters.

---

### Task 1: Extend category rules and create roster/document persistence

**Files:**
- Create an additive LTS roster migration, `CompetitionRosterStatus`, `PlayerDocumentType`, `CompetitionRoster`, `PlayerDocument`, and factories.
- Modify `CompetitionCategory` and its existing relation manager to expose validated DOB bounds and optional roster cap.
- Test in focused eligibility, lifecycle, document, and Filament tests.

**Interfaces:**
- `CompetitionRoster` belongs to `CompetitionEntry` and `Player`; its Competition/Club are derived.
- Nonterminal uniqueness is `(competition_entry_id, player_id)` where status is not `rejected` or `withdrawn`.
- `PlayerDocument` stores metadata and a private relative path, never public media URLs or identity numbers.

- [x] Write focused failing tests for schema, factories, category validation, and partial-index retry semantics.
- [x] Run the focused tests against SQLite and confirm the expected failures.
- [x] Implement additive migration, models, enums, factories, and category fields.
- [x] Run focused tests and formatter for modified PHP files.

### Task 2: Implement eligibility and serialized roster lifecycle

**Files:**
- Create `CompetitionRosterEligibilityService`, a small eligibility result object, and `CompetitionRosterService`.
- Modify `CompetitionLifecycleService` and `Competition` only to add the pending-roster activation guard.
- Test in `tests/Feature/LtsRosterEligibilityTest.php` and `tests/Feature/LtsRosterLifecycleTest.php`.

**Interfaces:**
- Eligibility result reports `eligible`, stable failure messages/codes, reference date, and matching membership.
- Reference date is Competition `starts_on`, else `today()` in application timezone.
- Roster operations lock the Entry/roster inside transactions and enforce status, eligibility, active master data, and cap server-side.

- [x] Write failing tests for approved Entry gate, membership date/club, DOB bounds, max roster size, duplicate retries, and transitions.
- [x] Run focused tests to verify failure.
- [x] Implement eligibility checks and transactional add/verify/reject/withdraw operations.
- [x] Add the pending-roster Competition activation guard while retaining Task 09 pending-entry checks.
- [x] Run focused lifecycle and eligibility tests.

### Task 3: Add private evidence storage and authorized download

**Files:**
- Modify `config/filesystems.php` with an LTS-scoped private local disk outside the public web root.
- Create a focused private document storage service, LTS-authenticated download route/controller, and Player document relation manager.
- Modify `Player`, `PlayerResource`, and `LtsPanelProvider` only for the bounded document relation/route behavior.
- Test in `tests/Feature/LtsPlayerDocumentSecurityTest.php`.

**Interfaces:**
- Store PDF/JPEG/PNG/WebP files up to 10 MB; persist random relative paths and safe metadata.
- Download authorization accepts `players.verify` or `rosters.verify`, never ordinary `players.view`.
- No public URL, CMS media collection, SSB document helper, or document approval state.

- [x] Write failing tests for allowed/rejected MIME and size, private storage, guard, ownership, and permissions.
- [x] Run focused tests to verify failure.
- [x] Implement minimal private storage and authenticated streaming.
- [x] Add relation-manager UI gated server-side by verification permission.
- [x] Run focused security tests.

### Task 4: Add LTS roster resource and integration regressions

**Files:**
- Create roster resource/page/form/table files under `app/Filament/Lts/Resources/Rosters/`.
- Modify `LtsPanelProvider` to register exactly the LTS roster resource.
- Create focused resource/authorization tests; update Task 09 regression test only as needed for PostgreSQL-safe expected uniqueness errors.

**Interfaces:**
- Roster creation selects Competition → active Category → APPROVED Entry → active Player via lazy searchable queries.
- `rosters.view` is read-only, `rosters.manage` can add/withdraw, and `rosters.verify` can verify/reject and access supporting evidence.

- [x] Write tests for route boundary, lazy/form behavior, authorization split, and pending-verification activation block.
- [x] Run the narrow tests and inspect the rendered Livewire resource state.
- [x] Implement compact resource patterns consistent with `/lts`; do not expose public roster routes.
- [x] Run Task 04–07 regressions, Task 10 focused tests, PostgreSQL migrations/tests, Composer audit, Pint, targeted PHPStan, and diff checks.
- [x] Write `docs/implementation/TASK-10-LTS-ROSTER-VERIFICATION.md` and stop before Task 11.
