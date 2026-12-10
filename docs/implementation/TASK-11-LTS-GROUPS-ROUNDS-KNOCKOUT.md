# Task 11 — LTS Groups, Participant Assignment & Knockout Round Structure

## Objective

Add category-owned group definitions, assignment of approved `CompetitionEntry` records, and category-owned knockout/placement round definitions in the LTS panel. The implementation establishes competition structure only; it does not create matches, fixtures, standings, public routes, or bracket advancement.

## Domain and ownership

- `CompetitionGroup` belongs to one `CompetitionCategory`.
- `CompetitionGroupEntry` joins one group to one approved `CompetitionEntry` and stores optional manual seed and display order.
- `CompetitionRound` belongs to one category and stores its kind, optional code, order, and optional expected participant count.
- Group and round records do not copy competition, club, category, or participant display names. Existing category and entry relations remain authoritative.
- Legacy Tenant `Tournament`, `TournamentTeam`, and `TournamentMatch` remain unchanged and are not used by these LTS workflows.

## Lifecycle rules

- Groups and rounds can be created, edited, and removed only while the parent competition is Draft or Registration. Model and service checks prevent edits after Active, Completed, or Cancelled.
- Participant assignment, seed/order updates, and removal are allowed only during Registration.
- Only Approved entries can be assigned. The entry and group must have the same category.
- A category with one or more groups cannot activate while any Approved entry in that category is unassigned. Categories without groups do not block activation. Groups do not have to be full.
- Existing pending-entry review and pending-roster activation checks remain in place. The new assignment check is enforced both in `CompetitionLifecycleService` and the `Competition` model lifecycle guard.
- Withdrawing an Approved entry during Registration removes its group assignment inside the existing withdrawal transaction. Other entry withdrawal behavior is unchanged.

## Group capacity and seeds

- `max_entries` is optional and positive when provided; it is a maximum, not a minimum.
- Capacity updates cannot reduce the limit below current assigned membership.
- Seeds are optional, positive, manually entered, and unique within a group. Null seeds can repeat.
- Assignment operations lock the entry, competition, and group in a consistent order. The group lock protects capacity checks; database uniqueness protects concurrent duplicate assignment and seeds.
- The database enforces one group assignment per competition entry.

## Round definitions

- `CompetitionRoundKind` contains `knockout` and `placement`.
- Names are normalized and unique per category. Optional codes are normalized and unique per category.
- `expected_participants` is optional and, when supplied, must be at least two.
- A round does not have entrants, matches, winners, losers, or advancement relationships. Those belong to later tasks.

## Database changes

Additive migration: `2026_10_27_113308_create_competition_groups_entries_and_rounds_tables`.

Application-owned tables:

- `competition_groups`: UUID, category FK, name and normalized name, sort order, optional maximum, timestamps.
- `competition_group_entries`: UUID, restricted group and entry FKs, optional seed, order, timestamps.
- `competition_rounds`: UUID, restricted category FK, name/code plus normalized forms, kind, order, optional participant count, timestamps.

Unique constraints cover normalized group name per category, entry assignment globally, seed per group, normalized round name per category, and non-null normalized round code per category. Indexes support category/group ordering and category round-kind lookups. PostgreSQL additionally enforces positive capacities/seeds, nonnegative ordering, valid round kinds, and the minimum expected-participant count. SQLite feature tests enforce these rules through the application services and model lifecycle.

All new foreign keys use restrictive deletion. Group deletion is also rejected while assignments exist. Entry assignment records cannot be deleted through direct model deletion; services perform permitted assignment removal.

## Authorization

Both resources use existing `competitions.view` and `competitions.manage` permissions through `LtsResource`. Mutation services independently require `competitions.manage`; role names are not used for authorization. No Task 04 role or permission catalog was changed.

Verified access behavior:

- Super Admin and Competition Admin can manage.
- Match Operator can view but cannot create or manage.
- Content Admin and Finance Admin cannot view these resources.
- The routes exist only in the LTS panel at `/lts/groups` and `/lts/rounds`; no matching Platform or Tenant routes were added.

## Filament UI

- Added Group and Round resources under the existing `Kompetisi` navigation group.
- Group detail includes a relation manager for current participants, optional manual seed, display order, and service-backed removal.
- Approved-entry lookup is searchable, category-scoped, lazy, and capped at 50 results. It displays the entry and club names; it does not load the full entry dataset into the browser.
- The manager is read-only outside Registration and for users without `competitions.manage`. Historical group and round records remain viewable.
- Useful empty states are provided. No fake group or round data is seeded.
- The screens reuse native Filament components and the current LTS theme; no CSS, JavaScript, or frontend dependencies were added.

## Tests and verification

- New focused coverage: `tests/Feature/LtsCompetitionStructureTest.php` (15 tests).
- Combined Task 08–11 and panel/auth regression selection: **93 passed, 341 assertions**. This included entry lifecycle, roster lifecycle/eligibility/UI, football foundation/auth, LTS auth/panel separation, Platform/Tenant authorization, and player-document security tests.
- PHPStan passed with no errors for the Task 11 models, lifecycle services, new resource/support files, and LTS panel provider.
- Pint passed on the Task 11 PHP file set. Its initial `--dirty` invocation also reformatted imports in the already-dirty `routes/web.php`; those import lines were restored from the pre-existing Task 10 snapshot. No route behavior or Task 10 changes were altered by that cleanup.
- `composer audit --locked` found the same five advisories recorded before Task 11: Filament MFA reauthentication, two League CommonMark advisories, Livewire authorization ordering, and Symfony HttpFoundation ReDoS. No dependency or lockfile changes were made.
- HTTP feature tests rendered the LTS list, create, and group detail pages. A separate browser/mobile visual test was not run; no custom frontend assets were introduced.

## PostgreSQL verification

PostgreSQL **16.13** verification used only the existing isolated `liga_top_skor_test` database on the project `ssb-pgsql` container. The Task 11 migration was applied additively with `php artisan migrate --database=pgsql --force`; no reset/wipe command was run. Read-only queries confirmed the three tables, UUID/reference column types, indexes, unique/check constraints, restrictive foreign keys, and zero rows in the newly created tables.

PostgreSQL feature tests were not run because this suite uses Laravel `RefreshDatabase`, which would issue a fresh-schema reset against the existing 116-table isolated test database. The focused CRUD/lifecycle tests ran on the configured SQLite test connection; PostgreSQL compatibility was verified at migration and schema-query level.

## Dependencies

No Task 11 dependency was added. The pre-existing dirty Task 05 `aliziodev/laravel-wilayah` manifest/lock entry was not changed; no JavaScript package was added.

## Legacy separation and regressions

The existing Tenant tournament tables and code remain untouched. LTS Group/Round resources register explicitly on the LTS panel only. The selected regressions passed without changes to Platform authorization, Tenant authorization, or legacy routes.

## Known risks and limitations

- The five Composer advisories are pre-existing and remain unresolved under the task’s no-dependency-change boundary.
- PostgreSQL migration/schema was verified, but the full behavior suite was not run against PostgreSQL to avoid a destructive `RefreshDatabase` reset of the existing isolated database.
- Seeds and order are manual. This task deliberately does not infer seeding, round participants, or bracket progression.

## Task 12 handoff

Future Match work may reference one `CompetitionGroup` or one `CompetitionRound` as its structure context. Home and away participants must reference `CompetitionEntry`, not `Club`. A `CompetitionRound` remains a definition and is not itself a Match. Group assignment completeness is already checked when a competition activates.

## Completion boundary

Task 11 is complete. Task 12 was not started. No commit or push was made.
