# Task 16 — LTS Player Statistics, Top Scorer & Discipline

**Date:** 2026-10-28  
**Result:** PASS WITH RISKS

## Objective

Implement category-wide, rebuildable player statistics for the LTS panel using official match events and lineups. Support scorer, discipline, and appearance views without deriving player facts from official score totals.

## Skills Used

- `using-superpowers`
- `brainstorming`
- `writing-plans`
- `codebase-memory`
- `reverse-engineer-anything` (source inspection; no packaged binary target)
- `laravel-specialist`
- `laravel-filament`
- `postgres-best-practices`
- `security-and-hardening`
- `test-driven-development`
- `ui-ux-pro-max`
- `documentation-and-adrs`
- `verification-before-completion`

## Statistics Source of Truth

Only matches with `CompetitionMatchStatus::Completed` and a `MatchResultStatus::Confirmed` result contribute. Player goals, own goals, cards, and appearances are derived from `MatchEvent` and `MatchLineup` facts. Official result scores and penalty shootout tallies do not create player statistics.

## Projection Architecture

`CompetitionPlayerStatistic` is a rebuild-only projection. `PlayerStatisticsService::rebuildCategory()` locks the category, loads all eligible matches with lineups and events, derives a complete category projection, deletes stale rows in that category, and inserts the rebuilt payload in chunks within a transaction. `OfficialMatchStatisticsEligibility` centralizes the official-match query rule.

## CompetitionRoster Identity

Each row belongs to one `competition_category_id` and one `competition_roster_id`. Player and team labels are resolved through the roster relationships; names are not copied into projection storage. A player's statistics remain attached to the roster representing that player for a particular entry.

## Official Match Eligibility

The shared eligibility boundary requires both completed match status and a confirmed related result. Draft, reopened, cancelled, and otherwise unconfirmed matches are excluded. Category rebuilding includes standalone, group, and round matches.

## Goal Statistics

`GOAL` increments the primary roster's `goals`. A score/result discrepancy does not invent or assign a scorer. Penalty shootout values are not represented as player events and are not counted.

## Own Goals

`OWN_GOAL` increments only the primary actor's `own_goals`; it does not increment `goals`. The event's beneficiary entry is not treated as the scoring player.

## Discipline Statistics

Yellow cards, second-yellow dismissals, and straight red cards have separate counters. Total red cards are derived as `second_yellow_reds + straight_red_cards`. A card event counts even when its player has no appearance, such as a dismissed unused substitute.

## Appearance Rules

- A starter receives one appearance and one start.
- A substitute receives one appearance and one substitute appearance only when a substitution event identifies that roster as the secondary/player-IN actor and the match lineup identifies the roster as a substitute.
- An unused substitute receives no appearance.
- Duplicate substitute-IN events do not create additional appearances for the same roster in one match.
- A starter substituted out remains one appearance and one start.

## Top Scorer Ranking

The scorer table orders by goals descending. Equal goals share competition rank (`1, 1, 3`); player name and roster ID only stabilize display order. Own goals are displayed separately and excluded from scorer totals. Players with no goals are omitted from the Top Scorer list.

## Result Discrepancy Behavior

Player totals continue to reflect recorded player events if an official result was confirmed with a discrepancy reason. No score-only scorer is fabricated. The page explains that statistics come from official matches' lineups and events; it does not currently add a separate discrepancy banner.

## Result Confirmation Integration

`MatchResultService::confirm()` rebuilds the category projection after the result and match become official, within the same transaction as the existing standings rebuild. A projection failure aborts the transaction.

## Result Reopen Integration

`MatchResultService::reopen()` rebuilds the category after changing the result back to draft and the match to awaiting result. The reopened match is immediately excluded. Reconfirmation rebuilds and restores its facts.

## Projection Rebuild

The manual `Bangun Ulang Statistik` action performs a complete category rebuild and repairs stale projection rows. It does not expose projection create, edit, or delete operations.

## Authorization

The page is registered only in `/lts` and requires an active `LtsUser` with `statistics.view`. The manual rebuild action checks `statistics.rebuild` for visibility and rechecks the permission when invoked. No Platform or Tenant authorization code was changed for Task 16.

## Filament UI

Added `/lts/statistics` as a native Filament page with Competition and Category searchable selectors and Top Scorer, Disiplin, and Penampilan tabs. Tables are read-only and horizontally scrollable at narrow widths. Empty states distinguish an unselected category from an empty official projection. No custom JavaScript, CSS, frontend package, public statistics page, or projection CRUD resource was added.

## Database Schema / Constraints

Added `competition_player_statistics` with UUID identity, category and roster restrictive foreign keys, non-null counters, `rebuilt_at`, a unique `(competition_category_id, competition_roster_id)` key, and category indexes for goals and appearances. PostgreSQL checks enforce nonnegative counters and `starts + substitute_appearances = appearances`.

## PostgreSQL Verification

Verified against the newly created disposable `liga_top_skor_task16_test` database on PostgreSQL **16.13**. The Task 16 and result suites passed on PostgreSQL: **31 tests, 129 assertions**. A separate PostgreSQL test also verified that a player-statistics rebuild failure rolls back the official result and standings: **1 passed, 6 assertions**. PostgreSQL inspection confirmed the unique key, both check constraints, both restrictive foreign keys, and the expected indexes. The test database contained zero persisted projection rows after the transactional tests completed.

## Tests

- Task 16, result lifecycle, and standings focused SQLite suites: **50 passed, 2 PostgreSQL-only checks skipped, 224 assertions**.
- LTS competition entry/structure/match/roster/operations/authorization/panel separation/standings plus CMS focused regressions: **158 passed, 568 assertions**.
- Task 16 and result lifecycle PostgreSQL 16.13 suites: **31 passed, 129 assertions**; atomic result/standings rollback check: **1 passed, 6 assertions**.
- PHPStan on the changed model, services, and page: **passed**.
- Pint on changed PHP files: **passed**.

## Browser Verification

Browser smoke testing was not performed because no Playwright binary was present in the project. No browser tools were installed. Page authorization, routes, table rendering, tabs, ranking state, and rebuild actions were covered by Livewire/Filament feature tests.

## Dependencies

No dependency was added or changed for Task 16. Composer files were not edited by this task.

## Composer Security Status

`composer audit --locked` reports **9 advisories across 5 packages**, matching the existing project baseline. Task 16 added no dependencies and did not run a Composer update.

## Legacy Tournament Separation

Task 16 reads LTS competition, match, lineup, event, result, and roster sources only. Tenant/SSB `PlayerReport`, `Student`, and legacy Tournament data are not used as statistics sources.

## Regression Results

### Platform Regression

`PlatformTenantAuthorizationTest` and `UserManagementTest` passed as part of the shared boundary regression run. The `/platform/statistics` route is absent. No Platform source or authorization code was changed.

### Tenant / SSB Regression

`PlatformTenantAuthorizationTest` and `UserManagementTest`: **12 passed, 85 assertions**. No Tenant/SSB source, `users`, Tenant RBAC, or legacy tournament/report source was changed. No separate Tenant/SSB business workflow test suite was needed for this isolated LTS projection.

### Standings / Result / Match Regression

Task 16, result lifecycle, and standings focused suites passed: **50 passed, 2 PostgreSQL-only checks skipped, 224 assertions** on SQLite, plus **31 passed, 129 assertions** on PostgreSQL 16.13. A separate PostgreSQL atomic rollback check also passed (**1 test, 6 assertions**). Confirm, reopen, reconfirm, and rollback across official result and standings are covered.

### CMS / Public Regression

CMS publication and public CMS regression tests passed in the broader focused regression set. No public statistics route or CMS behavior was changed. The `/app/statistics` route is absent, while `/lts/statistics` is permission-gated.

The broader Task 9–15 LTS workflow and CMS regression set passed: **158 passed, 568 assertions**. LTS panel separation was included. Existing unrelated Platform and Tenant code was left untouched.

## Known Risks

- The existing 9 Composer security advisories remain unresolved and should be handled in a separate dependency-maintenance task.
- Browser rendering at real mobile/tablet viewport sizes was not exercised; table layout uses native Filament behavior plus horizontal overflow handling and has feature-test coverage.
- Statistics reflect recorded lineup/event facts. Any data correction must follow the existing result reopen, correction, and reconfirmation workflow before a rebuild.

## Input for Task 17

Public competition pages may consume `CompetitionPlayerStatistic` for top scorers and player discipline/appearance summaries. Public controllers should read this projection rather than recalculate match events in Blade. No public statistics UI or endpoint was added in Task 16.
