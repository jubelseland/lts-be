# Task 12 — LTS Match Core

## Objective

Establish the LTS fixture/match scheduling foundation and bracket match graph under `/lts`, using `CompetitionEntry` participants and leaving official results, events, lineups, standings, and advancement resolution to later tasks.

## Skills Used

Laravel, Filament, PostgreSQL, security, test-driven development, codebase-memory, and verification workflows. Existing project instructions and Task 01–11 documentation/source were consulted before implementation.

## Match Domain Model

`CompetitionMatch` is the application-owned match model and uses the `matches` table. It belongs to a `CompetitionCategory`; its competition is derived through that category. It may have no context, a `CompetitionGroup`, or a `CompetitionRound`, with a database check enforcing at most one context. Home and away participants are either direct `CompetitionEntry` references or explicit winner/loser source slots from earlier round matches. Match number is positive and unique within category. No score or result fields were introduced.

## PHP Model Naming

The model is singular `CompetitionMatch`; the table uses Laravel's conventional plural `matches`. Existing legacy Tenant-side `TournamentMatch` remains separate and unchanged.

## Match Context

Standalone matches and group matches use direct Entry participants. Round matches may use direct Entries or source slots. A source slot can reference only an earlier round in the same category, cannot source a cancelled match, cannot use the same outcome twice in one fixture, and must not create a cycle. Round order changes that would invalidate a source edge are rejected.

## Direct Participants

The service requires direct participants to be approved entries in the match category. Home and away cannot be the same Entry. For group fixtures, both entries must be assigned to the selected group. Creation is restricted to competitions in Registration or Active state.

## Group Matches

Group fixtures are scoped to a category and one group; both participants must have a matching group assignment. The group is protected from deletion while matches reference it. Groups do not become a second participant authority.

## Round Matches

Round fixtures are scoped to a category and one round. Direct or source-slot participants are validated by `CompetitionMatchService`. Round deletion and reordering are guarded when they could invalidate match references.

## Bracket Source Slots

The model records source match and source outcome (`winner` or `loser`) separately from direct Entry IDs. Filament source selectors are dependent on the selected round and bounded to 50 records. Labels resolve to match number and outcome rather than displaying only IDs.

## Bracket Graph Integrity

The service validates same-category and strictly earlier-round edges, rejects cancelled source fixtures, duplicate outcome use, and graph cycles. Source deletion is blocked while any dependent fixture references it; cancellation is blocked when a non-cancelled dependent exists. No winner is calculated in Task 12.

## Match Lifecycle

Statuses are Draft, Scheduled, Postponed, and Cancelled. New matches begin Draft. Status is not mass assignable. State transitions are performed through the service and permission-checked with `matches.manage`. Postponement and cancellation require a reason. Only safe draft matches can be deleted. The model guards direct status mutation and unsafe deletion.

## Scheduling

Scheduling requires a valid kickoff. Rescheduling is service-backed. Date/time parsing is rejected server-side when invalid. Schedule actions also verify the venue remains active while holding a fresh database row lock. Matchday, where provided, must be positive.

## Venue Integration

Matches may reference the existing Venue model. Scheduling requires an active Venue when one is selected. Venue remains optional; this work does not add or expand venue business management.

## Entry Withdrawal Integration

`CompetitionEntryLifecycleService` asks `CompetitionMatchService` to verify withdrawal safety before removing the Task 11 group assignment. Withdrawal is blocked if the Entry is directly referenced by a non-cancelled match. Source slots remain outcome references and do not duplicate Entries.

## Deletion / Cancellation Rules

Match deletion is restricted to safe drafts and is blocked if any source dependency exists. Cancellation preserves the record and requires a reason; a source match with active dependents cannot be cancelled. Group and Round records are guarded from destructive deletion where match references would be stranded.

## Authorization

The resource is registered only in the LTS panel at `/lts/matches`. It uses existing `matches.view` and `matches.manage` permissions; no role or permission catalog changes were added. Service mutations independently require `matches.manage`. Existing Task 04 bundles determine role access; users with view-only permission cannot mutate.

## Filament UI

The Filament 5 resource provides list/create/edit pages, server-side search and filters, readable participant/source labels, status reason descriptions, and service-backed schedule/reschedule/postpone/cancel/delete actions. Dependent selectors clear child state when a parent changes. Option queries are lazy and bounded. No custom JavaScript or CSS was added. Route verification reports three LTS routes: index, create, and edit. The feature test confirms `/platform/matches` and `/app/matches` are not exposed.

## Database Schema / Constraints

The additive migration `2026_10_28_005727_create_competition_matches_table.php` creates `matches` with UUID identity, category/group/round/Entry/venue references, context/source/status checks, positive number/matchday checks, category-number uniqueness, and restrictive foreign keys. PostgreSQL requires the self-referencing source-match foreign keys to be added after table creation; the migration does so. No vendor or unrelated table changes were made.

## PostgreSQL Verification

Runtime verification was performed against a newly created isolated database `liga_top_skor_task12_test` on PostgreSQL 16.13 in the local `ssb-pgsql` container. Migrations completed and the focused Task 12 suite passed against PostgreSQL: 19 tests, 50 assertions. Schema constraints and indexes were queried directly; the test database contained zero `matches` rows after the test transaction cleanup. Existing `liga_top_skor_test` and `ssb` databases were not used or reset.

## Tests

- Focused Task 12 SQLite feature suite: 19 passed, 50 assertions.
- Combined Task 12 and adjacent Task 08–11/LTS authorization regression suite: 83 passed, 295 assertions.
- Focused Task 12 PostgreSQL 16.13 suite: 19 passed, 50 assertions.
- Pint on Task 12 and related changed PHP files: passed.
- Targeted PHPStan analysis of Task 12 and related changed PHP files: no errors.
- `php artisan route:list --path=lts/matches --except-vendor`: exactly three routes, all under `/lts`.

## Browser Verification

Filament create/list behavior and readable labels were exercised through Livewire feature tests. Manual visual/browser verification was not performed because Playwright browser automation is not installed or available in this workspace. No frontend assets changed, so no frontend build was required.

## Dependencies

No dependency was added or changed for Task 12.

## Composer Security Status

`composer audit --locked` reports 9 advisories across 5 already-locked packages: Filament, CommonMark, Livewire, PhpSpreadsheet, and Symfony HttpFoundation. Task 12 changed no Composer files, so these are not introduced by this work. The prior Task 11 baseline had 5 advisories; the current locked audit includes four PhpSpreadsheet advisories. No dependency remediation was attempted within this task's boundary.

## Legacy Tournament Separation

Legacy Tenant `TournamentMatch` and its workflows were not modified. Task 12 is built around LTS `CompetitionMatch` and `CompetitionEntry` only.

## Regression Results

The combined focused and adjacent LTS regression run passed 83 tests and 295 assertions. The Task 12-specific suite passed on both SQLite and PostgreSQL 16.13. No Platform or Tenant authorization code was changed by Task 12.

## Known Risks

- Composer audit findings remain in existing locked dependencies and need a separately scoped dependency/security review.
- Manual visual checks at mobile/tablet/desktop widths were unavailable; responsive layout uses native Filament schema/table behavior and was covered by Livewire rendering tests, not browser screenshots.
- Geographic access scoping remains deferred as designed; Task 12 does not add regional/zone authorization.
- Bracket outcome resolution and official results are intentionally not implemented.

## Input for Task 13

Task 13 can build on `CompetitionMatch` fixtures and the existing verified roster lifecycle. Match winner/loser source slots are structural references only; an official result workflow must later resolve those outcomes. No match events, lineups, or standings are implied by this foundation. Keep Task 13 mutations behind LTS RBAC and the match service boundary.

## Commit / Push

NONE.

Task 12 is complete. Task 13 was not started.
