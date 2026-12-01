# Task 03 — LTS Dashboard & Admin Shell

## Objective

Establish the existing Platform Filament panel as the central Liga Top Skor admin shell and add a truthful Overview page. No Competition, Club, Player, Match, CMS, Finance, Region, or Statistics domain was implemented.

## Baseline Used

- `docs/audits/TASK-01-LTS-EXISTING-SYSTEM-AUDIT.md`
- `docs/architecture/LTS-DOMAIN-ARCHITECTURE.md`
- Current Filament 5 source, Platform/App panel providers, Vite entries, admin/SSB themes, Platform resources/pages, and the official LTS logo asset.

Task 01 identifies the Tenant/SSB shell as the strongest admin pattern and the Platform panel's `Color::Sky` setting as inconsistent with LTS. Task 02 assigns the existing `/platform` panel as the central shell while keeping `/app` as the academy panel.

## Panel Strategy

Reused the existing `platform` panel at `/platform`; no third panel was added. The `platform` guard, login, authentication middleware, Platform resources, and operational pages remain registered. The tenant panel remains at `/app` and retains its provider/theme configuration.

## Files Changed

- `app/Providers/Filament/PlatformPanelProvider.php`
- `app/Filament/Platform/Pages/Overview.php` (new)
- `app/Filament/Platform/Resources/PlatformResource.php`
- `app/Filament/Platform/Pages/BtnMerchantConfirmations.php`
- `app/Filament/Platform/Pages/BtnProviderHistory.php`
- `app/Filament/Platform/Pages/DeploymentModeHistory.php`
- `app/Filament/Platform/Pages/DeploymentModePreflight.php`
- `app/Filament/Platform/Pages/DeploymentModeSettings.php`
- `resources/css/filament/admin/theme.css`
- `resources/views/filament/platform/pages/overview.blade.php` (new)
- `tests/Feature/PlatformDashboardTest.php` (new)
- `docs/implementation/TASK-03-LTS-DASHBOARD.md` (this report)
- `docs/superpowers/plans/2026-10-26-lts-dashboard.md` (implementation plan)

Existing unrelated dirty documentation was left untouched. No database migration, model, dependency, route file, public page, or Tenant/SSB theme was changed.

## Theme Changes

- Registered `resources/css/filament/admin/theme.css` explicitly with Filament `->viteTheme()`. The stylesheet was already a Vite input; no asset pipeline entry was added or changed.
- Replaced Platform's `Color::Sky` primary with the LTS blue `#293B91`. Registered Filament semantic roles separately: green success, amber warning, red danger, blue info, and slate neutral.
- Added reusable LTS admin tokens for brand blue/navy/red and light variants, text/muted colors, page/card surfaces, borders, radius, shadow, section gap, and page gutter. Dashboard CSS is scoped to the Platform panel and uses restrained surfaces, a subtle border/shadow, and the existing Filament responsive shell.
- Central branding now uses the verified `Liga Top Skor` label and `public/images/landing/logo-lts.png` for the brand and favicon.
- Left typography at the existing Filament default. No new font, font asset, icon package, JS, or motion behavior was added. The Overview uses Filament's existing Heroicons.
- Kept the standard Filament topbar, user menu, and global search in the topbar. Platform has no configured notification inbox; its existing notifications table is tenant/user-specific, so no Platform notification source was invented or enabled.

## Dashboard Changes

Replaced the default Platform Dashboard page with a Filament `Dashboard` subclass named `Overview`, preserving the root dashboard route at `/platform`. It presents a short LTS context line and the empty state:

> Belum ada data kompetisi Liga Top Skor.

There are no metric widgets, charts, shortcuts, or domain queries. The existing Platform navigation remains the place to reach current operations. Platform resources and pages now share the `Operasional Platform` navigation group.

## Components Reused

- Filament 5 `Dashboard` route/page behavior and schema `View` component.
- Filament primary and semantic color configuration, default sidebar, topbar, account menu, and responsive shell.
- The repository's official LTS logo asset and Filament/Heroicons.

## Components Added

- `App\Filament\Platform\Pages\Overview`, replacing only the Platform landing page.
- A small Overview Blade view with a semantic labelled empty-state section.
- A minimal Platform-scoped token and empty-state style layer in the existing admin theme.

No placeholder resources, domain models, dashboard metrics, or dead links were added.

## Responsive Review

The page content is width-constrained, the empty-state copy can shrink and wrap, and the card uses compact padding on narrow screens. The page relies on Filament's standard responsive shell gutters instead of the Tenant theme's custom collapsed-sidebar rules. `/app` and `/platform` route registration was checked, but a rendered viewport review was unavailable; 375px/tablet/desktop appearance and actual browser overflow are therefore not claimed as visually verified.

## Accessibility Review

The empty state is a labelled section with a real heading; its decorative Heroicon is hidden from assistive technology. It introduces no custom JavaScript or motion, and keeps Filament's existing keyboard/focus behavior. A rendered contrast, keyboard, and screen-reader review was not available.

## Authorization Impact

No guard, middleware, `canAccessPanel`, resource policy, or page authorization behavior was changed. Existing resources remain registered. The added feature tests cover active and inactive Platform access, but the test runner did not complete in this environment (see Tests / Build).

## Dependencies Added

**NONE**

## Tests / Build

- `php -l` passed for all modified/new PHP files and the new test file.
- `vendor/bin/pint --dirty --format agent` completed; it applied formatting to the new page and updated provider imports.
- `npm run build` passed with Vite 8.0.16. The manifest contains the admin theme entry, and its generated asset contains both `--color-lts-blue` and `.lts-overview__empty`.
- `php artisan route:list --path=platform --except-vendor` completed and listed `/platform` as `App\Filament\Platform\Pages\Overview`, plus all existing Platform pages/resources (8 Platform routes total).
- `php artisan route:list --path=app --except-vendor` completed and listed the existing `/app/dashboard` and 88 `/app` routes.
- `git diff --check` reported no whitespace errors.
- `php artisan test --compact tests/Feature/PlatformDashboardTest.php` was attempted twice. It produced no output for approximately 25 seconds on the first attempt and 30 seconds on the second, so both were interrupted as required by the Task 03 brief. No test pass/fail result is available.

## Regression Review

- `/platform` resolves to the Overview page; current Platform resource/page routes remain registered.
- `/app/dashboard` and the existing `/app` route set remain registered; its provider and theme were not edited.
- Platform authentication guard and auth middleware configuration remain unchanged.
- Dashboard source contains no academy or LTS model query and displays no operational metric.
- No package or database change was made.
- Asset compilation succeeded and generated the registered admin theme.

## Known Limitations

- The Overview remains an honest empty state until canonical LTS records exist.
- Platform currently has no compatible notification inbox source; the existing database notification schema is tenant/user-scoped.
- The database-backed Platform feature tests did not finish, and no authenticated browser session was available for visual verification. Responsive and accessibility statements above are source-level checks, not a visual PASS.

## Input for Task 04

Define central LTS users, roles, permissions, and access boundaries without changing the existing academy Tenant authorization model. Keep Platform operator access separate from future LTS module permissions and ensure any new Overview widgets use the resulting authorized query boundary.
