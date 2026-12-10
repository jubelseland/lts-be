# Task 10 — LTS Roster & Player Verification

## Objective

Add LTS-only competition roster registration, eligibility checks, private player-document handling, and verification workflow on top of Tasks 08–09. The work does not implement matches, transfers, public football pages, or generated ID cards.

## Skills Used

- `codebase-memory` for structural exploration, with source files used to verify indexed results.
- `writing-plans` and `executing-plans` for the implementation sequence.
- `test-driven-development` for the eligibility and lifecycle invariants.
- Laravel / Filament, PostgreSQL, security, and verification guidance for implementation and review.

## PostgreSQL Preflight

- Reused the existing Docker PostgreSQL service `ssb-pgsql` on host port 5434.
- Applied changes only to the isolated `liga_top_skor_test` database. The populated `ssb` database was not targeted.
- Runtime version: PostgreSQL 16.13.
- Before applying the final migration change, checked migration status; rolled back only the two latest Task 10 migrations and reapplied them. No reset, wipe, or fresh migration command was used.

## Domain Architecture

`CompetitionRoster` links an existing approved `CompetitionEntry` to a `Player`. The competition, category, and club remain derived through the entry; they are not duplicated on the roster. Roster persistence and transitions are handled by application services and scoped to LTS permissions.

## CompetitionRoster

The `competition_rosters` table stores UUID, entry, player, optional jersey number, status, review and withdrawal audit fields, the verified club-membership reference, and timestamps. A filtered unique index allows at most one Pending or Verified roster row for a player in a given entry; Rejected and Withdrawn history does not block a later registration.

## Roster Lifecycle

New roster rows start Pending. Supported transitions are Pending → Verified, Rejected, or Withdrawn, and Verified → Withdrawn while the competition is in Registration. Rejected and Withdrawn records are terminal. Direct status changes and hard deletion are rejected by the model; service methods authorize the transition and record actor, time, and reason/notes.

Roster additions and verification lock the relevant entry, competition, club, category, and player records in a consistent order before checking and writing state. The filtered unique index remains the final duplicate-registration guard. Row-lock behavior was exercised by the PostgreSQL workflow tests; a separate multi-process concurrency/load test was not run.

## Eligibility Rules

`CompetitionRosterEligibilityService` returns a normalized result with failure codes/messages, reference date, and matched membership. It checks approved entry, Registration phase, active player, active entry club, active category, category birth-date bounds, active club membership on the reference date, and roster capacity.

### Eligibility Reference Date

Use `Competition.starts_on` when present. Otherwise use today in `config('app.timezone')`.

### Club Membership Eligibility

The player must have a `PlayerClubMembership` for the entry's club where `started_at` is on or before the reference date and `ended_at` is null or on/after it. The membership is stored on a verified roster as an audit snapshot reference.

### Birth-Date Eligibility

Category dates are inclusive: the player's date of birth may equal either configured boundary. No age is inferred from a category label such as U-13.

### Roster Size

An optional category cap counts Pending and Verified rows. Rejected and Withdrawn rows do not consume capacity. Checks run again inside the locked service transaction. Jersey number is optional and constrained to 1–99; uniqueness is not assumed.

## CompetitionCategory Extensions

The existing category gains nullable `eligible_birth_date_from`, `eligible_birth_date_to`, and `max_roster_size` fields. Reversed date bounds and non-positive caps are rejected. `max_roster_size` is a nullable integer, avoiding the lower ceiling of a small integer for later category configuration.

## PlayerDocument

`player_documents` stores player, document type, private path, sanitized original filename, MIME type, byte size, optional issue/expiry dates and notes, creator, and timestamps. It deliberately stores no national identity number or document contents in the database and has no document verification status. Hard deletion is blocked to retain history; no retention/purge workflow is defined in this task.

## Private Storage / Security

The `lts-private` local disk points to `storage/app/private/lts`, outside the public storage root and public symlink. Accepted uploads are PDF, JPEG, PNG, and WebP up to 10 MB, stored with random filenames. Download uses `/lts/player-documents/{document}/download` behind `auth:lts`; the controller checks active LTS user and `players.verify` or `rosters.verify`, then returns private/no-store and `nosniff` headers. There is no public file URL. No frontend package or Composer dependency was added.

## Verification Workflow

Roster verification re-runs eligibility against locked current records; a stale precheck cannot approve a now-ineligible player. Rejection and withdrawal require a non-empty reason. Verification stores the matched membership, reviewer, review timestamp, and optional notes. Player documents are visible to users authorized to verify players/rosters; only `players.verify` users can upload through the player document manager.

## Approved Entry Integration

The roster UI only offers approved entries. The service independently rejects any non-approved entry, so the select options are not treated as an authorization or integrity boundary.

## Competition Activation Guard

Moving a competition from Registration to Active is rejected while an approved entry has a Pending roster row. The check exists in both the competition lifecycle service and the model's guarded transition path. Existing Task 09 submitted/under-review entry guard remains in place.

## ID Card Foundation

This task establishes verified roster and player-document data that a later ID-card workflow can read. It does not generate, store, expose, or print cards, and it does not add ID-card-specific fields.

## Authorization

Existing Task 04 permissions are used: `rosters.view`, `rosters.manage`, `rosters.verify`, and `players.verify`. There are no role-name checks and no new permission catalog entries. The roster resource and private download route are registered under `/lts` only. Platform, Tenant, and SSB authorization configuration was not changed.

## Filament UI

The LTS-only roster resource provides searchable, dependent Competition → Category → approved Entry → active Player selects, each result set capped at 50. Changing a parent clears dependent values. Jersey number is optional. The form shows category constraints and a server-computed eligibility precheck; the authoritative validation still occurs in the service at save/verify time.

Player documents are managed from the Player resource through a relation manager, with upload and metadata fields and a protected download action. Review actions are status-gated. The Filament v5 API is used; no extra frontend library was introduced.

## Database Changes

Application migrations:

- `2026_10_27_075944_add_roster_eligibility_to_competition_categories`
- `2026_10_27_075945_create_competition_rosters_and_player_documents_tables`

The database is additive. No existing Tenant/SSB roster or student-document tables were repurposed or rewritten.

## Database Constraints / Indexes

`competition_rosters` has a partial unique index named `competition_rosters_one_active_player_per_entry` on `(competition_entry_id, player_id)`, excluding `rejected` and `withdrawn` statuses, plus indexes on `(competition_entry_id, status)` and `(player_id, status)`. Entry, player, and verified-membership references are restricted from deletion; reviewer/creator audit references use nullable actor relationships. PostgreSQL inspection confirmed the partial index and `max_roster_size` is nullable `integer`.

## PostgreSQL Verification

PASS on PostgreSQL 16.13, database `liga_top_skor_test`. The combined Task 08–10 tests passed after the final migration was reapplied. No claims are based on SQLite alone.

## Tests

- Task 10 SQLite focus: 22 passed, 78 assertions.
- Combined Task 08–10 PostgreSQL focus: 77 passed, 303 assertions.
- Task 04–07 SQLite regression focus: 79 passed, 285 assertions.
- Targeted PHPStan analysis across 23 Task 10-related PHP files passed. Whole-application static analysis was not completed; the partial run surfaced a large pre-existing backlog outside this task, so no app-wide clean result is claimed.
- `git diff --check` is part of final verification; no commit or push was made.

## Browser Verification

Not performed. Neither `node_modules/playwright`, `node_modules/@playwright/test`, nor a `playwright` CLI is available in this checkout. Filament resource access, route boundaries, and form behavior were covered by feature tests.

## Dependencies

No Composer or npm dependencies were added or updated for Task 10.

## Composer Security Status

`composer audit --locked` reported five advisories in packages already present in the lockfile (Filament, League CommonMark, Livewire, and Symfony HttpFoundation). Task 10 changed no dependencies; these findings were not introduced by this work.

## Legacy Tournament Separation

The inherited Tenant TournamentRoster and student-document workflows were not modified or converted. No SSB table or route was used for LTS roster data. A dedicated Tenant/SSB runtime regression suite was not run during this task; the scoped tests and source review confirm no Task 10 registration was added to `/app` or `/platform`.

## Regression Results

- LTS authorization and panel separation feature tests passed in both the PostgreSQL combined run and the Task 04–07 SQLite regression run.
- Task 04–07 region, CMS publication, and public CMS regression suites passed: 79 tests, 285 assertions.
- The combined Task 08–10 PostgreSQL suites passed: 77 tests, 303 assertions.
- No platform navigation, unrelated login-route, or other previously documented issues were changed as part of this task.

## Known Risks

- Browser/mobile visual behavior was not smoke-tested because Playwright is unavailable.
- PostgreSQL row locks and unique indexes cover transaction races, but no concurrent load test was run.
- Document retention and eventual purge policy need product/legal direction before hard deletion or automated expiry cleanup is implemented.
- The full application test suite and full app-wide PHPStan run were not executed; verification was scoped to Task 10 and adjacent regressions.
- Composer audit findings remain unresolved and predate this task.

## Files Changed

- Added roster/document migrations, enums, models/factories, eligibility and lifecycle services, and private document storage/download controller.
- Added the LTS Filament roster resource and Player document relation manager/view; registered the resource and protected download route under `/lts`.
- Extended Competition, CompetitionCategory, CompetitionEntry, and Player model relationships/guards; configured the private LTS filesystem disk.
- Added focused roster lifecycle, eligibility, Filament, and document-security tests.
- Added this report and the Task 10 execution plan.

## Input for Task 11

Task 11 can consume only Verified roster rows and should re-check competition/player/club state at its own workflow boundary. Define document retention and review ownership before adding any purge or identity-card output. Keep the player document download private and LTS-authorized; do not add public roster/document endpoints without a real consumer.

