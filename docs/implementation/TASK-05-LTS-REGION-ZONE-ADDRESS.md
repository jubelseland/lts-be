# TASK 05 — LTS Region, Zone & Address Foundation

**Date:** 26–27 October 2026 (Asia/Bangkok)  
**Result:** PASS WITH RISKS  
**Scope:** Indonesian administrative-region provider boundary, LTS Region/Zone coverage, reusable address validation and cascading Filament fields. No Club, Player, Competition, Venue, Platform, Tenant, or public API implementation.

## Objective

Provide standardized Indonesian administrative geography through one package behind an application-owned contract; add LTS-owned operational Regions and Zones with validated regency/city coverage; and provide reusable address fields for later LTS owner forms. The administrative hierarchy remains distinct from LTS operational grouping.

## Package Evaluation

The package metadata, current release, source, migrations, seeders, sync/cache behavior, tests, license, and Composer resolution were inspected. The current repository requires PHP `~8.3.36`, has Laravel `13.30.1`, and declares PostgreSQL 16 in deployment configuration.

| Check | `aliziodev/laravel-wilayah` | `laravolt/indonesia` fallback |
|---|---|---|
| Current release | [`v1.0.73`](https://github.com/aliziodev/laravel-wilayah/releases/tag/v1.0.73), published 20 September 2026 | [`v0.41`](https://github.com/laravolt/indonesia/releases/tag/v0.41), released 3 March 2026 |
| License | MIT | MIT |
| Runtime compatibility | PHP `^8.2|^8.3`; Illuminate 11/12/13. Repository PHP 8.3.36 and Laravel 13 fit. | PHP `^7.3|^8.0`; Illuminate Support 8 through 13. Release notes say Laravel 13 compatibility. |
| PostgreSQL | README explicitly supports PostgreSQL 15+; migration source uses Laravel Schema and PostgreSQL-specific full-text support is optional. | Migrations use Laravel Schema and configurable connection/table prefix. No explicit PostgreSQL support claim was found in the reviewed docs. |
| Data hierarchy and identifiers | Province → Regency/City → District → Village. String code fields retain dotted codes (for example `32.73.07.1001`); vendor integer IDs are internal only. | Province → City → District → Village. Code fields are strings but use differing widths and parent fields (`province_code`, `city_code`, `district_code`); the reviewed village code is 10 characters and does not follow the selected dotted-code representation. |
| Data source / freshness | [`cahyadsn/wilayah`](https://github.com/cahyadsn/wilayah) and [`cahyadsn/wilayah_kodepos`](https://github.com/cahyadsn/wilayah_kodepos); package metadata snapshot `2026.09.20`. Its [repository README](https://github.com/aliziodev/laravel-wilayah) describes a daily upstream check and patch release workflow. | [README](https://github.com/laravolt/indonesia) identifies `edwardsamuel/Wilayah-Administratif-Indonesia`; source CSVs and migrations date from 2016. No package sync/update workflow was found. |
| Migration footprint | Four core tables; optional islands/area/population migrations are published but no-op while their feature flags remain false. Default table names are generic and configurable. | Four tables (`provinces`, `cities`, `districts`, `villages`) with configurable prefix; potential generic-name collisions. |
| Seeding/update behavior | Chunked upserts insert new rows and update selected names/type/postal fields; no deletes. `--fresh` truncates. | Seeders use `insertOrIgnore`, so the inspected path does not update changed rows. |
| Cache behavior | Package cache-clear flushes the whole selected store if that store does not support tags. This is isolated in this integration; see **Cache** below. | No comparable built-in cache/sync behavior was found in the reviewed package files. |
| Maintenance indicators | GitHub source showed a 20 September 2026 push, 99 commits, 3 stars and no open issues at review time. This is current but a small maintainer/community footprint. Package includes hierarchy, seed and sync feature tests. | GitHub showed 682 stars, 210 forks, 5 open issues and a 3 March 2026 push. The community footprint is larger, but the reviewed dataset/update workflow is older. |
| Dependency resolution | Targeted Composer resolution added only this package; no other package was upgraded or removed. | Not installed. |

**Decision:** the preferred package passed the compatibility and safety gate. Its current dated data snapshot, dotted string codes, explicit PostgreSQL support, postal-code field and upsert path fit this task better. The smaller maintenance footprint and imperfect sync preview remain risks. The Task 02 candidate decision is confirmed, so no architecture correction was needed.

## Selected Provider

- **Package:** `aliziodev/laravel-wilayah`
- **Version:** `v1.0.73` (Composer constraint `^1.0.73`; lockfile pins this release)
- **License:** MIT
- **Data source:** package `data/version.php` identifies `cahyadsn/wilayah` and `cahyadsn/wilayah_kodepos`, with source hashes and data date `2026-09-20`.
- **Compatibility:** package Composer metadata allows PHP `^8.2|^8.3` and Illuminate `^11|^12|^13`. Its README states PostgreSQL 15+ support.
- **Why selected:** it supplies the four-level hierarchy and canonical dotted string codes, has current data and a controlled upsert sync path, and is compatible with the repository stack.

## Installation Method

1. Added only `aliziodev/laravel-wilayah` with a targeted Composer requirement; lock resolution reported one install, zero updates and zero removals.
2. Did **not** run `php artisan wilayah:install`.
3. Inspected package config and all seven migration files before publishing. Published `wilayah-config` and `wilayah-migrations` separately.
4. Configured the four core tables with `lts_admin_` names. Optional package features remain disabled, so their three published migration files do not create tables.
5. Checked the repository migration inventory for `provinces`, `regencies`, `districts`, and `villages`; no pre-existing migration-defined collisions were found.
6. Package data was seeded only through feature tests using the test environment’s in-memory SQLite database. No migration or seed command was run against the configured PostgreSQL database.

The package `wilayah:seed --fresh` option truncates its tables and is not part of the approved operational procedure.

## Provider Abstraction

`App\Contracts\AdministrativeRegionProvider` is the app-owned contract. `WilayahAdministrativeRegionProvider` is its only binding and the only production application class that imports the vendor facade/models. It returns normalized arrays containing string `code`, `name`, and, for villages, nullable `postal_code`; it never returns vendor Eloquent records or vendor integer IDs.

The contract supports province/regency/district/village lists, lookup by code, bulk regency label lookup, and village lookup by postal code. `AdministrativeAddressValidator` validates submitted hierarchy and formats. It rejects unknown codes, missing ancestors, and parent/child mismatches server-side. `ValidAdministrativeAddress` attaches the same validation to reusable Filament address fields.

## Administrative Hierarchy

The provider implements:

`Province → Regency/City → District → Village/Kelurahan`

All codes remain strings, preserving zeroes and separators. Dependent lookups query only children of the selected parent. The cached province list is small; village options are constrained to the selected district.

The selected v1.0.73 data snapshot seeded and passed integrity tests with:

- Provinces: **38**
- Regencies/cities: **514**
- Districts: **7,285**
- Villages: **83,762**

The test also looked up `32 → 32.73 → 32.73.07 → 32.73.07.1001`, asserted normalized output, and rejected an unknown province and mismatched hierarchy.

## Address Convention

`AdministrativeAddressFields::make()` supplies `address_line`, `province_code`, `regency_code`, `district_code`, `village_code`, and `postal_code`. The free-text street/building/RT/RW field is separate from standardized administrative codes. `AdministrativeAddressFields::preview()` resolves a human-readable label without storing a competing formatted address.

Changing a parent clears all descendant codes and the postal-code suggestion. Selecting a village suggests its package postal code if present; the text field remains editable. Validation requires a five-digit postal code when supplied, but does not treat the package value as unquestionable truth or require it to match a single village record.

## Cascading Selection

The reusable schema uses native Filament `Select` components with search, visible labels, keyboard support, disabled child fields until their parent is selected, and reactive descendant clearing. A user sees provinces, then only that province’s regencies, that regency’s districts, and that district’s villages. It does not load the national village list into the browser. The address helper is ready for later LTS owner forms; no current Tenant form was converted.

The Zone coverage editor uses a repeater of Province → Regency/City pairs. Province is an editing aid and is not stored as coverage truth. Mobile defaults to one column and tablet/desktop use two columns. No custom JS or CSS was added. A rendered browser/device viewport check was not performed.

## LTS Region

`LtsRegion` is an application-owned operational grouping in `lts_regions`, with UUID, unique name, optional description and active state. The `/lts/regions` Filament resource supports create, view, edit and activation/deactivation. It has a zone count and a truthful empty state. There is no delete action; database restrictions prevent deleting a Region that still has Zones.

## LTS Zone

`LtsZone` is an application-owned grouping in `lts_zones`, with UUID, parent Region, name unique within that Region, optional description and active state. The `/lts/zones` resource resolves coverage labels through the provider and shows a truthful empty state. There is no delete action; database restrictions prevent deleting a Zone with coverage mappings.

## Zone Coverage

`lts_zone_regencies` stores only `lts_zone_id` and canonical `regency_code` (plus its UUID and timestamps). The regency code references the configured provider regencies table with delete restriction. Province and regency names are not copied into LTS tables. The service verifies each code exists and that its selected province matches before saving.

## Coverage Uniqueness Decision

Architecture review found no existing requirement for overlapping zones. A database unique constraint on `regency_code` prevents a Regency/City from being assigned to multiple zones, including inactive mappings. This is deliberately stronger than “one active zone”: an inactive mapping can be removed before a code is reassigned, while new coverage cannot be added to an inactive Zone or Region. Duplicate and unknown codes are also rejected in the service.

## Database Changes

All changes are additive. No existing table was renamed, rewritten, backfilled or dropped.

## Vendor Tables

The four enabled package tables are `lts_admin_provinces`, `lts_admin_regencies`, `lts_admin_districts`, and `lts_admin_villages`. They retain package-managed names, internal integer parent keys, string canonical codes, indexes, and foreign keys. Postal code is nullable on a village. Package migrations create the hierarchy only; package data is separate from migrations.

## Application Tables

- `lts_regions`: UUID, unique name, description, active flag, timestamps.
- `lts_zones`: UUID, restricted FK to Region, per-Region unique name, description, active flag, timestamps.
- `lts_zone_regencies`: UUID, restricted FK to Zone, fixed-width string regency code with FK to the provider table, global unique code, timestamps.

No Club, Player, Competition, Venue, address-owner, or geographic authorization-scope table was added.

## Authorization

Both resources extend the existing `LtsResource` and use `regions.view` and `regions.manage`. `regions.view` allows list/read routes; create/edit and server-side record handlers require `regions.manage`. Tests cover Super Admin, Competition Admin, Match Operator, Content Admin, Finance Admin, and a view-only user. No role-name authorization, new permission keys, Platform authorization change, or Tenant authorization change was added.

## UI

The Region and Zone resources are registered only in `LtsPanelProvider`; route checks confirm `/lts/regions*` and `/lts/zones*` exist and corresponding Platform/SSB resource routes do not. They use the existing Filament theme and standard forms, tables, status badges, and actions. No public API or custom frontend dependency was introduced.

## Tests

Focused Task 05 tests passed: **15 tests, 53 assertions** across provider hierarchy/data integrity, full data counts, sync dry-run, postal-code lookup, address preview/validation, Region/Zone persistence and restrictions, coverage uniqueness/inactive behavior, Filament form creation, reusable address fields, cache isolation, LTS-only routes, and permissions.

The existing Task 04 regression set was also run: **25 passed, 2 failed**. The two failures match the already documented unrelated issues: Platform’s `Operasional Platform` navigation group icon conflicts with item icons, and `/app/login` returns 404 in `LtsPanelSeparationTest`. They were not changed in Task 05.

Pint ran on dirty PHP files; `git diff --check` passed. No frontend build was needed because no JS/CSS changed.

## PostgreSQL Verification

**POSTGRESQL RUNTIME VERIFICATION = NOT PERFORMED.** `.env` selects `pgsql` with database name `ssb`, and no separate database was established as a safe test target. Package declarations and migrations support PostgreSQL, but SQLite tests are not evidence of runtime success on PostgreSQL. No command connected to or modified that configured database.

## Package Update Procedure

For a future reviewed update:

1. Back up the target database and confirm its target/environment.
2. Run `composer update aliziodev/laravel-wilayah` only; review `composer.json` and `composer.lock`.
3. Inspect the new package’s migration/config/data diff and upstream hashes before seeding.
4. Run `php artisan wilayah:version` and `php artisan wilayah:sync --dry-run` against the approved target. The package dry-run reports counts, not a complete name/code diff; its `--diff` path explicitly says a detailed changelog is unavailable. Review package data changes separately.
5. After approval, run `php artisan wilayah:sync` and confirm its prompt. It uses upsert: adds rows and updates selected names/type/postal fields without deleting old rows. Never use `wilayah:seed --fresh` in production.
6. Verify counts, parent links and sampled addresses, then run focused application checks. Review renamed/retired codes explicitly so historical application references remain understandable.

The package cache uses a dedicated `lts_wilayah` file store under `storage/framework/cache/lts-wilayah`; its cache-clear command therefore cannot flush the app’s normal cache store. Cache can be safely cleared with `php artisan wilayah:cache-clear`.

## Existing TenantLocation Compatibility

`TenantLocation` remains untouched and continues to use free-text `address`, `province`, `city`, `district`, and `postal_code`, plus its Google Maps place/formatted-address/embed/coordinate fields. Tenant profile forms and the existing Google Maps picker were inspected but not modified. No fuzzy name matching or backfill was performed. Any future conversion needs a separate reviewed mapping/backfill, preserving the original text and resolving unmatched/ambiguous values for review.

## Dependencies Added

One direct Composer dependency only: `aliziodev/laravel-wilayah:^1.0.73`. No fallback package, npm package, Redis requirement, or other dependency was added.

`composer validate --no-check-publish` reports a valid manifest; its exact-version warnings apply to two existing dependencies, not the new package. `composer audit --locked` found five advisories across four existing packages (`filament/filament`, `league/commonmark`, `livewire/livewire`, and `symfony/http-foundation`). Composer’s targeted resolution made no updates/removals, and the new region package was not listed among advisories. These findings are unrelated to the selected package and remain unresolved.

## Known Risks

- Alizio has a small public maintainer/community footprint despite recent releases and current data.
- Administrative codes and boundaries can change. Package sync preserves old rows but names and postal values for existing codes may update; display labels are resolved from current provider data.
- Package `--dry-run` only gives count deltas, not a trustworthy row-by-row change report. Review the package’s data/source diff before applying an update.
- The village dataset gives at most one nullable postal-code suggestion per row; actual addresses may differ or remain incomplete. Operators can edit the suggestion.
- PostgreSQL runtime and browser viewport verification remain unperformed.
- The two unrelated Task 04 regression failures listed above remain.

## Inputs for Task 06

CMS can reuse the provider contract if a future CMS record needs an administrative address, while retaining its own address fields and LTS permissions. CMS work must not treat LTS Region as a government Province, copy provider names into LTS coverage, or change TenantLocation data. Task 06 has not been started.

