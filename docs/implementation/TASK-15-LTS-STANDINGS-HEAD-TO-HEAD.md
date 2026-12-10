# Task 15 — LTS Standings, Points & Head-to-Head

## Objective

Implement rebuildable, LTS-only category/group standings from confirmed official match results. This task does not add public standings, qualification, or bracket-seeding behavior.

## Skills Used

Laravel/Filament implementation, test-driven development, PostgreSQL schema review, implementation planning, and pre-completion verification.

## Source-of-Truth Boundary

Competition matches, confirmed results, approved entries, category rules, and group assignments remain authoritative. `competition_standings` is a disposable projection and can be rebuilt. Tenant and legacy academy tournament code was not changed.

## Standings Scope

Only matches with `COMPLETED` match status and a related `CONFIRMED` result count. Calculations use official base scores; penalty shootout totals do not affect standings. Categories with groups produce independent group tables using assigned approved entries. Categories without groups produce a category-level table from context-free fixtures. Round matches are excluded.

## CompetitionStanding Projection

Added UUID-backed rows with rank, played, wins, draws, losses, goals for/against/difference, points, unresolved-tie marker, and rebuild timestamp. Restrictive foreign keys protect category, group, and entry references. Partial unique indexes cover category-wide and grouped scopes, including PostgreSQL's nullable-group case.

## Scoring Rules

Categories default to 3/1/0 points for win/draw/loss and the ordered criteria GD, GF, head-to-head points, head-to-head GD, and head-to-head GF. Server-side model validation rejects negative points and invalid/duplicate criteria. Rules can only be changed while the parent competition is Draft or Registration; the Filament fields follow the same lifecycle restriction.

## Tie-Break Rules

Configured criteria are evaluated in order. A criterion partitions only entries still tied at that point; following criteria apply within those subgroups. Head-to-head values use confirmed base scores among the current tied subset. Sporting ties still unresolved after all configured criteria are marked `is_tied`. A normalized display-name and stable-ID order is used only to provide deterministic display rank, not as a sporting criterion.

## Head-to-Head Engine

The rebuild service derives mini-table totals from eligible matches already loaded for the relevant category/group scope. It supports two-entry and multi-entry ties and recomputes head-to-head metrics for each remaining tied subset.

## Multi-Team Tie Handling

When a criterion separates some entries but leaves a subgroup tied, only that subgroup advances to the next criterion. Tests cover a three-entry tie whose head-to-head values split one entry while the remaining pair continues through the configured criteria.

## Technical Tie Fallback

If configured sporting criteria do not separate entries, all remaining entries retain `is_tied = true`; deterministic name/ID ordering yields display ranks without claiming a sporting result.

## Result Confirmation Integration

`MatchResultService` rebuilds the affected standalone category or group after confirmation, inside the existing result transaction. A rebuild failure rolls back both result and match lifecycle changes.

## Result Reopen Integration

Reopening a result rebuilds the affected scope in the same transaction, removing the reopened match's contribution. Reconfirmation with changed scores replaces the previous projection values.

## Projection Rebuild

`StandingsService` exposes category and group rebuild operations. Rebuilds lock category then group consistently, calculate an entire scope, replace current projection rows, and remove stale rows. This makes repair independent of incremental history.

## Authorization

The LTS standings page requires existing `statistics.view`; its explicit rebuild action separately requires `statistics.rebuild`. Category scoring configuration uses `competitions.manage`. No new roles, permission keys, Platform authorization, or Tenant authorization were added.

## Filament UI

Added a read-only page at `/lts/standings` under the LTS `Kompetisi` group with Competition → Category → optional Group selection and a manual rebuild action. It has no standing create/edit/delete actions. The route is registered only in the LTS panel; `/platform/standings` and `/app/standings` are not exposed.

## Database Schema / Constraints

Two additive migrations add category scoring rules and `competition_standings`. PostgreSQL enforces nonnegative scoring and projection values plus positive rank. Separate partial unique indexes enforce one entry row per category-wide scope and one per category/group scope. Delete restrictions prevent projection references from being cascaded away.

## PostgreSQL Verification

PostgreSQL 16.13. A new disposable database `liga_top_skor_task15_test` was confirmed absent, then created. All application migrations ran successfully against it. All 20 Task 15 tests passed on PostgreSQL (91 assertions). Direct catalog inspection confirmed both partial unique indexes and the scoring/projection check constraints. No existing `ssb`, Task 12/13/14 database was reset or modified.

## Tests

- `tests/Feature/LtsStandingsTest.php`: 20 passed, 91 assertions on SQLite and PostgreSQL.
- Bounded LTS regression set (`LtsStandingsTest`, `LtsMatchResultTest`, `LtsCompetitionMatchTest`, `LtsCompetitionStructureTest`, `LtsPanelSeparationTest`, `LtsAuthorizationTest`): 99 passed, 352 assertions on SQLite.
- PHPStan level 8 on the Task 15 service, models, page, and category relation manager: no errors.
- Pint on Task 15 PHP files: passed.
- Route inspection: `/lts/standings` is registered in the LTS panel.

## Browser Verification

Not performed. `npm ls playwright --depth=0` found no project-local Playwright installation; no browser tooling was installed. Filament/Livewire page access, filtering, and authorization were covered by feature tests.

## Dependencies

No dependency was added or changed for Task 15. No frontend assets or JavaScript were added.

## Composer Security Status

`composer audit --locked --no-interaction` reports 9 advisories across 5 packages (Filament, league/commonmark, Livewire, PhpSpreadsheet, and Symfony HttpFoundation). Task 15 changed no Composer files or dependencies; these advisories are outside this task's dependency changes and were not remediated here.

## Legacy Tournament Separation

The standings service consumes only LTS `CompetitionMatch`, `MatchResult`, `CompetitionEntry`, and group/category records. Legacy academy tournament behavior was not modified.

## Regression Results

The 99-test bounded LTS regression set passed. Standings routes and permission boundaries were verified. No Platform or Tenant source was changed by Task 15.

## Known Risks

- Browser-level visual/responsive verification remains outstanding because Playwright is not installed.
- Composer audit reports the advisories listed above; no package update was included in this task.
- Deterministic fallback ranks unresolved sporting ties for display; consumers must honor `is_tied` rather than interpret rank as a tie-break result.

## Input for Task 16

Task 16 may consume `CompetitionStanding` as a rebuildable LTS projection and should continue treating confirmed match results, approved entries, and group assignments as source of truth. No Task 16 implementation was started.

## Commit / Push

None, per instruction.
