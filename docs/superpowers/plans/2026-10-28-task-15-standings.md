# Task 15 Standings & Head-to-Head Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add rebuildable LTS category/group standings based only on completed matches with confirmed official results, including configurable points and head-to-head tie-breaks.

**Architecture:** `CompetitionStanding` stores a repairable projection. `StandingsService` locks and rebuilds an entire category/group scope using approved participants and official base scores. Task 14's `MatchResultService` calls it inside existing confirm/reopen transactions; a read-only LTS Filament page displays it.

**Tech Stack:** PHP 8.4, Laravel 13, Eloquent, Filament 5, Pest, SQLite feature tests, PostgreSQL 16 runtime verification.

**Spec:** `docs/superpowers/specs/2026-10-28-task-15-standings-design.md` and Task 15 request supplied by the user.

## Global Constraints

- Official standings input is only `CompetitionMatch::COMPLETED` plus related `MatchResult::CONFIRMED`.
- Use base scores only; penalty tallies affect advancement, not standings.
- Group categories get independent group tables; categories without groups use only context-free matches.
- Category scoring rules are editable only while Competition is Draft or Registration.
- Projection updates run atomically with result confirmation/reopening; rebuild is whole-scope and removes stale rows.
- Authorization uses existing `statistics.view`, `statistics.rebuild`, and `competitions.manage` permissions.
- Keep all new UI under `/lts`; no public APIs, Task 16 statistics, qualification, or bracket seeding.
- Do not modify Platform/Tenant authorization or legacy tournament code; do not add dependencies or seed fake business data.
- Use only a new disposable database named `liga_top_skor_task15_test` for PostgreSQL tests; never reset `ssb` or retained Task databases.
- Preserve all pre-existing dirty/untracked work. No commit or push.

## Review Focus

- Reopened results must remove old standings contribution in the same transaction; Task 1 tests reopen and reconfirm with changed scores.
- A tied subgroup must continue with head-to-head among only that subgroup while separated entries keep their resolved order; Task 2 tests three-team subgroup partition.
- Nullable group scope must be unique on both PostgreSQL and SQLite; Task 3 tests repeated category-level rebuild and inspects both indexes.
- Parent/child scope must not mix group fixtures with standalone or knockout matches; Task 4 tests group/category/round isolation.
- Scoring rules cannot be changed by bypassing a disabled UI after competition activation; Task 5 tests model/service rejection.

---

## File Map

- Create `app/Enums/StandingsTieBreaker.php`: allowed ranking criteria and labels.
- Create additive migration `database/migrations/*_add_standings_rules_to_competition_categories.php`: scoring settings and ordered JSON tie-break rules.
- Modify `app/Models/CompetitionCategory.php`: casts, defaults, scoring-rule lifecycle validation and standings relation.
- Modify `app/Filament/Lts/Resources/Competitions/RelationManagers/CategoriesRelationManager.php`: rules section and competition-lifecycle editability.
- Create additive migration `database/migrations/*_create_competition_standings_table.php`: UUID projection rows, FKs, numeric checks, and separate unique indexes for null/non-null group scope.
- Create `app/Models/CompetitionStanding.php`: projection model, relations and protected write boundary.
- Create `app/Services/StandingsService.php`: scoped full rebuild, aggregate scoring, tie partitioning, H2H and match lifecycle scope resolution.
- Modify `app/Services/MatchResultService.php`: rebuild eligible scope after result/match state changes, before each transaction commits.
- Create `app/Filament/Lts/Pages/CompetitionStandings.php` and `resources/views/filament/lts/pages/competition-standings.blade.php`: LTS-only selectors, read-only table, and permission-gated rebuild.
- Create `tests/Feature/LtsStandingsTest.php`: engine, lifecycle, rules, schema and authorization behaviors.
- Create `docs/implementation/TASK-15-LTS-STANDINGS-HEAD-TO-HEAD.md`: requested implementation report.

## Plan

### Task 1: Category scoring configuration

**Files:** enum, category migration, `CompetitionCategory.php`, category relation manager, `tests/Feature/LtsStandingsTest.php`.

- [ ] Add failing test for default scoring (3/1/0), JSON default tie order, custom nonnegative scoring, invalid/duplicate criteria, and rules locked outside Draft/Registration.
- [ ] Run focused test and verify failure is due to missing rule fields/validation.
- [ ] Add `StandingsTieBreaker` enum and additive category columns with PostgreSQL nonnegative checks; expose 3/1/0 plus ordered defaults in model and enforce lifecycle lock server-side.
- [ ] Add native Filament fields under “Aturan Klasemen” using competition status to disable edits; preserve save-time model protection.
- [ ] Rerun category scoring tests and adjacent category/competition feature tests.

### Task 2: Projection schema and basic standings aggregation

**Files:** standings migration/model/service and `tests/Feature/LtsStandingsTest.php`.

- [ ] Add failing tests for standalone category totals, custom 2/1/0 points, zero-game approved entries, and exclusion of Draft/non-confirmed/cancelled/round fixtures.
- [ ] Run focused tests and confirm expected missing model/service behavior.
- [ ] Add `CompetitionStanding` schema with unique `(category, entry)` for null group and `(category, group, entry)` for grouped rows, restrictive FKs, nonnegative checks, rank/count/score fields, and `rebuilt_at`.
- [ ] Implement the scope rebuild in `StandingsService`: lock category and optional group; load approved participants and eligible confirmed-result matches in bounded eager queries; calculate W/D/L/GF/GA/GD/points; atomically upsert and remove stale scope rows.
- [ ] Rerun aggregation, scope, and projection uniqueness tests on SQLite.

### Task 3: Ordered tie-break and head-to-head algorithm

**Files:** `StandingsService.php`, `CompetitionStanding.php`, `tests/Feature/LtsStandingsTest.php`.

- [ ] Add failing tests for GD/GF ordering, two-entry H2H, multi-entry mini-table, H2H subgroup partition, penalty base-score draw, and unresolved `is_tied` with deterministic fallback.
- [ ] Run tie tests and confirm they fail on rank/points ordering rather than fixture setup.
- [ ] Implement configured criterion evaluation. Partition at each stage; recurse to the next criterion only within equal-value partitions. For H2H calculate mini-table for the current tied subset from eligible base scores and configured points. Apply sequential display ranks after sporting ordering and keep fallback outside sporting criteria.
- [ ] Rerun tie-break tests and all Task 15 SQLite engine tests.

### Task 4: Result confirmation/reopen transaction integration

**Files:** `MatchResultService.php`, `StandingsService.php`, `tests/Feature/LtsStandingsTest.php` and existing `tests/Feature/LtsMatchResultTest.php`.

- [ ] Add failing test proving confirmation creates standings within the operation and reopening removes contribution; reconfirming changed scores replaces prior totals. Add a round-result test that proves no standings rebuild scope is written.
- [ ] Run lifecycle tests and confirm missing integration.
- [ ] Add `rebuildForMatch(CompetitionMatch $match)` to ignore round matches, rebuild the group scope for grouped fixtures, and standalone category scope only when category has no groups. Invoke after lifecycle state writes inside Task 14's existing transaction for confirm and reopen.
- [ ] Verify transaction rollback leaves result/match and projection unchanged when rebuild throws; rerun Task 14 result tests and Task 15 lifecycle tests.

### Task 5: Read-only LTS standings page and permissions

**Files:** LTS Filament page + Blade view, panel registration/config if required, `tests/Feature/LtsStandingsTest.php`.

- [ ] Add failing route/page tests for permission boundary, competition/category/group filtering, displayed columns/labels, and manual rebuild authorization.
- [ ] Run tests and confirm route/page is missing or access is denied incorrectly.
- [ ] Implement a custom Filament page under `Kompetisi` with cascading competition/category/optional group selection and read-only projection rows; require `statistics.view` to view and `statistics.rebuild` for manual rebuild action. Do not expose create/edit/delete controls.
- [ ] Verify route is `/lts` only and view/rebuild permissions remain distinct; rerun focused LTS page tests.

### Task 6: PostgreSQL and bounded regression verification

**Files:** no new application code unless a Task 1–5 defect is found; report document.

- [ ] Create only `liga_top_skor_task15_test` after confirming it does not exist; run focused migrations/tests with a dedicated test configuration, never `migrate:fresh` or reset on an existing database.
- [ ] Verify PostgreSQL nullable-scope uniqueness, checks, rebuild, H2H, confirmation/reopen, and authorization. Record PostgreSQL version and exact result.
- [ ] Run requested focused Task 15 suite, adjacent Task 11–14 and LTS authorization/panel tests, route inspection, targeted static analysis/Pint, and `composer audit --locked`; record unrelated failures without modifying unrelated files.
- [ ] Check browser automation availability; if unavailable, report it without installing tools.
- [ ] Write the Task 15 implementation report with all requested sections, actual tests and PostgreSQL status; verify only intended Task 15 files differ in addition to preserved prior workspace dirt.
- [ ] Stop after Task 15. No commit/push and no Task 16 work.
