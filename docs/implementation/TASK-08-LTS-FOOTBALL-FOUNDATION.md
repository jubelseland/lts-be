# TASK 08 - LTS Football Domain Foundation

**Date:** 27 October 2026 (Asia/Bangkok)  
**Result:** PASS WITH RISKS  
**Scope:** LTS-owned Club, Club Official, Player, Player–Club Membership history, Competition, Competition Category, Venue, and Filament resources. No player eligibility, transfers, roster/entry, match operations, public football pages/API, imports, or legacy data conversion.

## Objective

Add the LTS football master-data foundation without repurposing academy records. The LTS panel now provides authorized management pages for Clubs, Players, Competitions, and Venues, with address fields and operational Zone lookup reusing Task 05. Application migrations are additive. No business records are seeded.

## Skills Used

`reverse-engineer-anything`, `laravel-specialist`, `laravel-filament`, `postgres-best-practices`, `security-and-hardening`, `test-driven-development`, `ui-ux-pro-max`, and `verification-before-completion` informed source inspection, implementation, and verification. The `codebase-memory` skill was attempted as required by repository instructions, but its MCP transport was unavailable; repository searches and direct source review were used as fallback.

## Legacy Domain Inspection

The source audit confirmed that `app/Models/Tenant.php` represents an academy account, `Student.php` an academy student, `Squad.php` an academy training cohort, and `Tournament.php`, `TournamentTeam.php`, `TournamentRoster.php`, and `TournamentMatch.php` the inherited academy tournament subsystem. `TenantLocation.php` keeps the existing text-based academy address. None was renamed, converted, backfilled, or used as the LTS football master.

## Domain Boundaries

Club-to-Tenant and Player-to-Student links are nullable, unique references only. Creating an LTS identity does not create or mutate an academy record. Ordinary LTS forms do not expose arbitrary Tenant or Student linking; a dedicated verified-link workflow remains future work.

## Club


`Club` has a stable generated slug, optional academy Tenant link, contact information, administrative address codes, optional LTS Zone, active state, and a single-file logo collection.

## Club - Tenant Integration Boundary

The schema supports nullable, unique `tenant_id` with `nullOnDelete`. Ordinary Club CRUD does not link Tenants. No automated mapping or cross-context data exposure was added. Existing linkage is available through the model relation for a future reviewed read-only display or dedicated workflow.

## Club Officials

`ClubOfficial` records officials and optional term dates. Date order is checked server-side. Records are retained; operators close a term rather than delete its history.

## Player

`Player` is an LTS identity with required date of birth, active state, optional unique Student link, and a single-file photo collection. Duplicate-looking people are allowed; no national identifier or speculative deduplication rule was added.

## Player - Student Integration Boundary

The schema supports nullable, unique `student_id` with `nullOnDelete`. The ordinary Player form does not expose academy Student search or linkage. Creating a Player does not create a Student.

## Player Club Membership

`PlayerClubMembership` records start/end dates and notes. `PlayerClubMembershipService` supports starting, ending, and correcting a membership using transactions and a player row lock.

## Membership Invariants

The service rejects overlapping historical periods. A partial unique database index limits each Player to one row with `ended_at IS NULL`. Loan, dual-registration, and transfer workflows are not implemented. Filament membership mutations call the service; these are not form-only checks.

## Competition

`Competition` has a stable generated slug, enum-backed type and status, optional season/date range and LTS Region/Zone, and description. Types are League, Tournament, Festival, and Friendly. New competitions are forced to Draft server-side, regardless of submitted form state.

## Competition Lifecycle

Lifecycle transitions are controlled by `CompetitionStatus` and `CompetitionLifecycleService`: draft -> registration -> active -> completed, with cancellation from nonterminal states. Invalid status changes are rejected server-side. No events or observers were added because no Task 08 side effect requires them.

## Competition Geographic Scope

Competition may be unscoped, LTS Region scoped, or Zone scoped. A selected Zone must belong to the selected Region; the model enforces that invariant. No administrative Province or Regency is stored as competing operational scope.

## Competition Categories

`CompetitionCategory` is owned by a Competition and has a competition-scoped unique slug, optional code, ordering, notes, and active state. Eligibility rules and player verification are not implemented.

## Venue

`Venue` has an optional standardized administrative address, separate street/building text, optional coordinates with geographic bounds, notes, and active state.

Operational records have no Filament hard-delete action. Model delete handlers reject ordinary deletion so the UI uses active/inactive state or lifecycle status to preserve history. Database foreign keys use restrictive behavior where dependent operational records exist.

## Address / Zone Integration

Club and Venue reuse `AdministrativeAddressFields` and the Task 05 `AdministrativeRegionProvider` / `AdministrativeAddressValidator` boundary. Canonical codes are stored as strings. Selecting an administrative parent clears dependent fields; child selects query only children of the selected parent. The full village dataset is never loaded into the browser. Optional addresses can remain empty; once a Province is chosen, the form requires the complete hierarchy, and the model validator rejects partial, unknown, or mismatched parent/child codes server-side. Street/building details remain in `address_line`.

Club Zone selection uses existing LTS Zone data and displays a suggested Zone when the selected Regency/City has coverage. The suggestion is explanatory only and is never assigned automatically. The Zone selection itself remains optional. Competition Region/Zone fields use dependent selection and model-level parent consistency validation. No Tenant Location was converted.

## Authorization

`ClubResource`, `PlayerResource`, `CompetitionResource`, and `VenueResource` are registered only by `LtsPanelProvider` and use the existing `LtsResource` authorization boundary. They use the existing permission keys `clubs.view/manage`, `players.view/manage`, `competitions.view/manage`, and `venues.view/manage`; no roles or permissions were added or changed. List, create, and edit routes are under `/lts`. Match Operator read-only access follows the existing catalog; Content and Finance roles do not gain access.

The Club resource includes official terms, Player includes managed membership-history actions, and Competition includes categories plus a lifecycle status action. Membership creation/end/date correction calls the application service rather than writing the relationship directly. No resource is registered in Platform or Tenant panels.

## Filament UI

The new resources use standard Filament forms, tables, searchable relation selects, status badges, and empty states. No dashboard redesign or chart was added. No browser/device viewport inspection was performed; Laravel route-rendering and authorization feature tests exercised the new pages.

## Media

Club logo and Player photo use the existing Spatie Media Library integration and `CmsMediaPolicy`: public storage disk, image MIME allowlist, and 5120 KB maximum. No package or frontend library was added.

## Database Schema

One additive migration, `2026_10_27_061605_create_lts_football_foundation_tables.php`, creates:

- `clubs`
- `club_officials`
- `players`
- `player_club_memberships`
- `competitions`
- `competition_categories`
- `venues`

The migration creates the partial unique open-membership index for PostgreSQL and SQLite and fails explicitly for unsupported drivers. Test migrations ran against the configured in-memory SQLite test database through `RefreshDatabase`. The migration was not run against the configured local `ssb` database or any other live database during Task 08.

## Indexes / Constraints

Indexes cover Club active/name, Zone, and Regency; Player active/name and birth date; membership/player/club dates; Venue active/name and Regency; Competition status/type and scope; and Category ordering. Unique constraints protect Club slug, optional Tenant and Student links, Competition slug, per-Competition Category slug, and the open Membership invariant. Operational foreign keys restrict deletion; optional academy links become null when an owner is removed. No production business records are seeded.

## Dependencies

No Composer or JavaScript dependency was added or updated for Task 08. Task 05's `aliziodev/laravel-wilayah` provider remains the only administrative geography package.

## Composer Security Status

`composer audit --locked --no-interaction` completed and reported the same five locked-dependency advisories recorded in Task 07B: Filament (medium), `league/commonmark` (medium and high), Livewire (medium), and `symfony/http-foundation` (severity omitted by the feed). These are existing dependency advisories; Task 08 changed no dependency versions.

## Tests

- `tests/Feature/LtsFootballFoundationTest.php`: **10 passed, 49 assertions**. Coverage includes independent Club/Player identities and unique optional academy links, no legacy Tournament dual-write, membership history and overlap rejection, partial unique index, competition lifecycle/Region-Zone consistency, category uniqueness, canonical address validation, Zone suggestions without auto-assignment, stable slugs, non-destructive retention, official terms, and media collection policy. Media tests use no S3 service.
- `tests/Feature/LtsFootballAuthorizationTest.php`: **5 passed, 25 assertions**. Coverage includes Competition Admin page access, direct edit routes, `/lts`-only registration, Match Operator view limits, Content/Finance denial, and view-only permission behavior.
- Adjacent regressions passed: `LtsAuthorizationTest` (**18 passed, 85 assertions**), `LtsPanelSeparationTest` (**7 passed, 19 assertions**), `AdministrativeRegionProviderTest` (**4 passed, 24 assertions**), `LtsRegionFilamentTest` (**2 passed, 8 assertions**), `CmsPublicationRulesTest` (**29 passed, 62 assertions**), and `PublicCmsTest` (**10 passed, 66 assertions**).
- `php artisan route:list --path=lts --except-vendor --no-ansi`: confirmed Club, Player, Competition, and Venue routes are registered under `/lts`.
- Pint completed for the Task 08 PHP files. Focused tests were rerun after formatting and passed.
- No CSS or JavaScript was added, so no frontend build was needed.

## Browser Verification

No Playwright package or browser automation tool was available in this session, so no browser smoke test or viewport check was performed. Focused Laravel requests rendered index/create/edit routes for all four resources.

The full `Feature` + `Unit` run was started but interrupted after roughly twenty minutes because the legacy suite was still running and had already reported failures outside Task 08. The visible failures included BTN virtual-account lifecycle snapshot assertions, Coach profile team output, Employee attendance/import behavior, notification markup, Injury wording, Student lifecycle username formatting, and Tenant squad-page output. The run did not produce a final complete count, so no total or exhaustive failure list is claimed. `php artisan test --compact` also cannot start the configured default suite because `phpunit.xml` references a missing `tests/Filament` directory. The focused Task 08 suites above are complete and green.

## PostgreSQL Verification

**POSTGRESQL RUNTIME VERIFICATION = NOT PERFORMED FOR TASK 08.** The retained Task 07B PostgreSQL verification service is unavailable because Docker Engine is stopped. The repository environment points at the existing populated `ssb` database on port 5432, which was not used for migration or write commands. Task 07B's prior PostgreSQL run verified the earlier schema, not the new Task 08 migration; SQLite success is not represented as PostgreSQL proof.

## Legacy Data Migration Status

No Club/Player import, Student/Tenant fuzzy matching, Tenant Location conversion, or Tournament/roster migration was performed. The new schema is additive; historical migration requires separate review.

## Regression Results

Task 08 registers the resources only in `LtsPanelProvider`; permission tests confirm `/platform/clubs` and `/app/clubs` do not become routes. No Platform or Tenant authorization, model, or route code was changed for this task. LTS authorization and panel-separation regression files passed. The incomplete broad run exposed unrelated legacy failures listed above.

## Platform Regression

No Platform resource, route, or authorization code was changed. `/platform/clubs` remains absent. The focused LTS panel-separation suite passed; the broad legacy run reported unrelated failures in other Platform/SSB-oriented tests, so this is a scoped route-boundary check rather than a full Platform regression pass.

## Tenant / SSB Regression

No Tenant resource, route, or authorization code was changed. `/app/clubs` remains absent. Public CMS, CMS publication, and panel-separation regression files passed. Legacy suite failures were observed in BTN, employee, notifications, injury, student lifecycle, and squad-page tests; the full suite was interrupted before a complete result.

## Known Risks and Limitations

- The new migration and database constraints still need execution against the isolated PostgreSQL `liga_top_skor_test` database when Docker Engine is available.
- The broad legacy test suite has unrelated failures and lacks its configured `tests/Filament` directory; the interrupted run did not establish a complete baseline.
- Existing Composer advisories remain unresolved and were not in Task 08's dependency scope.
- Responsive usability was not checked in a real browser at mobile/tablet widths.
- The open-membership uniqueness invariant is enforced in the service and partial index; arbitrary direct database writes can still create overlapping closed date ranges. LTS forms use the service for membership mutations.
- The project has no official reviewed Club/Venue import or legacy Tenant Location conversion workflow; none was attempted.

## Inputs for Task 09

Use the application-owned LTS football models and services as the foundation. Preserve the academy/football boundary and use the current LTS permission catalog. Run the additive migration and focused checks on an isolated PostgreSQL database before deployment. Future roster, registration, eligibility, transfer, fixture, and result workflows should consume these foundations without changing historical academy records or introducing vendor geography models into business code.

## Commit / Push

NONE.
