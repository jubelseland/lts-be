# Task 04 LTS Users & RBAC Implementation Plan

> **For agentic workers:** Execute the plan in this session in small test-first steps. No dependency changes, commits, or pushes.

**Goal:** Add independent LTS-only roles, permissions, management, bootstrap, and server-side authorization while preserving Platform and Tenant realms.

**Architecture:** Add UUID-backed LTS role and permission models with role and user pivots. A single catalog defines permissions and five default roles; model helpers union permissions and scope the Super Admin bypass to `LtsUser`. Filament resources, the Overview page, a protected bootstrap command, and focused tests use only the `lts` guard.

**Tech Stack:** Laravel 13, Filament 5, Eloquent, SQLite test database, Pest.

**Spec:** Latest user supplied Task 04 FINAL pasted brief.

## Global Constraints

- Keep `/platform` (`PlatformUser`) and `/app` (`User`) authorization untouched.
- Do not add packages, default credentials, or per-user permission overrides.
- Do not add fake module resources/pages for future permissions.
- Preserve custom roles and assignments during catalog sync.
- Do not commit or push; stop after Task 04.

## Review Focus

- Inactive or unassigned LTS users cannot enter Overview or protected resource routes.
- All roles compose by permission union, while only the LTS `superadmin` key bypasses new permissions.
- Last active Super Admin cannot be deactivated or stripped of that role.
- Catalog synchronization never removes custom roles or user assignments.
- Same-email identities in Platform and Tenant remain unable to authenticate to `/lts`.

---

### Task 1: LTS schema and permission catalog

**Files:** Create LTS migrations, models, catalog/synchronizer, factories and unit/feature coverage; modify only `LtsUser` for relationships/helpers.

**Interfaces:** `LtsPermissionCatalog::permissions(): array`, `::roles(): array`; `LtsAuthorizationSynchronizer::sync(): void`; `LtsUser::hasRole()`, `hasAnyRole()`, `hasPermission()`, `hasAnyPermission()`.

- [x] Test permission bundles, role union, Super Admin bypass, and preserved custom assignments.
- [x] Run focused tests and verify expected failure before implementing.
- [x] Implement dedicated UUID tables/models, catalog, synchronization, and `LtsUser` helpers.
- [x] Run focused tests and verify pass.

### Task 2: Management, access, safety and bootstrap

**Files:** Create LTS User/Role resources/pages, authorization base, management service, bootstrap command; modify LTS Overview and panel provider only as needed.

**Interfaces:** Resource access is based on `lts-users.*` / `lts-roles.*`; bootstrap is `lts:bootstrap-superadmin`; Overview requires `dashboard.view`.

- [x] Add request tests for guarded Overview/resources, management capabilities, cross-realm denials, and final-admin safety.
- [x] Run focused tests and verify expected failure before implementation.
- [x] Implement server-side access, grouped system-catalog permission forms, custom-role restrictions, and safe account provisioning.
- [x] Run focused tests and verify pass.

### Task 3: Verification and implementation report

**Files:** Create `docs/implementation/TASK-04-LTS-USERS-RBAC.md`.

- [x] Run syntax, Pint, route, configured database inspection, application boot, focused tests with bounded time, and `git diff --check`.
- [x] Document only verified outcomes, actual role matrix, limitations, risks, and Task 05 inputs.
- [x] Confirm all unrelated dirty files remain preserved and no Task 05 work started.
