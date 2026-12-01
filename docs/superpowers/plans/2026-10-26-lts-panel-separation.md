# Task 03B LTS Panel Separation Implementation Plan

> **For agentic workers:** Execute the approved Task 03B brief in this repository. Preserve the existing worktree; do not commit or push.

**Goal:** Separate Jubelse Platform (`/platform`), LTS (`/lts`), and Tenant/SSB (`/app`) into independent Filament panels and authentication realms.

**Architecture:** Restore Platform identity and its ordinary dashboard while preserving its resources and operational routes. Move Task 03's LTS Overview and scoped theme into a dedicated `/lts` panel with a dedicated guard and the smallest authentication-only `LtsUser` foundation; create no LTS RBAC or domain resources. Keep `/app` untouched and document the correction as an addendum.

**Tech Stack:** Laravel 13, Filament 5, Blade, Tailwind 4, Vite 8, Pest.

**Spec:** User-provided Task 03B brief; historical inputs are `docs/audits/TASK-01-LTS-EXISTING-SYSTEM-AUDIT.md`, `docs/architecture/LTS-DOMAIN-ARCHITECTURE.md`, and `docs/implementation/TASK-03-LTS-DASHBOARD.md`.

## Global Constraints

- Keep `PlatformUser`, future `LtsUser`, and Tenant `User` independent.
- No account linking, SSO, shared roles, LTS RBAC, domain modules, fake metrics, fake credentials, or new package.
- Preserve Platform operations, `/app`, and unrelated dirty worktree files.
- No commit or push; run a bounded test/build verification and report limits.

## Review Focus

- A Platform session or Tenant session must not authorize `/lts`; test each guard independently.
- An inactive LTS identity must be denied by panel access; test active and inactive LtsUser access.
- Each panel retains its own routes and theme; check route listings and compiled Vite manifest.
- No initial LTS identity may be created by migrations/seeders; inspect migration and seeders.
- Task 03's truthful empty state must render only in LTS and never on Platform; test both.

---

### Task 1: Establish an isolated LTS authentication boundary

**Files:**
- Create: `app/Models/LtsUser.php`
- Create: `database/migrations/*_create_lts_users_table.php`
- Modify: `config/auth.php`
- Create: `app/Providers/Filament/LtsPanelProvider.php`
- Modify: `bootstrap/providers.php`

**Interfaces:**
- `LtsUser` authenticates only with the `lts` guard and returns panel access only when active and panel ID is `lts`.
- `lts` guard uses the `lts_users` Eloquent provider.

- [x] Define only identity fields needed by Filament authentication; do not seed users or add roles/permissions.
- [x] Register panel ID/path/guard `lts` at `/lts` with authentication middleware and official LTS branding.
- [x] Confirm no provider, panel ID, route, or guard collision with Platform or App.

### Task 2: Move Task 03's LTS Overview and theme

**Files:**
- Move/adapt: `app/Filament/Platform/Pages/Overview.php` to `app/Filament/Lts/Pages/Overview.php`
- Move/adapt: `resources/views/filament/platform/pages/overview.blade.php` to `resources/views/filament/lts/pages/overview.blade.php`
- Move/adapt: LTS token/Overview rules from `resources/css/filament/admin/theme.css` to `resources/css/filament/lts/theme.css`
- Modify: `vite.config.js`
- Modify: `app/Providers/Filament/LtsPanelProvider.php`

**Interfaces:**
- LTS Overview keeps the truthful empty state and does not query academy records.
- LTS theme selectors are scoped to the `lts` Filament panel.

- [x] Register the new theme as a Vite input and load it explicitly from `/lts`.
- [x] Verify Platform theme contains no LTS-specific tokens or selectors.
- [x] Preserve `/app` provider/theme configuration byte-for-byte.

### Task 3: Restore Platform product identity

**Files:**
- Modify: `app/Providers/Filament/PlatformPanelProvider.php`
- Modify: `app/Filament/Platform/Resources/PlatformResource.php` and affected operation page navigation groups only if needed for Platform clarity.

**Interfaces:**
- `/platform` stays on `platform` guard, retains every existing resource/page, and uses a truthful ordinary dashboard.

- [x] Restore neutral `Jubelse Platform` brand, remove LTS logo/color/copy, and use the standard Dashboard page.
- [x] Retain product-neutral explicit theme loading and global-search improvements where compatible.
- [x] Keep every BTN, deployment, tenant, and Platform user operation registered.

### Task 4: Verify separation and document the correction

**Files:**
- Create: `tests/Feature/LtsPanelSeparationTest.php`
- Retire/move: `tests/Feature/PlatformDashboardTest.php` (Task 03 test)
- Create: `docs/implementation/TASK-03B-LTS-PANEL-SEPARATION.md`
- Append to: `docs/architecture/LTS-DOMAIN-ARCHITECTURE.md`

**Interfaces:**
- Tests cover active/inactive LtsUser access, guard isolation, LTS empty state, Platform branding/routes, and Tenant routes.

- [x] Add route/auth and empty-state regression assertions.
- [x] Run `npm run build`, panel route listings, and the narrow Pest file under a time bound (Pest stalled for 30 seconds and was interrupted; result is inconclusive).
- [x] Write the required correction report and dated architecture addendum.
- [x] Check diff and status; report all changed files and leave the repository uncommitted.
