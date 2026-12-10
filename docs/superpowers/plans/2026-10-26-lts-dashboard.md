# Central LTS Dashboard Implementation Plan

> **For agentic workers:** Implement inline under the Task 03 brief. The brief and the accepted Task 01/02 documents are the specification.

**Goal:** Make the existing `/platform` Filament panel the central LTS shell and give it an honest, responsive Overview page without adding future domain behavior.

**Architecture:** Reuse the existing `platform` panel, `platform` guard, Filament defaults, and official LTS logo. Explicitly register the existing admin Vite theme, give it the LTS palette and a small scoped token layer, and replace the default dashboard page with a static empty-state page. Do not query academy data or add platform notifications.

**Tech Stack:** Laravel 13, Filament 5, Livewire, Tailwind 4, Vite, Pest.

**Spec:** User-provided Task 03 attachment; `docs/audits/TASK-01-LTS-EXISTING-SYSTEM-AUDIT.md`; `docs/architecture/LTS-DOMAIN-ARCHITECTURE.md`.

## Global Constraints

- Keep `/app` as the Tenant/SSB panel and retain `/platform` as the central shell.
- Preserve platform authentication, authorization, resource registration, BTN/provider controls, tenant administration, and deployment controls.
- Do not add fake LTS metrics, placeholder resources/routes, packages, or domain models.
- Use brand colors blue `#293B91`, navy `#1E2A68`, red `#C91D2E`, light blue `#E8EEFF`, light red `#FDEBED`, text `#172033`, muted `#64748B`, white `#FFFFFF`; keep semantic colors separate.
- Do not commit or push.

## Review Focus

- `/platform` remains its Dashboard route and no LTS dashboard query reaches academy models.
- Existing Platform page/resource routes remain registered and authorization is unchanged.
- Vite loads the admin theme without changing the shared app/SSB asset pipeline.
- Mobile and desktop Overview content has no horizontal overflow and remains readable.
- Existing `/app` panel continues using its current theme and interaction behavior.

### Task 1: Central Platform shell and Overview

**Files:**
- Modify `app/Providers/Filament/PlatformPanelProvider.php` for LTS identity, explicit Vite theme, brand and semantic palette, custom Overview page.
- Create `app/Filament/Platform/Pages/Overview.php` as the Filament Dashboard route at `/platform` with a static view schema.
- Create `resources/views/filament/platform/pages/overview.blade.php` for the truthful empty state.
- Modify `resources/css/filament/admin/theme.css` with scoped LTS tokens and minimal responsive dashboard styling.
- Group existing Platform operational navigation consistently without changing access rules.
- Create `tests/Feature/PlatformDashboardTest.php` for route rendering, truthful empty state, and retained panel access.
- Create `docs/implementation/TASK-03-LTS-DASHBOARD.md` with required implementation findings.

- [ ] Write focused failing Platform Overview tests.
- [ ] Run those tests and confirm the missing landing experience is the failure.
- [ ] Implement the central LTS shell/theme and static Overview without domain queries.
- [ ] Run focused tests, relevant panel regression tests, PHP syntax checks, and the existing frontend build.
- [ ] Inspect final diff, changed-file scope, and any available rendered viewport evidence; report unavailable visual checks honestly.

No commit step is included because Task 03 prohibits commits.
