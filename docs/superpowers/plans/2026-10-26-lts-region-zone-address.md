# LTS Region, Zone & Address Foundation Implementation Plan

> **For agentic workers:** Use native inline execution. This plan implements Task 05 in the current repository.

**Goal:** Add a package-backed Indonesian administrative geography boundary, validated cascading address fields, and LTS-owned Region/Zone coverage under `/lts`.

**Architecture:** Configure the selected package with LTS-prefixed tables and an isolated cache store. Normalize package access behind `AdministrativeRegionProvider`; keep business groupings in UUID LTS tables and enforce unique, validated regency-code coverage. Build Filament resources with existing LTS RBAC and native reactive selects.

**Tech Stack:** Laravel 13, Filament 5, PostgreSQL production architecture, SQLite in-memory feature tests, `aliziodev/laravel-wilayah`.

**Spec:** Task 05 request supplied in the session; implementation report at `docs/implementation/TASK-05-LTS-REGION-ZONE-ADDRESS.md`.

## Global Constraints

- Only `/lts` and LTS authorization may change; preserve Platform and Tenant realms.
- Do not add Club, Player, Competition, or Venue functionality, or seed fake LTS geography.
- Keep administrative codes as strings; validate every submitted hierarchy and mapped regency.
- Never run destructive migration/seed modes or mutate the configured PostgreSQL database.
- Add at most one region package and do not run a broad Composer update.

## Review Focus

- Parent/child mismatch or unknown code: `AdministrativeRegionProviderTest`.
- Dataset hierarchy and normalized code shape: `AdministrativeRegionProviderTest`.
- Duplicate, inactive, or unknown zone coverage: `LtsRegionZoneTest`.
- View-only and role boundary checks: `LtsRegionAuthorizationTest`.
- Package cache clearing must not flush the default application cache: dedicated cache store/config inspection.

## Implementation Tasks

1. Add provider and validator tests; verify the unresolved contract fails.
2. Implement the normalized provider adapter and server-side hierarchy validator.
3. Add LTS Region, Zone, and restricted canonical-code coverage tables/models/service.
4. Add reusable cascading address fields and Region/Zone Filament resources.
5. Register resources only in `/lts`; verify existing permission semantics.
6. Run focused tests in SQLite, inspect route boundaries, Composer audit and source diff.
7. Record PostgreSQL runtime verification as not performed because the configured database is not known to be safe.
8. Write the Task 05 implementation report and stop before Task 06.
