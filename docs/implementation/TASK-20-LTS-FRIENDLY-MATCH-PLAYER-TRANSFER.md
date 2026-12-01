# Task 20 — Friendly Match Workflow & Player Transfer

## Objective

Add an LTS-only shortcut for creating Friendly matches using the existing Competition and Match domains, and add an auditable Player transfer workflow that updates canonical PlayerClubMembership history atomically.

## Skills Used

- `reverse-engineer-anything` — source-level discovery of the existing Competition, Match, public experience, membership, roster, and authorization paths. No binary or runtime reverse-engineering was needed.
- `laravel-specialist` — Eloquent models, migrations, lifecycle services, transactions, and tests.
- `laravel-filament` — Filament v5 pages, resources, forms, tables, and record actions.
- `postgres-best-practices` — partial index, foreign-key delete rules, row locking, and disposable PostgreSQL verification.
- `security-and-hardening` — server-side participant and membership checks, permission checks, and immutable audit history.
- `test-driven-development` — focused Friendly and transfer tests were written and observed failing before their implementation was completed.
- `ui-ux-pro-max` — reuse of the existing Filament LTS patterns and review of the quick-create and review flows.
- `verification-before-completion` — final tests, migration checks, route checks, Composer audit, and workspace review.
- `codebase-memory` — structural exploration was attempted. The graph index did not cover the current untracked Task 08–20 implementation, so source search and direct file inspection were used as the evidence source.

## Friendly Match Architecture

No Friendly-specific model or table was added. `FriendlyMatchService` validates the Friendly-specific context and delegates draft creation to `CompetitionMatchService`. The saved record is an ordinary `CompetitionMatch` in `matches`.

Friendly drafts have no group or round and use direct home and away `CompetitionEntry` slots. Both entries must be approved entries in the selected category, and they must differ. The parent Competition must be Friendly and in Registration or Active status. Optional venues must be active.

## Friendly Competition Reuse

The existing `CompetitionType::Friendly` enum value and Indonesian label `Persahabatan` are reused. No duplicate type flag, Competition, Category, Club, Entry, or participant is created by the shortcut. Operators configure and approve those records through their existing workflows.

## Friendly Quick Workflow

The LTS panel now has `/lts/friendly-matches`, a page in the `Kompetisi` navigation group. It lists existing upcoming and recent Friendly matches with Competition, Category, participants, status, kickoff, Venue, and links to canonical Match edit/operations screens. The create action uses searchable, bounded result queries for Compatible Friendly Competitions, dependent Categories, approved Entries, and active Venues. Changing Competition or Category clears dependent selections; home and away choices exclude each other.

## Match Engine Reuse

After draft creation, scheduling and operations remain in the existing Match resource and lifecycle. No Friendly-specific lineup, event, result, or confirmation path was introduced. `FriendlyMatchService` authorizes with `matches.manage`; page access supports `matches.view` and `matches.manage`.

## Friendly Public Behavior

Friendly Competitions continue to use `/competitions` and `/matches`; no public Friendly route was added. The public Competition page retains the existing `Persahabatan` type label. Since the repository has no category flag for competitive Friendly tables, standings are suppressed for Friendly Competition types: the public standings tab is omitted, the standings endpoint returns 404, the LTS standings selector excludes Friendly Competitions, and the standings rebuild service returns no projection for Friendly categories. Existing player statistics eligibility remains based on the canonical completed/confirmed Match and roster flow; no separate Friendly statistics logic was added.

## Player Transfer Architecture

`PlayerTransfer` records workflow and audit data only. `PlayerClubMembership` remains the affiliation source of truth. No current-club field, Club self-service, transfer-window, loan, dual registration, or transfer-finance behavior was added.

## PlayerTransfer

The new UUID-backed `player_transfers` table stores the Player, exact source membership, destination Club, effective date, request reason, status, request/review/cancellation actors and times, decision reasons, and resulting membership reference. Actor foreign keys are nullable on actor deletion; operational and membership references restrict deletion. The transfer model prevents request identity edits, unauthorized lifecycle status edits, and deletion.

`PlayerTransferStatus` contains only Pending, Approved, Rejected, and Cancelled, with the requested Indonesian labels. Pending is the only state that can transition to a terminal state.

## Transfer Lifecycle

Creation always assigns Pending server-side. The source membership must belong to the Player, remain open, and be that Player’s open membership. The Player and destination Club must be active; destination must differ from source. Only one Pending request per Player is allowed. Rejection and cancellation require a reason. Decided transfers cannot be reopened or deleted; a new request creates a new audit record.

## Membership Source of Truth

`PlayerTransferService` validates the exact selected membership and calls `PlayerClubMembershipService::transfer()` for affiliation changes. The existing Player membership history remains canonical and readable in the Player resource.

## Effective Date Semantics

The effective date must be after the source membership start. Membership dates are inclusive: source membership ends on the day before the effective date, and destination membership starts on the effective date. Future effective dates are supported without a scheduler. Existing overlap checks reject a date that conflicts with another interval.

## Transfer Approval

Approval checks the Pending status again under lock and revalidates Player, source membership, destination Club, and effective date. It records the reviewing LTS user and time and stores the created membership ID as `resulting_membership_id`.

## Transfer Atomicity

Approval runs inside a database transaction and locks the Player and transfer before membership mutation. `PlayerClubMembershipService::transfer()` locks and revalidates the Player, source membership, destination, and interval state. Source closure, destination membership creation, and transfer approval therefore commit or roll back together. A failure injection test confirms the source stays open and the transfer stays Pending if destination membership creation throws.

## Roster / Match / Statistics History

The transfer test keeps the verified roster’s `verified_club_membership_id`, CompetitionEntry Club, canonical Match participant references, match-event roster reference, and CompetitionPlayerStatistic roster reference unchanged after approval. No Entry or roster is moved to the destination Club.

## Authorization

Existing permissions are used: `players.view` / `players.manage` for transfers and `matches.view` / `matches.manage` for Friendly matches. Resource and action mutations call permission-checked application services. No role-name checks or new permission keys were added.

## LTS Admin UI

The Transfer Pemain resource is registered only with the LTS panel at `/lts/player-transfers`, under `Klub & Pemain`. Its searchable creation form limits results to active Players and active destination Clubs and shows the Player’s current source membership. Transfer detail shows the source and destination, date semantics, request and decision context, status, and resulting membership. Pending records offer approve, reject, and cancel actions; terminal records are read-only. Existing membership history remains available through the Player resource. Browser viewport and modal behavior were not directly inspected.

## Database Schema / Constraints

Only one Task 20 table was added: `player_transfers`. It has RESTRICT foreign keys for Player, source membership, destination Club, and resulting membership, and nullable actor foreign keys with null-on-delete behavior. A PostgreSQL status CHECK limits statuses to the four supported values. A PostgreSQL/SQLite partial unique index enforces one Pending transfer per Player. No Friendly table or other Task 20 schema change was added.

## PostgreSQL Verification

PostgreSQL 16.13 was available in the local Docker environment. The full migration set was applied to a newly created disposable database named `liga_top_skor_task20_test`; the populated `ssb` database was not used. The Task 20 focused tests then passed against that PostgreSQL database: 20 tests, 90 assertions. Direct catalog inspection confirmed the partial unique index, status CHECK, and expected foreign-key delete rules. PostgreSQL transaction rollback, future effective date, approval, authorization, and Friendly boundaries were exercised by the focused test suite.

## Tests

- SQLite focused Task 20 tests: 22 passed, 95 assertions, including direct service authorization checks.
- PostgreSQL focused Task 20 tests: 22 passed, 95 assertions.
- Bounded adjacent regression suite covering Tasks 08–19, LTS authorization/panel separation, public Competition experience, and Task 20: 192 passed, 2 skipped, 826 assertions. The two skipped tests are reported by Pest as skipped; they are not Task 20 failures.
- `php artisan route:list` confirmed one Friendly page route and only the expected Transfer index/create/view routes under `/lts`.
- `git diff --check` passed. Git emitted line-ending normalization warnings for already-dirty, unrelated workspace files; this task did not edit those files.

## Browser Verification

Not performed. No configured browser automation/runtime was available for this session, and no browser dependency was installed. Filament-native responsive components and narrow query result limits were used.

## Dependencies

None added by Task 20. No Composer or frontend dependency change was made for this task.

## Composer Security Status

`composer audit` reports 9 advisories across 5 packages, matching the documented pre-Task-20 baseline. No broad update was run. This remains a Task 21 release review item.

## Legacy Separation

No legacy Student, Squad, Tournament, Tenant membership, Platform user, or Tenant authorization behavior was reused or modified as LTS transfer truth. No public transfer endpoint or history was added.

## Regression Results

The bounded adjacent suite passed as recorded above. Existing unrelated project tests skipped by their own conditions remain outside this task. The relevant regression suite includes football foundation, Entry, Roster, Match operations/results, Standings, player statistics, public Competition, finance/notifications, LTS authorization, and panel separation.

## Known Risks

- Friendly standings are currently disabled for all Friendly Competitions because the codebase has no explicit category-level competitive-table setting. If a future Friendly event needs standings, introduce and review that business distinction in a later task.
- The dependency audit baseline contains 9 advisories across 5 packages; Task 21 should determine release impact and upgrade sequencing.
- Responsive/browser interaction was not smoke-tested in an actual browser.
- No concurrent multi-connection stress test was run; row locking and database uniqueness provide the implemented safeguards.

## Input for Task 21

Audit the new transfer and Friendly flows as part of final release review, including browser/responsive behavior, concurrent transfer requests/approvals, and the existing Composer advisories. Decide whether any Friendly Competition needs an explicit competitive standings mode before enabling standings for such events.

