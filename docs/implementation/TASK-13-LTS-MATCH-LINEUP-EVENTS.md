# Task 13 — LTS Match Lineup, Live Operations & Events

## Objective

Add LTS-owned match lineups, a controlled operational lifecycle, and factual live-match events on the existing `CompetitionMatch` foundation. Preserve the Task 12 boundary: events produce a provisional score projection and do not create an official result or resolve bracket slots.

## Skills Used

Laravel and Filament implementation, PostgreSQL schema review, security review, test-driven development, codebase-memory lookup with source fallback, UI/UX review, and verification-before-completion.

## Match Operational Lifecycle

The existing `CompetitionMatch` lifecycle now supports `Scheduled → Live → AwaitingResult`. Operators record actual start and end timestamps. A match in `AwaitingResult` is read-only for events and awaits Task 14's official result workflow. Existing Draft, Postponed, and Cancelled behavior remains service-controlled.

## Status Extension

`CompetitionMatchStatus` adds `Live` and `AwaitingResult`, labels and status colors. The additive migration adds `actual_started_at` and `actual_ended_at` and updates PostgreSQL's `matches_status_valid` check. Match status and operational timestamps remain guarded from direct model mutation.

## Match Lineup

`MatchLineup` records a match's roster references, `starter` or `substitute` role, captain flag, display order, and timestamps. The match/roster pair is unique. Restrictive foreign keys preserve match and roster history. Mutations use `MatchLineupService`; changing or removing a lineup is permitted only before kickoff while the match is Scheduled.

## Verified Roster Integration

Lineup selection and server validation require a `Verified` `CompetitionRoster` from one of the match's resolved participants. Search results are lazy and capped at 50. A roster referenced by a lineup cannot be withdrawn until it has been removed from the lineup. Existing roster eligibility and verification behavior is reused.

## Captain Rule

Each participant may have zero or one captain in a match lineup. `MatchLineupService` validates this under the match lock, so two captains cannot be assigned to the same participant through competing updates.

## Match Start Requirements

Starting requires `match-events.manage`, an Active competition, a Scheduled match with kickoff time, two distinct resolved and still-approved entries in the same category, and at least one verified Starter for each participant. Unresolved winner/loser slots cannot start. The implementation does not impose an 11-player minimum or maximum.

## Match Events

`MatchEvent` records the match, beneficiary/event participant, event type, primary and optional secondary roster player, football minute, optional stoppage minute, server-assigned sequence, notes, actor, and timestamps. `MatchEventService` owns creation, correction, and deletion inside a transaction with the match locked. It validates the full resulting timeline after every mutation.

## Event Types

The initial event enum contains only `goal`, `own_goal`, `yellow_card`, `second_yellow_red`, `red_card`, and `substitution`. Secondary player is permitted only for substitutions. Sequence number is assigned by the service and is not operator-editable.

## Event Player Validation

Event teams must be the match's home or away entry. Goal and card actors must belong to the selected team and be on the match lineup. Own-goal actors belong to the opposing participant; `competition_entry_id` identifies the beneficiary. A substitution has distinct OUT and IN players from the same participant, both in the lineup. All actors must remain on verified rosters.

## Substitution State

`MatchPlayerStateService` derives field state by replaying the lineup and ordered events. Starters begin on field and substitutes off field. OUT must be on field; IN must be off field and not dismissed. The evaluator does not persist another state source.

## Dismissal State

Straight red and second-yellow-red dismiss the player and mark them off field. A dismissed player cannot return or score. Bench players may receive cards; a dismissed substitute cannot later enter. Goals and own goals require an eligible player currently on field.

## Timeline Ordering

`MatchEvent::scopeInTimeline()` orders by minute ascending, stoppage minute ascending with null first, then sequence ascending. Sequence is unique per match and assigned while holding the match lock. Gaps after corrections or deletion are allowed.

## Provisional Score Projection

`MatchEventScoreProjection` counts goals against the beneficiary entry, including own goals. It returns home and away totals labeled **Skor sementara**. Scores are calculated on read and are not persisted.

## Official Result Boundary

No `MatchResult`, official score fields, winner/loser, penalty outcome, result confirmation, or statistics projection was added. Ending a match only moves it to `AwaitingResult`; Task 14 must define how an authorized official result is confirmed or corrected.

## Bracket Non-Resolution

Live events and provisional scores do not resolve a Task 12 source slot. No bracket propagation or winner/loser calculation is performed. A scheduled match with unresolved source participants is rejected at start.

## Authorization

All operational mutations use existing `match-events.manage`; match scheduling remains governed by `matches.manage`, and viewing uses `matches.view`. Existing role bundles grant event operations to Competition Admin and Match Operator; Super Admin retains its existing full-access behavior. Content Admin and Finance Admin do not receive event-management permission. No roles, permission catalog entries, Platform rules, or Tenant rules were changed.

## Filament UI

The LTS match resource adds the dedicated operations page selected by the user at `/lts/matches/{record}/operations`. The page shows match status, actual start/end times, a provisional score label, distinct home/away lineup summaries, and the lineup and event relation managers. Scheduled matches expose start and lineup controls; live matches expose event entry, correction, deletion, and end controls; awaiting-result matches are read-only. Player search is lazy and bounded. Native Filament actions and confirmation dialogs provide keyboard-operable controls and validation messages. No custom CSS, JavaScript, or frontend dependency was added.

## Database Schema / Constraints

The additive migrations are:

- `2026_10_28_022834_add_operational_lifecycle_to_matches_table.php`
- `2026_10_28_023551_create_match_lineups_and_match_events_tables.php`

`match_lineups` has a unique match/roster constraint, restrictive match and roster foreign keys, and PostgreSQL role/order checks. `match_events` has a unique per-match sequence constraint, restrictive match/entry/roster foreign keys, a nullable actor foreign key using `SET NULL`, and PostgreSQL event-type, minute, stoppage, and sequence checks. No result or score columns were added.

## PostgreSQL Verification

Verified against PostgreSQL 16.13 using the application's configured PostgreSQL host and the isolated `liga_top_skor_task13_test` database. The full migration set completed. The Task 13 suite passed on PostgreSQL. Direct catalog queries confirmed the match status and event/lineup check constraints, the match/roster and match/sequence unique constraints, seven expected foreign keys and delete actions. After test transactions, `matches`, `match_lineups`, and `match_events` each had zero rows. Populated `ssb`, `lts_db`, and existing test databases were not reset or used for Task 13 tests.

## Tests

- Task 13 SQLite feature tests: 14 passed, 57 assertions.
- Focused and adjacent Task 08–12, LTS authorization, panel separation, and public CMS regressions: 132 passed, 496 assertions.
- Task 13 PostgreSQL 16.13 feature tests: 14 passed, 57 assertions.
- Pint on Task 13 PHP changes: passed.
- Targeted PHPStan on Task 13 models, services, resource, page, schema, and relation managers: no errors.
- `php artisan route:list --path=lts/matches --except-vendor`: four routes, including the operations page, all under `/lts`.

## Browser Verification

The operations route was rendered in feature tests and verified as unavailable under `/platform` and `/app`. Manual browser/mobile visual testing was not performed: Playwright is not installed in the project and no browser automation tool is available. No frontend build was needed because no frontend assets changed.

## Dependencies

None added or changed for Task 13.

## Composer Security Status

`composer audit --locked` still reports the same 9 advisories across the 5 packages recorded by Task 12: Filament, League CommonMark, Livewire, PhpSpreadsheet, and Symfony HttpFoundation. No advisory was introduced or resolved by Task 13; Composer files were not changed and no dependency remediation was attempted.

## Legacy Tournament Separation

Task 13 uses `CompetitionMatch`, `CompetitionRoster`, and LTS services only. Legacy Tenant `TournamentMatch`, its match events, and attendance workflows were not reused or modified.

## Regression Results

The final bounded SQLite regression run passed 132 tests and 496 assertions. The focused Task 13 suite also passed against PostgreSQL 16.13. LTS route checks confirm the operations page is registered only in the LTS panel; Platform and Tenant panel separation tests passed.

## Known Risks

- Existing Composer advisories remain unresolved and require a separately scoped dependency review.
- Manual browser checks at desktop, tablet, and mobile widths were unavailable; rendered page behavior is covered by feature tests, not screenshots.
- Official result, result correction/reopen, bracket advancement, standings, and statistics remain intentionally deferred to Task 14 or later.

## Input for Task 14

Implement `MatchResult` as the authoritative outcome. Require explicit authorized confirmation of the provisional projection, define correction/reopen rules, and resolve bracket source slots only from the official result. Do not treat the Task 13 projection as authoritative by itself.

## Commit / Push

NONE.

Task 13 is complete. Task 14 was not started.
