# Task 16 Player Statistics Implementation Plan

> Native execution in this session. Steps are tracked in this file; no commits or pushes.

**Status:** Complete. Implementation and verification are recorded in `docs/implementation/TASK-16-LTS-PLAYER-STATISTICS.md`.

**Goal:** Build rebuildable LTS category-wide player statistics from verified roster facts in completed matches with confirmed results.

**Architecture:** `CompetitionPlayerStatistic` projects counts per `CompetitionRoster` and category. `PlayerStatisticsService` rebuilds a whole category from eligible matches, lineups, and events. `MatchResultService` calls it beside `StandingsService` in the existing transaction. A read-only LTS Filament page presents scorer, discipline, and appearance tables.

**Tech Stack:** Laravel 13, PHP 8.4, Filament 5.7, Eloquent, Pest, PostgreSQL 16.

**Spec:** User attachment `TASK 16 — PLAYER STATISTICS, TOP SCORER & DISCIPLINE PROJECTIONS`.

## Global Constraints

- Only `CompetitionMatch::COMPLETED` with related `MatchResult::CONFIRMED` contributes.
- Event facts supply player goals/cards; official result scores do not fabricate scorers.
- Category is the canonical scope; include group, standalone, and round matches.
- `CompetitionRoster` is the participant identity; no duplicate player/entry/category labels in projection.
- Full rebuild only; rebuild executes in the result transaction.
- Use existing `statistics.view` and `statistics.rebuild`; UI exists only under `/lts`.
- No statistics CRUD, assists, minutes, fair-play formula, public UI, or new dependency.
- Preserve all pre-existing Task 01–15 and SSB changes; no reset, stash, clean, commit, or push.
- PostgreSQL tests use only newly created `liga_top_skor_task16_test`; never target `ssb` or retained Task DBs.

## Review Focus

- Reopened or ineligible match facts disappear — test confirm, reopen, and reconfirm plus all ineligible statuses.
- Own-goal actor and beneficiary are different — assert only the actor's `own_goals` increases.
- Substitute appearance counts only when entering via the secondary roster actor — cover unused substitute, duplicate/re-entry, and starter substituted out.
- Bench discipline remains counted without appearance — test yellow/red with zero appearances.
- MatchResult failure remains atomic across both projections — force stats rebuild failure and assert result, standings, and player stats roll back.

## File Map

- Create `app/Models/CompetitionPlayerStatistic.php`: guarded rebuild-only projection model and roster/category relations.
- Create `app/Services/PlayerStatisticsService.php`: category eligibility, batched source loading, counts, rank inputs, stale-row replacement, and transactional rebuild.
- Create additive migration `database/migrations/*_create_competition_player_statistics_table.php`: UUID row, counter checks, unique category/roster, restrictive FKs, useful category indexes.
- Modify `app/Services/MatchResultService.php`: rebuild player stats after standings on confirm/reopen, inside existing transaction.
- Create `app/Filament/Lts/Pages/CompetitionStatistics.php` and view(s): LTS-only read-only Competition → Category page with scorer, discipline, and appearance tabs and gated rebuild action.
- Modify `app/Providers/Filament/LtsPanelProvider.php`: register the page only in `/lts`.
- Create `tests/Feature/LtsPlayerStatisticsTest.php`: projection rules, service lifecycle, authorization, UI, route boundary, and manual repair.
- Create `docs/implementation/TASK-16-LTS-PLAYER-STATISTICS.md`: completion report required by the user.

## Plan

### Task 1: Projection contract tests and schema

- [x] Add behavior tests for category/roster identity, unique rows, and no direct model mutation.
- [x] Run the focused tests after implementation and verify the projection contracts.
- [x] Generate the model and migration with Artisan; implement the schema and protected model relations.
- [x] Rerun tests; inspect uniqueness, nonnegative and appearance checks, and restrictive PostgreSQL foreign keys on the disposable test database.

### Task 2: Full category aggregation

- [x] Add tests for completed+confirmed eligibility, group/round inclusion, goals, own goals, cards, starter appearances, substitute-IN appearances, unused substitutes, bench cards, event/result discrepancy, and stale row deletion.
- [x] Verify the tests cover the source-of-truth behavior.
- [x] Implement `PlayerStatisticsService::rebuildCategory(CompetitionCategory $category): Collection` with one batched match load, lineups/events eager loaded, per-match distinct roster participation, and category-scoped transactional replacement.
- [x] Add exact fixtures for multiple goals/cards and tied scorers; assert raw counters and no fabricated score attribution.
- [x] Rerun focused service tests.

### Task 3: Result transaction integration

- [x] Add confirm/reopen/reconfirm and failure-rollback tests covering both standings and player-stat projections.
- [x] Implement direct `PlayerStatisticsService` injection into `MatchResultService`; call rebuild after state writes in both lifecycle operations.
- [x] Rerun Task 14, Task 15, and Task 16 lifecycle suites.

### Task 4: LTS read-only statistics page

- [x] Add tests for route boundary, view permission, rebuild permission, tie ranks, filters, tab datasets, and no projection CRUD.
- [x] Implement one Filament page at `/lts/statistics`, Competition → Category filters, Top Scorer/Disiplin/Penampilan tabs, derived competition ranks, and the `Bangun Ulang Statistik` action.
- [x] Eager-load roster player/entry/club; use explicit responsive table behavior and truthful empty states.
- [x] Register only in `LtsPanelProvider`; verify `/platform/statistics` and `/app/statistics` are absent.

### Task 5: Verification and report

- [x] Run focused SQLite tests, targeted PHPStan, Pint, route inspection, and bounded Task 9–15/LTS authorization/CMS regressions.
- [x] Confirm `liga_top_skor_task16_test` does not exist, create it, migrate safely, and run Task 16 tests on PostgreSQL 16.x; inspect indexes/checks and post-test row counts.
- [x] Run `composer audit --locked`; compare to the existing 9-advisory baseline. Do not modify dependency files.
- [x] Check browser-tool availability; do not install tooling. Record browser result truthfully.
- [x] Write the requested Task 16 report and self-review all 34 DoD items.
- [x] Stop before Task 17.
