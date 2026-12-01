# TASK 03B — Panel & Identity Separation

**Date:** 26 October 2026 (Asia/Bangkok)

## Reason for Correction

Task 03 used the existing `/platform` panel as the LTS admin shell because the accepted Task 02 baseline described Platform as owning that shell. The product boundary has since been clarified: `/platform` is Jubelse's internal SaaS control plane, while Liga Top Skor needs its own `/lts` panel. This correction preserves Task 03 as historical evidence and moves its LTS-specific work into the dedicated panel.

## Final Product Boundaries

| Panel | Product | Purpose |
|---|---|---|
| `/platform` | Jubelse Platform | Tenant/platform administration, SaaS operations, BTN/provider controls and deployment operations. |
| `/lts` | Liga Top Skor | LTS operational administration; only Overview exists at this stage. |
| `/app` | Tenant / SSB | Existing academy and tenant operations. |

## Authentication Boundaries

- `PlatformUser` (`platform_users`) authenticates only through the `platform` guard.
- `LtsUser` (`lts_users`) authenticates only through the `lts` guard.
- `User` (`users`) remains the Tenant/SSB identity through its existing guard.
- Each Laravel session guard and Eloquent provider is distinct. The same email may exist in more than one table; there is no account linking or SSO.
- The LTS panel accepts only an active `LtsUser` for panel ID `lts`. Platform and Tenant sessions do not authorize it.
- `lts_users` starts empty. No account, fake credential, role, permission, or RBAC table is seeded or created in Task 03B. The login page therefore remains unusable until an authorized LTS account provisioning flow is delivered in revised Task 04.

## Interrupted Task 04 Check

Before this correction, `git status` and the Task 03 application diff showed the already-existing Task 03 changes: Platform panel identity/theme/dashboard/navigation edits, LTS Overview files under Platform paths, and `PlatformDashboardTest`. No LTS or Platform role/permission tables, models, seeders, migrations, or permission checks existed. The interrupted Task 04 made **no changes**. Unrelated dirty documentation and prior project files were preserved.

## Task 03 Reuse

- Moved `Overview` to `app/Filament/Lts/Pages/Overview.php` and its Blade view under `resources/views/filament/lts/pages/`.
- Moved the existing LTS theme tokens and responsive empty-state styling into `resources/css/filament/lts/theme.css`, with all selectors scoped to `.fi-panel-lts` and content sources restricted to LTS paths.
- Kept the official LTS logo, blue/red identity, Heroicon, and truthful “Belum ada data kompetisi Liga Top Skor.” empty state.
- Moved the dashboard regression coverage to `tests/Feature/LtsPanelSeparationTest.php`.
- No metric, academy record query, placeholder module, or dead navigation item was added.

## Platform Restoration

- Restored the standard Filament `Dashboard` as the `/platform` landing page.
- Changed Platform's brand label to **Jubelse Platform** and removed the LTS logo, favicon override, LTS primary color, empty state and competition copy.
- Restored the pre-Task-03 neutral `Color::Sky` primary. Kept explicit loading of the existing Platform theme and the topbar global search as product-neutral technical improvements.
- Kept all current Platform resources, BTN/provider pages, deployment pages, `platform` guard, and auth middleware. The Task 03 operational navigation grouping remains because it is context-neutral presentation; no Platform route or operation was removed.

## LTS Panel

`LtsPanelProvider` registers panel ID `lts`, path `/lts`, its own `lts` guard, Filament login middleware, the LTS Overview, official logo, LTS color palette, and its explicit theme. Only the Overview page is registered; future IA items are not presented as dead links.

## Theme Structure

`resources/css/filament/lts/theme.css` is a dedicated LTS theme entry using existing Filament/Tailwind setup. Its tokens and Overview styles are panel-scoped. `resources/css/filament/admin/theme.css` is restored to the prior Platform theme source file and is still loaded explicitly by `/platform`. `resources/css/filament/ssb/theme.css` and the App panel configuration were not changed. Vite now builds all three panel themes as separate entries.

## Routes

The roots are separately registered: `/platform` (ID/guard `platform`), `/lts` (ID/guard `lts`), and `/app` (ID `ssb`, Tenant guard). `php artisan route:list --name=filament.lts` lists `/lts`, `/lts/login`, and `/lts/logout`; `php artisan route:list --name=filament.platform` lists `/platform`, its login/logout and its existing operation/resource routes; `php artisan route:list --name=filament.ssb.auth` lists the `/app` login/logout/password-reset routes. No duplicate panel login route names were reported. `php artisan route:list --path=app --except-vendor` listed 88 App routes.

## Authentication Transitional State

Filament needs an authenticatable provider for a real panel-specific guard. Reusing `PlatformUser` or Tenant `User` would violate the clarified boundary, so Task 03B moves the minimum `LtsUser` identity foundation forward: UUID, name, realm-unique email, password, active flag, remember token and timestamps. `canAccessPanel()` checks both the LTS panel ID and active state. This is authentication only; revised Task 04 owns LTS roles, permissions, role assignments, account provisioning and any access-management UI.

There is no initial LTS account. This is intentionally fail-closed until the revised Task 04 provides controlled provisioning. The migration has not been run against an external database as part of this code change.

## Database Changes

- Added one additive migration to create `lts_users` with a unique email constraint local to that table.
- No Platform or Tenant schema was changed; no roles, permissions, defaults or fake credentials were added.
- Migration execution is not part of the source verification performed for this task.

## Dependencies

**NONE added.** Existing Laravel, Filament, Livewire, Tailwind and Vite tooling is used.

## Tests

The new feature tests cover unauthenticated LTS redirect, Platform/Tenant identity rejection, active/inactive LTS panel access, truthful LTS empty state, Platform brand separation, and Tenant login availability.

- `php -l` passed for each changed/new PHP model, provider, page, migration, config/registration file, and test.
- `vendor/bin/pint --dirty --format agent` passed; Pint also passed for the new untracked PHP files.
- `git diff --check` passed. Git reported only existing LF-to-CRLF working-copy notices for modified files.
- `php artisan test --compact tests/Feature/LtsPanelSeparationTest.php` produced no output for 30 seconds and was interrupted with Ctrl-C (exit 1). This matches the repository's previously observed database-backed feature-test stall. The test suite result is **INCONCLUSIVE**, not PASS.

## Build

`npm run build` passed (Vite 8.0.16). The manifest includes `resources/css/filament/lts/theme.css` at `assets/theme-B7CUu2RB.css`; the compiled asset contains the LTS tokens and `.fi-panel-lts` Overview selector. A separate check confirmed the LTS Overview selector is absent from the Platform theme asset.

## Tenant Regression

The App panel provider, SSB theme, auth guard/provider, and `/app` operations were not modified. The existing `/app` login route and 88 App routes remain registered. The HTTP login response assertion is present in the new feature test but was not runtime-verified because the test command stalled.

## Platform Regression

The Platform provider remains bound to panel ID/path/guard `platform`; route listing includes the standard dashboard, tenant and Platform user resources, BTN/provider pages, and deployment pages. `/platform` uses the ordinary Dashboard and source/theme checks confirm it no longer contains the LTS Overview. The authenticated HTML assertion is present in the new feature test but was not runtime-verified because the test command stalled.

## Known Risks

- The new migration must be applied before the `lts` provider can authenticate. Until an account-provisioning path exists, the panel is deliberately inaccessible to human operators.
- Full database-backed test startup has previously stalled in this repository. Any bounded test timeout is reported as inconclusive, not a pass.
- No rendered browser viewport or production database check is claimed unless separately verified below.

## Required Input for Revised Task 04

- Treat `lts_users` and the `lts` guard/provider as the accepted identity boundary; do not create a central LTS RBAC model in Platform tables.
- Implement only LTS-specific `lts_roles`, `lts_permissions`, `lts_user_roles`, and `lts_role_permissions`, account provisioning and server-side LTS authorization.
- Keep `PlatformUser` and Tenant `User` role and access assignments independent. Same-email records remain valid across these realms.
- Provide safe initial superadmin provisioning without default credentials or implicit Platform/Tenant access.
