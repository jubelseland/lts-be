# Task 04 — Dedicated LTS Users & RBAC

## Objective

Implement LTS-owned users, roles, permissions, authorization checks, Users & Access management, and secure first Super Admin provisioning. The `/platform`, `/lts`, and `/app` authentication realms remain independent.

## Authentication Realms

| Realm | Panel | Identity model | Guard/provider | Authorization scope |
|---|---|---|---|---|
| Jubelse Platform | `/platform` | `PlatformUser` / `platform_users` | `platform` | Existing Platform authorization; unchanged by Task 04 |
| Liga Top Skor | `/lts` | `LtsUser` / `lts_users` | `lts` / `lts_users` | Dedicated Task 04 RBAC |
| Tenant / SSB | `/app` | `User` / `users` | `web` | Existing Tenant authorization; unchanged by Task 04 |

Matching email values have no authorization effect. No implicit account linking was added.

## Existing LTS Identity Baseline

Task 03B supplies the UUID `lts_users` table, normalized unique email, hashed password cast, `is_active` state, dedicated guard/provider, and `/lts` panel. Task 04 preserves those behaviors and adds role relationships and authorization helpers to `LtsUser`. No role string was added to the user table.

## RBAC Architecture

`LtsUser` belongs to multiple `LtsRole` records through `lts_user_roles`. Roles carry permission bundles through `lts_role_permissions`. Effective permissions are the distinct union from assigned roles. There are no direct user permission overrides.

`LtsPermissionCatalog` is the code-owned catalog. `LtsAuthorizationSynchronizer` updates catalog metadata and the four non-Super-Admin system role bundles without removing custom roles, permissions, users, or user-role assignments. If a custom role already occupies a reserved system key, synchronization stops with an error instead of converting that role.

## Database Tables

Migration: `2026_10_26_000100_create_lts_rbac_tables.php`.

| Table | Purpose and constraints |
|---|---|
| `lts_roles` | UUID ID, unique stable `key`, label, optional description, `is_system`, timestamps |
| `lts_permissions` | UUID ID, unique `key`, label, permission group, description, timestamps |
| `lts_user_roles` | UUID ID, `lts_user_id`, `lts_role_id`, creation timestamp, unique user-role pair; both foreign keys restrict deletion |
| `lts_role_permissions` | UUID ID, `lts_role_id`, `lts_permission_id`, creation timestamp, unique role-permission pair; both foreign keys restrict deletion |

Custom role deletion checks for assignments in the model and UI. Its permission links are removed only after confirming it has no users. The schema prevents deleting an assigned user or role through cascading foreign-key behavior.

## Permission Catalog

There are 35 stable keys in `app/Support/LtsPermissionCatalog.php`:

- Dashboard: `dashboard.view`
- Clubs & Players: `clubs.view`, `clubs.manage`, `players.view`, `players.manage`, `players.verify`
- Competitions: `competitions.view`, `competitions.manage`, `entries.view`, `entries.manage`, `rosters.view`, `rosters.manage`, `rosters.verify`
- Matches & Statistics: `matches.view`, `matches.manage`, `match-events.manage`, `results.manage`, `statistics.view`, `statistics.rebuild`
- Regions & Venues: `regions.view`, `regions.manage`, `venues.view`, `venues.manage`
- CMS: `cms.view`, `cms.news.manage`, `cms.pages.manage`, `cms.banners.manage`, `cms.galleries.manage`, `cms.sponsors.manage`
- Competition Finance: `competition-finance.view`, `competition-finance.manage`
- Users & Access: `lts-users.view`, `lts-users.manage`, `lts-roles.view`, `lts-roles.manage`

To add a future permission, add its metadata to `LtsPermissionCatalog::permissions()`, include it in an applicable system role bundle if appropriate, and run `php artisan db:seed --class=Database\Seeders\LtsAuthorizationSeeder` (or invoke `LtsAuthorizationSynchronizer::sync()` from the owning workflow). Super Admin automatically passes new permission checks.

## Default Roles

Five system roles are provisioned: `superadmin`, `competition-admin`, `match-operator`, `content-admin`, and `finance-admin`. All system role machine keys are stable. System role bundles are synchronized from code and are read-only in `/lts`; custom roles can be created and edited from the existing permission catalog.

## Role Permission Matrix

`✓` means the permission is in the implemented catalog and assigned to that role. `—` means it is not granted by default. Only Dashboard and Users & Access have live LTS UI resources in Task 04; all other catalog permissions define future module contracts, not existing pages or business workflows.

| Permission | Live UI in Task 04? | Super Admin | Competition Admin | Match Operator | Content Admin | Finance Admin |
|---|---|---:|---:|---:|---:|---:|
| `dashboard.view` | Yes — Overview | ✓ | ✓ | ✓ | ✓ | ✓ |
| `clubs.view` | No — future module | ✓ | ✓ | ✓ | — | — |
| `clubs.manage` | No — future module | ✓ | ✓ | — | — | — |
| `players.view` | No — future module | ✓ | ✓ | ✓ | — | — |
| `players.manage` | No — future module | ✓ | ✓ | — | — | — |
| `players.verify` | No — future module | ✓ | ✓ | — | — | — |
| `competitions.view` | No — future module | ✓ | ✓ | ✓ | — | — |
| `competitions.manage` | No — future module | ✓ | ✓ | — | — | — |
| `entries.view` | No — future module | ✓ | ✓ | ✓ | — | — |
| `entries.manage` | No — future module | ✓ | ✓ | — | — | — |
| `rosters.view` | No — future module | ✓ | ✓ | ✓ | — | — |
| `rosters.manage` | No — future module | ✓ | ✓ | — | — | — |
| `rosters.verify` | No — future module | ✓ | ✓ | — | — | — |
| `matches.view` | No — future module | ✓ | ✓ | ✓ | — | — |
| `matches.manage` | No — future module | ✓ | ✓ | ✓ | — | — |
| `match-events.manage` | No — future module | ✓ | ✓ | ✓ | — | — |
| `results.manage` | No — future module | ✓ | ✓ | ✓ | — | — |
| `statistics.view` | No — future module | ✓ | ✓ | ✓ | — | — |
| `statistics.rebuild` | No — future module | ✓ | ✓ | — | — | — |
| `regions.view` | No — future module | ✓ | ✓ | — | — | — |
| `regions.manage` | No — future module | ✓ | ✓ | — | — | — |
| `venues.view` | No — future module | ✓ | ✓ | — | — | — |
| `venues.manage` | No — future module | ✓ | ✓ | — | — | — |
| `cms.view` | No — future module | ✓ | — | — | ✓ | — |
| `cms.news.manage` | No — future module | ✓ | — | — | ✓ | — |
| `cms.pages.manage` | No — future module | ✓ | — | — | ✓ | — |
| `cms.banners.manage` | No — future module | ✓ | — | — | ✓ | — |
| `cms.galleries.manage` | No — future module | ✓ | — | — | ✓ | — |
| `cms.sponsors.manage` | No — future module | ✓ | — | — | ✓ | — |
| `competition-finance.view` | No — future module | ✓ | — | — | — | ✓ |
| `competition-finance.manage` | No — future module | ✓ | — | — | — | ✓ |
| `lts-users.view` | Yes — LTS Users | ✓ | — | — | — | — |
| `lts-users.manage` | Yes — LTS Users | ✓ | — | — | — | — |
| `lts-roles.view` | Yes — LTS Roles | ✓ | — | — | — | — |
| `lts-roles.manage` | Yes — LTS Roles | ✓ | — | — | — | — |

Super Admin has an LTS-only bypass for any permission key, including future or unregistered keys. Other roles only receive the permissions listed above.

## Super Admin Strategy

An assigned `superadmin` key is protected in `LtsRole`; the role cannot be deleted and its machine key cannot be changed. `LtsUser::hasPermission()` and `hasAnyPermission()` bypass permission lookup only for an active LTS user assigned that role. No Platform or Tenant model, policy, or gate uses this bypass.

## Last-Superadmin Protection

User creation, role assignment, role removal, and activation changes from `/lts` use `LtsUserManagementService`. It checks the actor’s LTS user-management permission, locks the protected role row, checks the active Super Admin count, and rejects changes that would leave zero active Super Admins. Only an active Super Admin may assign the protected role. The bootstrap command uses the same role-row lock and rechecks for an active administrator inside its transaction.

## First Account Bootstrap

Run `php artisan lts:bootstrap-superadmin`. It refuses to proceed when an active Super Admin already exists, synchronizes the catalog, requests name and LTS email, explicitly confirms attaching an existing LTS account, prompts for a hidden password twice (minimum 12 characters), and asks for final confirmation. The account is activated and the protected role is attached inside a transaction. The command never prints or logs the password. No user credentials are seeded.

## LTS User Management

`/lts/users` lists name, email, assigned role badges, active state, and timestamps. The create/edit forms normalize and validate LTS email, accept an initial or replacement password without displaying an existing one, allow multiple assigned roles, and show effective permissions. Users are deactivated rather than deleted. The active status is shown with text as well as semantic color.

## LTS Role Management

`/lts/roles` lists role name, stable key, system/custom type, permission count, and timestamps; Super Admin displays “Semua izin LTS” to reflect its bypass. The role form has separate collapsible sections for Dashboard, Clubs & Players, Competitions, Matches & Statistics, Regions & Venues, CMS, Competition Finance, and Users & Access. It uses native Filament checkboxes and exposes only catalog permission IDs. System roles cannot be edited or deleted. Custom role keys follow a lowercase hyphenated pattern and cannot be changed after creation. A custom role with assigned users cannot be deleted.

## Custom Roles

LTS role managers can create a custom role and select only existing LTS permissions. The permission IDs are checked again in the save handler. Custom roles can be used for future combinations such as Regional Operator or Media Editor; regional data scoping is not implemented.

## Server-side Authorization

Overview checks `dashboard.view` through `LtsUser`. Both resources check their matching `lts-users.*` or `lts-roles.*` permission on page access and navigation; create/edit page handlers and the management service repeat authorization server-side. There is no editable Permissions resource. A manually requested URL is covered by feature tests.

## Platform Isolation

Task 04 did not modify `PlatformUser`, the `platform` guard/provider, Platform resources, or Platform authorization. LTS users with matching email values receive redirects from `/platform`; Platform identities receive redirects from `/lts`.

## Tenant Isolation

Task 04 did not modify `User`, Tenant roles/permissions/pivots, Tenant seeders, policies, or `/app` configuration. LTS users with matching email values do not authenticate to `/app`; Tenant identities do not authenticate to `/lts`.

## Dependencies

No dependencies were added. Package versions inspected: Laravel Framework `13.30.1`, Filament `5.7.8`.

## Migrations

One additive migration creates only the four LTS RBAC tables. The configured default is PostgreSQL; no persistent database migration or status command was run. Feature tests exercised migrations through `RefreshDatabase` with in-memory SQLite. Existing `lts_users` was not recreated or altered.

## Tests

- `php artisan test --compact tests/Unit/LtsPermissionCatalogTest.php` — 2 passed, 23 assertions.
- `php artisan test --compact tests/Feature/LtsAuthorizationTest.php` — 18 passed, 85 assertions.
- `php artisan test --compact tests/Feature/LtsPanelSeparationTest.php --filter='(LTS panel redirects|platform identities|tenant identities|active LTS identity|inactive LTS identities)'` — 5 passed, 15 assertions.
- `php artisan route:list --path=lts` — Overview, login/logout, Users and Roles index/create/edit routes registered. `/platform` and `/app` route prefixes also remain registered.
- All Task 04 PHP files passed `php -l`; `vendor/bin/pint --dirty --format agent` completed; `git diff --check` found no whitespace errors.
- No frontend assets changed, so no asset build was needed.

## Test Infrastructure Limitations

A combined run of the authorization and panel-separation files (`php artisan test --compact tests/Feature/LtsAuthorizationTest.php tests/Feature/LtsPanelSeparationTest.php`) produced nine progress dots and no further output for about 40 seconds; it was stopped. The files were then run separately. The focused LTS authorization suite passes independently.

The full Task 03B separation file has five passing tests and two existing failures unrelated to Task 04: the Platform dashboard returns 500 because the dirty Platform panel currently assigns icons to both the `Operasional Platform` navigation group and its items; `/app/login` returns 404 because that route is not registered. No Platform or Tenant changes were made to address them.

## Regression Results

Dedicated guard tests confirm active LTS access, inactive LTS denial, no-role denial, role-specific resource denial, and matching-email realm isolation. Platform and Tenant panel route prefixes remain registered. The existing Task 03B Platform dashboard and `/app/login` assertions remain red for the reasons above.

## Files Changed

- `app/Console/Commands/BootstrapLtsSuperadmin.php`
- `app/Filament/Lts/Pages/Overview.php`
- `app/Filament/Lts/Resources/LtsResource.php`
- `app/Filament/Lts/Resources/Roles/**`
- `app/Filament/Lts/Resources/Users/**`
- `app/Models/LtsPermission.php`, `LtsRole.php`, `LtsRolePermission.php`, `LtsUser.php`, `LtsUserRole.php`
- `app/Services/LtsAuthorizationSynchronizer.php`, `LtsUserManagementService.php`
- `app/Support/LtsPermissionCatalog.php`
- `database/factories/LtsPermissionFactory.php`, `LtsRoleFactory.php`, `LtsUserFactory.php`
- `database/migrations/2026_10_26_000100_create_lts_rbac_tables.php`
- `database/seeders/LtsAuthorizationSeeder.php`
- `app/Providers/Filament/LtsPanelProvider.php`
- `tests/Feature/LtsAuthorizationTest.php`, `tests/Feature/LtsPanelSeparationTest.php`, `tests/Unit/LtsPermissionCatalogTest.php`
- `docs/superpowers/plans/2026-10-26-lts-users-rbac.md`
- `docs/implementation/TASK-04-LTS-USERS-RBAC.md`

## Known Risks

- Competition, match, CMS, finance, regions, and venue permissions are contracts only; those modules and their policies/routes are future work.
- System role bundles are code-owned and reset to the catalog definition when synchronized. Create a custom role if an operator needs a different bundle.
- Existing dirty Platform changes currently prevent the Platform dashboard assertion from rendering successfully; this was deliberately left outside Task 04 scope.

## Input for Task 05

Future module resources, page actions, jobs, and APIs must use the permission keys in `LtsPermissionCatalog` and the LTS authorization helpers. Add new keys to the catalog and run the idempotent synchronizer. Keep geographic scope separate from role capability until its requirements are defined.
