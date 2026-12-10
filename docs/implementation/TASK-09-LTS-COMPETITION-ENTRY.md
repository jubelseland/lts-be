# TASK 09 — LTS Competition Entry & Registration Workflow

## Objective

Implement one LTS-owned record, `CompetitionEntry`, as the registration and eventual competition participant. The implementation is confined to the LTS domain and `/lts` panel. Academy `TournamentTeam` and `TournamentRoster` remain separate and unchanged.

## Skills Used

- `reverse-engineer-anything`: honored the task's source inspection checklist; this is a source repository with no separate shipped binary/runtime target, so repository source and migration evidence were used directly.
- `laravel-specialist`: Eloquent relationships, lifecycle service, transactional validation, factories, and feature coverage.
- `laravel-filament`: Filament v5 resource, reactive dependent selectors, table filters/actions, permissions, and panel registration.
- `postgres-best-practices`: FK restrictions, partial unique index, row locks, and isolated PostgreSQL preflight.
- `security-and-hardening`: permission-gated actions, server-side state transitions, and non-mass-assignable status.
- `test-driven-development`: focused workflow tests were written and observed failing before implementation, then rerun green.
- `verification-before-completion`: final claims below are limited to the commands and database actually exercised.

Laravel Boost's `search-docs` tool was not available in the session. Installed versions were checked with Composer and Filament APIs were checked against the installed source and v5 reference files.

## Task 08 PostgreSQL Preflight

**TASK 08 POSTGRESQL PREFLIGHT = NOT PERFORMED.** `docker info` and `docker compose ps` could not connect to the Docker Desktop Linux Engine named pipe. The configured local `ssb` database is populated and was not used. No Task 08 or Task 09 migration/query command was run against it.

Task 08's prior PostgreSQL migration and partial-index risk therefore remains open. Feature tests below ran on the repository's isolated SQLite test setup and are not PostgreSQL runtime evidence.

## Domain Decision

`CompetitionEntry` is the only registration/participant entity. It stores a Club, a Competition Category, a display name and workflow history. Competition is derived through `CompetitionCategory`; there is no duplicate `competition_id` column. An approved entry is the participant consumed by future competition workflows.

The optional form-only Competition selector is used to filter Category choices and is checked by the service on draft creation/update. It is not persisted as a second source of truth.

## CompetitionEntry Schema

The additive `competition_entries` table uses a UUID primary key, restrictive foreign keys to `competition_categories` and `clubs`, and stores:

- `display_name` and derived `normalized_display_name`;
- one of six string-backed enum states: Draft, Submitted, Under Review, Approved, Rejected, Withdrawn;
- optional `admin_notes`;
- `submitted_at`, `review_started_at`, `reviewed_at`, `reviewed_by_lts_user_id`;
- `rejection_reason`, `withdrawn_at`, `withdrawn_by_lts_user_id`, and `withdrawal_reason`;
- timestamps.

Reviewer and withdrawer foreign keys use `nullOnDelete()` so account deletion does not remove entry history. Status is excluded from `$fillable`, initialized as Draft on creation, absent from the editable form, and guarded against direct model status changes without lifecycle authorization. Hard deletion is denied by the model and omitted from the UI.

## Multiple Entries per Club

A Club may have multiple entries in the same category when their normalized display names differ, such as “Binna Banua A” and “Binna Banua B”. CompetitionEntry does not reuse `Club` as the team name and does not limit one Club to one entry per category.

## Duplicate Protection

Names are normalized by collapsing whitespace with `Str::squish()` and lowercasing with `Str::lower()`. The normalized value is stored internally and indexed with Club and Category. A partial unique index prevents duplicate names for all nonterminal states while excluding Rejected and Withdrawn rows, which permits a fresh draft after either terminal result.

The database invariant is enforced on PostgreSQL and SQLite. Application checks produce a field validation message for ordinary conflicts; the database index is the final concurrent-write guard. Names remain display labels and are not public slugs.

## Lifecycle

The enum contains exactly these states and transitions:

| Current state | Allowed next state(s) |
|---|---|
| Draft | Submitted, Withdrawn |
| Submitted | Under Review, Withdrawn |
| Under Review | Approved, Rejected, Withdrawn |
| Approved | Withdrawn during Registration only |
| Rejected | None; terminal |
| Withdrawn | None; terminal |

Transitions run in `CompetitionEntryLifecycleService` transactions. The service locks the entry and relevant competition/master rows, checks the expected current state, and updates status with timestamps/actor/reason data. Draft edits also go through the service. The status field is not available to form input or mass assignment.

Draft creation is limited to a Competition in Draft or Registration. Submission, review start, and approval require Registration. Submission and approval recheck that the selected Club and Category are active. Category ownership is validated against the UI-selected Competition before persistence. Validation is server-side; the dependent selector is not treated as a trust boundary.

## Competition Status Integration

The existing `CompetitionLifecycleService` blocks Registration → Active when any entry for that Competition is Submitted or Under Review. `Competition` also applies the guard when status is changed through model save. Draft, Approved, Rejected and Withdrawn entries do not block activation. There is no minimum approved participant count.

Competition's existing lifecycle lock serializes the managed transition path. Direct database writes remain outside application service guarantees.

## Approval / Rejection

Approval only accepts Under Review entries while Competition remains in Registration, and revalidates the Club, Category and duplicate constraint. It stores the reviewer and `reviewed_at`; approval changes the canonical participant state and does not create a second record.

Rejection only accepts Under Review and requires a nonblank reason. It records reviewer, review timestamp and reason. Rejected rows remain readable and do not reserve their normalized name.

## Withdrawal

Draft, Submitted and Under Review entries can be withdrawn with a required reason; an optional LTS actor and `withdrawn_at` are recorded. Approved entries can be withdrawn only while their Competition is in Registration. Rejected and Withdrawn entries are terminal.

## Approved Participant Contract

`CompetitionEntry::approved()` is the canonical query scope for participant consumers. `Competition::entries()` and `Club::competitionEntries()` provide contextual relationships. Task 10 roster work should reference approved `CompetitionEntry` IDs and must not create a parallel Participant or CompetitionTeam truth.

## Authorization

The single Pendaftaran resource extends `LtsResource` and uses existing `entries.view` and `entries.manage` permissions. Competition Admin can manage; Match Operator can view only; Content and Finance roles are denied; a custom view-only user cannot create. Management actions check permission and status. No role-name checks, new permissions, Platform authorization, Tenant authorization, or `/platform` and `/app` resource routes were added.

## Filament UI

One resource is registered in `LtsPanelProvider` under the Kompetisi navigation group at `/lts/entries`.

- The table shows Competition, Category, Club, team display name, status, submitted time and reviewed time, with status/Competition/Category/Club filters.
- The form uses searchable lazy queries for Competition, dependent active Category and active Club; result lists are limited to 50. Changing Competition clears Category. No full Club or Category dataset is preloaded.
- Draft identity fields are editable only while Draft. Status has no form input. Non-draft entries are read-only; rejection and withdrawal reasons remain visible.
- Submit, start-review, approve, reject and withdraw actions are status-gated; rejection/withdrawal use required reason modals. There is no delete action.
- Filament renders using the existing LTS panel design system. No CSS, JavaScript, or frontend package was added.

## Database Constraints / Indexes

- Category and Club foreign keys use `RESTRICT` delete behavior.
- Reviewer and withdrawer references point to `lts_users` and become null on account deletion.
- Query indexes cover `(competition_category_id, status)`, `(club_id, status)`, `(status, submitted_at)`, and `reviewed_at`.
- `competition_entries_one_active_name` uniquely indexes `(club_id, competition_category_id, normalized_display_name)` where status is not Rejected or Withdrawn.
- The migration explicitly supports PostgreSQL and SQLite partial indexes and fails on other drivers.

## PostgreSQL Verification

**POSTGRESQL RUNTIME VERIFICATION = NOT PERFORMED.** Docker Engine was unavailable. No evidence is claimed for PostgreSQL execution of Task 08/09 migrations, FK behavior, partial uniqueness, transaction locks, or the Competition activation guard. SQLite feature tests do not close this risk.

## Tests

`tests/Feature/LtsCompetitionEntryWorkflowTest.php` covers named multiple entries, normalized duplicate rejection, partial-index terminal retry behavior, absence of duplicate Competition key, the six enum values, draft/category consistency, approval query, server-side lifecycle and active-master checks, protected status mutation, activation guards, withdrawal rules, and LTS RBAC/panel boundaries.

The Task 09 suite passed **15 tests, 47 assertions** after Pint. The combined focused regressions passed **103 tests, 395 assertions** across Task 04 LTS authorization, panel separation, Task 05 provider/Region/Zone, Task 06 publication, Task 07 public CMS, Task 08 football foundation/authorization, and Task 09 workflow.

`php artisan route:list --path=lts/entries --except-vendor --no-ansi` confirmed index, create, and edit routes under `/lts/entries`. Pint completed. No full legacy test suite was run.

## Browser Verification

Not performed. No usable Playwright/browser automation setup was available. HTTP feature tests rendered the resource routes, but no viewport, touch, or keyboard browser smoke check is claimed.

## Dependencies

No Composer or JavaScript dependency was added or updated. No production/business records were seeded.

## Composer Security Status

`composer audit --locked --no-interaction` reported the same five locked dependency advisories tracked before Task 09: Filament (medium), League CommonMark (medium and high), Livewire (medium), and Symfony HttpFoundation (severity unspecified by the feed). No dependency update was attempted; Task 09 introduced none of these advisories.

## Legacy Tournament Separation

No code in `TournamentTeam`, `TournamentRoster`, their Tenant resources, or academy migrations was changed. There are no dual writes or imports. `CompetitionEntry` is not an alias for either academy model.

## Regression Results

- **Platform:** LTS panel separation regression passed. The new resource is absent from `/platform`; no Platform authorization/resource was changed.
- **Tenant / SSB:** panel separation and public CMS regressions passed. The new resource is absent from `/app`; no Tenant model/authorization or legacy tournament resource was changed.
- **CMS / public:** publication and public CMS regression suites passed. No public route or CMS code was changed.
- No CSS/JavaScript build was needed.

The repository's unrelated legacy suite debt documented in Task 08 was not re-run as a full suite.

## Known Risks

- Task 08 and Task 09 PostgreSQL runtime verification remain open until Docker or another isolated PostgreSQL test target is available. Do not use the populated `ssb` database for that verification.
- Partial-index behavior and row-lock serialization were verified only with SQLite tests at this run; PostgreSQL locking and migration syntax require isolated runtime confirmation.
- Browser responsiveness and keyboard behavior were not rendered in a browser.
- The normalized display-name key intentionally treats case and repeated whitespace as equivalent. It does not implement transliteration or fuzzy matching.
- Direct raw database writes can bypass service-level phase, activity and actor checks; application entry points must continue to use the lifecycle service.

## Input for Task 10

Use approved `CompetitionEntry` as the roster owner and participant identity. Enforce that roster operations only target `CompetitionEntry::approved()` rows; retain entry and roster history, use LTS permissions, and perform the first PostgreSQL migration/concurrency verification on an isolated database before considering deployment. Do not create a parallel Participant or CompetitionTeam model.

## Commit / Push

NONE.
