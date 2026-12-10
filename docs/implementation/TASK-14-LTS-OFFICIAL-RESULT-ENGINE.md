# Task 14 — LTS Official Result Engine & Bracket Resolution

## Objective

Add an LTS-owned official result workflow for `CompetitionMatch`. Match events remain factual records and provide only a provisional score. A result becomes authoritative only after an authorized LTS operator explicitly confirms it.

This task does not add standings, statistics, public result pages, a result API, or legacy academy tournament integration.

## Skills Used

- `codebase-memory` for initial structural lookup; source review was used where the graph did not cover Task 13 files.
- `reverse-engineer-anything` for target selection. The repository is available as complete source, so the skill's source-first guidance applied and no binary/runtime reverse-engineering tool was needed.
- `laravel-specialist` for Eloquent models, services, transactions, migrations, and Pest coverage.
- `laravel-filament` v5 namespaces/actions/forms guidance for the existing Match operations page.
- `postgres-best-practices` for one-to-one integrity, PostgreSQL checks, foreign keys, row locks, and transaction behavior.
- `security-and-hardening` for server-side permission checks, guarded state changes, and downstream integrity.
- `test-driven-development` for result, discrepancy, bracket, correction, and completion behavior.
- `ui-ux-pro-max` for a clear provisional-versus-official review, conditional penalty fields, mismatch explanation, and correction warning within the existing Filament UI.
- `documentation-and-adrs` for the requested implementation report.
- `verification-before-completion` for final test, migration, route, and dependency verification.

## Official Result Architecture

The source-of-truth chain is:

```text
MatchEvent → provisional event score → operator review → MatchResult
                                                   └→ CONFIRMED is authoritative
```

`MatchEventScoreProjection` remains a read-only calculation. Ending a match still changes it to `AWAITING_RESULT`; no result is automatically created or confirmed. The official result belongs to `CompetitionMatch` through a one-to-one relation and is stored only in `match_results`.

## MatchResult

`MatchResult` stores one row at most per match, enforced by a unique `competition_match_id`. The row contains status, home/away base scores, decision method, nullable penalty tally, discrepancy reason, notes, confirmation actor/time, and latest reopen actor/time/reason. Scores are not added to `matches`; winner and loser IDs are not persisted.

The `MatchResultStatus` enum contains only `DRAFT` and `CONFIRMED`. A new result is forced to `DRAFT`, including when a submitted form attempts to supply a different status. Confirmed results cannot be edited directly, and normal hard deletion is blocked. Correction reuses the same result row.

`MatchResult::scopeConfirmed()` provides a reusable confirmed-result query boundary for later consumers.

## Match Status Extension

`CompetitionMatchStatus` adds exactly `COMPLETED`. The ordinary transition is `AWAITING_RESULT → COMPLETED`. The enum does not permit a generic `COMPLETED → AWAITING_RESULT` transition. The model requires the result-workflow authorization flag for either result-owned transition, so a generic match action cannot complete or reopen a match.

The PostgreSQL status check now includes `completed`. The Task 12 winner/loser source-slot checks were also expanded to permit a resolved `*_entry_id` while retaining the source type and source match ID. Rollback refuses to restore the old unresolved-only constraint if a resolved source slot or completed match remains.

## Result Lifecycle

1. A match must be `AWAITING_RESULT` before a draft can be saved.
2. Draft edits do not change match status, bracket slots, standings, or statistics.
3. Confirmation requires `results.manage`, a valid draft, two distinct approved participants in the match category, projection reconciliation or a discrepancy reason, and safe downstream resolution.
4. One transaction confirms the result, records actor/time, completes the match, and resolves downstream slots. Any validation or database failure rolls all of those changes back.
5. Reopening requires a nonblank reason and uses the same transaction boundary. It returns the match to `AWAITING_RESULT` and the same result row to `DRAFT`.

## Decision Methods

`MatchResultDecisionMethod` contains `REGULAR_TIME`, `EXTRA_TIME`, and `PENALTIES`, labeled `Waktu Normal`, `Perpanjangan Waktu`, and `Adu Penalti`.

Regular-time and extra-time results require penalty fields to be null. A penalties result requires a tied base score plus two nonnegative, present, unequal penalty scores. The penalty tally determines advancement but is not added to the official football score. Individual penalty attempts are not recorded.

## Outcome Derivation

`MatchResultOutcome` derives `HOME_WIN`, `AWAY_WIN`, or `DRAW` from the base score, except that a valid penalties decision uses the penalty tally to derive winner and loser. `winnerEntry()` and `loserEntry()` resolve through the match's home/away `CompetitionEntry` relationships. A draw has no winner or loser. No outcome is stored redundantly.

## Provisional vs Official Score

The review form may be prefilled with the current `MatchEventScoreProjection` for operator convenience. The result remains a draft until explicit confirmation. The operations page labels the projection `Skor sementara`; the completed-match section is labeled `Hasil Resmi` and displays the official score, penalty tally when applicable, method, confirmer/time, event comparison, discrepancy reason, and latest correction reason.

No event is created, deleted, or rewritten when an official result is confirmed or reopened.

## Discrepancy Handling

Confirmation compares the official base score with the event projection. If they differ, `discrepancy_reason` is required server-side. The form explains both scores and tells the operator when an explanation is required. The mismatch is displayed with a warning treatment and explanatory text; it does not block a valid reviewed official score indefinitely.

## Result Confirmation

`MatchResultService` owns draft upsert, validation, projection comparison, confirmation, outcome use, bracket resolution, and correction. It locks the match and competition and performs database writes transactionally. The service validates stored score/method invariants again at confirmation rather than trusting the submitted form or a previous draft validation.

## Bracket Resolution

Only a confirmed result can populate source slots. A `WINNER` slot receives the derived winner Entry; a `LOSER` slot receives the derived loser Entry. Source type and source match ID remain unchanged. The service only updates the dependent side's resolved Entry ID; kickoff, venue, match number, round, and the unrelated participant are preserved.

Resolution supports dependent matches in `DRAFT`, `SCHEDULED`, or `POSTPONED`. It rejects a participant collision and refuses to mutate `LIVE`, `AWAITING_RESULT`, or `COMPLETED` dependents. A draw cannot satisfy an active winner/loser dependency. Cancelled dependents are ignored during initial resolution.

`CompetitionMatchService` rejects creating a new source slot from an already completed match. A bracket source must be configured before its official result is confirmed.

## Winner / Loser Resolution

Base-score wins determine the advancing Entry directly. For a tied base score decided by penalties, the unequal shootout tally determines the advancing Entry. Group/standalone draws remain valid when no active downstream slot needs a winner or loser. No arbitrary advancement rule is applied to a draw.

## Result Reopen / Correction

`Buka Kembali Hasil` is available only to users with `results.manage` on the existing Match operations page. It requires a reason. Reopening clears only resolved Entry IDs in slots whose source match is the match being reopened; it retains source provenance and all unrelated match fields. The existing result row retains the latest reopen actor/time/reason and can be corrected and reconfirmed through the normal validations.

Events are not reopened. After correction the match remains `AWAITING_RESULT`, so Task 13 event mutation rules continue to reject event edits.

## Downstream Safety

Reopening is blocked if any referenced downstream match is `LIVE`, `AWAITING_RESULT`, or `COMPLETED`, or if it has any event or lineup. A downstream match in `DRAFT`, `SCHEDULED`, `POSTPONED`, or `CANCELLED` is safe only when it has no events or lineup. The first three states and `CANCELLED` may have only the affected source-derived participant cleared. Direct participants and the opposite slot are preserved.

## Competition Completion Guard

An `ACTIVE → COMPLETED` transition fails while any non-cancelled match in the competition is not `COMPLETED` with a `CONFIRMED` result. The check exists in `CompetitionLifecycleService` and the Competition model's guarded status path. Cancelled matches do not require a result; a competition with no matches is not blocked.

## Authorization

Viewing continues to use `matches.view` (with existing match-management access behaving as before). Saving, confirming, and reopening require an active LTS user with `results.manage` in the service itself. Existing Task 04 bundles already grant it to Super Admin, Competition Admin, and Match Operator, and not to Content Admin or Finance Admin. No permission key, role bundle, Platform authorization, Tenant authorization, or SSB authorization was changed.

## LTS Admin UI

The existing `/lts/matches/{record}/operations` page now provides draft-save, explicit confirmation, and reason-required reopen actions. It shows the provisional projection separately from the official result, uses native Filament v5 controls, and displays penalty fields only for `PENALTIES`. There is no top-level Results resource, no CSS/JavaScript change, no public result page, and no public API.

Route inspection confirmed the four match routes remain under `/lts/matches`, including the operations page. `/platform/matches/{record}/operations` and `/app/matches/{record}/operations` remain unavailable in the feature test.

## Database Changes

Additive migrations:

- `2026_10_28_064504_create_match_results_table`
- `2026_10_28_064505_extend_matches_status_for_completed`

Application-owned `match_results` columns are UUID identity, unique/restricted match FK, status, two integer scores, decision method, nullable penalty scores, discrepancy reason, notes, confirmation/reopen timestamps and nullable LTS actor FKs, and timestamps. Actor deletion uses `SET NULL`; deleting a match is restricted while its result exists. PostgreSQL checks enforce result status, decision method, nonnegative scores, and penalty semantics. No vendor tables were added or modified.

`matches` has no official score columns. Its PostgreSQL status check includes `completed`; its source-slot checks now accept resolved Entries without losing source provenance.

## PostgreSQL Verification

**PASS** against PostgreSQL 16.13 in the explicitly disposable `liga_top_skor_task14_test` database on the configured `postgres` container. The Task 14 test process applied the full migration set to this new database and ran all focused result tests there: **20 passed, 71 assertions**. Catalog inspection confirmed the match status check, resolved-source checks, result status/decision/score/penalty checks, one-result unique constraint, and restrictive/set-null foreign keys. After the test transactions, `matches` and `match_results` each contained zero rows.

The populated `ssb` database and retained prior Task databases were not reset or used.

## Tests

- Task 14 SQLite focused suite: **20 tests passed** as part of the final bounded run.
- Task 14 PostgreSQL 16.13 focused suite: **20 passed, 71 assertions**.
- Combined LTS football, match/operations, group/round, entry/roster, LTS authorization/panel, and CMS/public regression selection: **173 passed, 612 assertions** on SQLite.
- Additional Platform/Tenant authorization and legacy tournament integration selection: **25 passed** and one unrelated existing `Phase9AuthorizationTest` failure. It expects the label `Cedera`; current source returns `Riwayat Cidera`. No Task 14 code changes that label.
- Targeted PHPStan over the Task 14 implementation and adjacent changed models/services: **no errors**.
- Pint completed on the PHP files changed for this task.
- Route list confirmed four `/lts/matches` routes.
- The full application test suite and app-wide static analysis were not run.

## Browser Verification

Not performed. `npm ls playwright --depth=0` showed Playwright is not installed. Filament HTTP rendering and the result draft action were exercised through feature tests. No Playwright or other frontend dependency was installed.

## Dependencies

None added or updated for Task 14. Filament 5.7.8 and Laravel 13.30.1 are the installed versions inspected for this work.

## Composer / Security Status

`composer audit --locked --no-interaction` reports **9 advisories across 5 already-locked packages**: Filament, League CommonMark, Livewire, PhpSpreadsheet, and Symfony HttpFoundation. The Task 13 baseline also recorded nine advisories across these five packages. Composer files were not changed for Task 14; no advisory was introduced or remediated here.

## Legacy Tournament Separation

No Tenant `TournamentMatch`, legacy match/result field, academy result workflow, or Tenant tournament resource was reused or changed. There is no dual-write or import. Results use only `CompetitionMatch`, `CompetitionEntry`, `MatchEvent`, and the LTS RBAC boundary.

## Known Risks

- No multi-process contention/load test was run. Row locks and transactions were exercised in SQLite/PostgreSQL behavior tests, but simultaneous operator stress remains unmeasured.
- Browser/mobile viewport and keyboard smoke testing was unavailable because Playwright is absent.
- Nine pre-existing Composer advisories remain unresolved and need a separate dependency review.
- The unrelated `Phase9AuthorizationTest` navigation-label mismatch remains untouched.
- Standings and statistics are not built in this task. Future consumers must filter only `matches.status = completed` with a related `match_results.status = confirmed`.

## Files Changed

- `app/Enums/CompetitionMatchStatus.php`
- `app/Enums/MatchResultStatus.php`
- `app/Enums/MatchResultDecisionMethod.php`
- `app/Enums/MatchResultOutcome.php`
- `app/Models/CompetitionMatch.php`
- `app/Models/MatchResult.php`
- `app/Models/Competition.php`
- `app/Models/LtsUser.php`
- `app/Services/CompetitionLifecycleService.php`
- `app/Services/CompetitionMatchService.php`
- `app/Services/MatchResultService.php`
- `app/Filament/Lts/Resources/Matches/CompetitionMatches/CompetitionMatchResource.php`
- `app/Filament/Lts/Resources/Matches/CompetitionMatches/Pages/ViewCompetitionMatchOperations.php`
- `app/Filament/Lts/Resources/Matches/CompetitionMatches/Schemas/CompetitionMatchOperationsInfolist.php`
- `database/factories/MatchResultFactory.php`
- `database/migrations/2026_10_28_064504_create_match_results_table.php`
- `database/migrations/2026_10_28_064505_extend_matches_status_for_completed.php`
- `tests/Feature/LtsMatchResultTest.php`
- `tests/Feature/LtsMatchOperationsTest.php` (updated Task 13 assertions to prove match end does not auto-create a result)
- `docs/implementation/TASK-14-LTS-OFFICIAL-RESULT-ENGINE.md`

## Input for Task 15

Standings may consume only matches where `matches.status = completed` and the related `match_results.status = confirmed`. Use the confirmed result's base score as the official score; penalty tallies decide advancement and are not added to the match score. Task 14 does not calculate points, goal difference, head-to-head, or standings. Task 16 may consume factual events from eligible completed matches for goals, cards, and discipline under its own event eligibility rules.

## Commit / Push

NONE.

Task 14 is complete. Task 15 was not started.
