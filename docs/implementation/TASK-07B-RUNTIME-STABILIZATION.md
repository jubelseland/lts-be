# TASK 07B — Runtime, PostgreSQL & Regression Stabilization

**Date:** 27 October 2026 (Asia/Bangkok)
**Result:** PASS WITH RISKS
**Scope:** Stabilization only. No Task 08 domain features.

## Objective

Resolve the Platform navigation exception, explain the `/app/login` test discrepancy from the application behavior, verify the CMS/LTS migrations on a safe PostgreSQL target, and rerun the focused regressions without modifying the populated local application database.

## Skills Used

- `using-superpowers`
- `systematic-debugging`
- `laravel-specialist`
- `postgres-best-practices`
- `test-driven-development`
- `verification-before-completion`
- `documentation-and-adrs`
- `docker-compose-patterns` (used for the repository's existing PostgreSQL service)
- `playwright-cli` (browser was already available; no browser tooling was installed)
- `codebase-memory` (MCP transport was unavailable, so source/file inspection was used as fallback)

## Initial Known Failures

Task 07 recorded two focused-suite failures: the Platform navigation icon conflict and an `/app/login` expectation returning 404 without a Tenant context. It also recorded `/news` returning 500 because `news_articles` was absent from the then-configured local PostgreSQL schema. The application database was not migrated as part of investigating those failures.

## Platform 500 Root Cause

Filament 5.7.8 rejects a navigation group that has an icon when any item in that group also has an icon. `Operasional Platform` had the group icon while its Platform pages/resources already declared their own icons. The exception came from Filament's sidebar group rendering guard.

## Platform Resolution

Removed the icon from the `Operasional Platform` navigation group and retained the group, all its child item icons, pages, and resources. No Platform operation or panel boundary was removed. The authenticated Platform dashboard regression now renders successfully.

## Tenant Login Investigation

### Expected Tenant Authentication Route

`GET /app/login`, route name `filament.ssb.auth.login`, handled by the App panel's `SsbLogin` page.

### Root Cause and Resolution

The route exists. The App panel applies `SetSingleTenant`, which requires an existing Tenant context and returns 404 when none is available. The failing regression had no Tenant fixture, so it tested an intentionally context-less state. Updated the test to create a Tenant before asserting that `/app/login` returns 200. No application route, guard, provider, or Tenant authorization behavior was changed.

## PostgreSQL Safety Investigation

The configured local `ssb` database on port 5432 was an existing populated working database (106 user tables at inspection). Its migration status was inspected read-only. No migrations, seed commands, or write queries were run against it. Its credentials are omitted from this report.

The Docker PostgreSQL test database was the isolated target used for clean-state verification; the populated local database was not used for migration testing.

## Dedicated PostgreSQL Verification Environment

Used the repository's existing `pgsql` Compose service (`postgres:16`) on host port 5434. The verification cluster had no prior container or project data volume when inspected. A dedicated `liga_top_skor_test` database was created in that new local cluster. The Compose file and `.env` were not changed. The test volume was intentionally retained as a local verification environment; it was not removed with `down -v`.

On this re-audit, Docker Engine is not running, so the retained service/database could not be queried again from the current session. The PostgreSQL results below refer to the completed verification run recorded for this task, not a fresh database run in this re-audit.

## Migration Verification

All 120 migrations completed against the clean dedicated PostgreSQL database; 0 were pending afterward. This included LTS identity/RBAC, administrative region provider, LTS Region/Zone coverage, CMS, and Media Library migrations. Migration and schema checks found no table collisions. PostgreSQL 16.13 was used.

Schema inspection confirmed UUID CMS/media relationships and the `lts_zone_regencies` restrictions to both the LTS Zone and administrative Regency records.

## Region Provider Verification

Used `aliziodev/laravel-wilayah` through the application's configured provider. The normal `wilayah:seed` path was used; `wilayah:install` and `wilayah:seed --fresh` were not used. Reference-data counts in the isolated PostgreSQL database were:

- Provinces: 38
- Regencies/cities: 514
- Districts: 7,285
- Villages: 83,762

A full hierarchy query resolved `32 → 32.73 → 32.73.07 → 32.73.07.1001` to Jawa Barat → Kota Bandung → Sukajadi → Pasteur, postal code 40161. Only administrative reference data and the `LtsAuthorizationSeeder` system roles/permissions were seeded; no LTS user or business/content records were created.

## CMS PostgreSQL Verification

Focused CMS feature coverage exercised NewsCategory, NewsArticle, Page, Banner, Gallery/GalleryItem, Sponsor, Media Library attachment behavior, slug uniqueness, and foreign-key constraints on PostgreSQL. An expected duplicate-key test initially exposed PostgreSQL's aborted-transaction behavior inside a test transaction; each expected duplicate insert now runs in a nested transaction/savepoint, isolating the expected constraint error. The same test passes on both PostgreSQL and SQLite.

## Public Runtime Verification

After the Task 06 schema was available in the local runtime, `/news` returned HTTP 200 and rendered the truthful empty state `Belum ada berita di sini.` No fake news content was seeded. The existing local database was only observed through browser GET requests; it was not migrated or written by this task.

## Browser Verification

Used the already available Chromium browser at mobile (375×812) and desktop (1440×900) sizes. Smoke checks returned `/` 200, `/news` 200, `/gallery` 200, `/lts/login` 200, `/app/login` 200 with Tenant context, and `/platform` redirected unauthenticated visitors to its login page, which returned 200. The `/news` page exposed its empty-state heading without console/page errors in the focused capture. No browser package or application asset was installed or changed.

## Tests

Fresh re-audit run of the focused combined suite (default test connection): **79 passed, 285 assertions, 124.82 seconds**.

The completed dedicated PostgreSQL run also reported **79 passed, 285 assertions, 41.28 seconds** across Public CMS, CMS publication rules, administrative provider, Region/Zone, Filament resource, LTS authorization, and panel separation tests.

Pint and PHP lint passed for the affected PHP files. Targeted PHPStan analysis of `PlatformPanelProvider.php` passed. Route listing confirmed Platform, LTS, and App login routes and panel registrations. No frontend build was needed because no frontend source changed.

## Existing Composer Advisories

No dependencies or lockfile entries were added or updated for Task 07B. The existing locked dependency audit baseline contains five advisories across four packages: Filament (medium), `league/commonmark` (medium and high), Livewire (medium), and `symfony/http-foundation` (severity not reported). A fresh `composer audit --locked` could not reach Packagist because of a network timeout; offline audit also could not retrieve the advisory database. These advisories were not remediated in this stabilization task.

## Database Changes

No schema or data change was made to the populated local `ssb` database. The isolated `liga_top_skor_test` database was created in the fresh local Compose cluster, migrated for verification, and used by the test suite. After `RefreshDatabase` tests, only the official administrative reference data and LTS system authorization catalog were seeded again. No fake business, news, sponsor, or LTS account records were created. The dedicated local test volume remains intentionally retained.

## Environment Changes

No `.env`, Compose file, Composer manifest, or lockfile change was made. The Docker service was started for the prior isolated verification and was not removed. On this audit pass the Docker daemon is stopped, preventing a fresh PostgreSQL rerun.

For a future local setup using the repository's existing Compose service:

1. Start Docker Desktop, then run `docker compose up -d pgsql` from the repository root.
2. Create the dedicated database once, if it does not already exist: `docker compose exec -T pgsql createdb -U postgres liga_top_skor_test`.
3. Point the local Laravel environment at `127.0.0.1:5434`, database `liga_top_skor_test`, and the existing local Compose PostgreSQL credentials. Keep secrets only in the local environment; do not commit them.
4. Run `php artisan migrate --force --no-interaction`, then `php artisan wilayah:seed --no-interaction`, then `php artisan db:seed --class='Database\Seeders\LtsAuthorizationSeeder' --force --no-interaction`. Do not use `migrate:fresh` or `wilayah:seed --fresh` against a database whose contents are not disposable.
5. Open the existing Herd site (`http://liga-top-skor.test`) to boot the application; do not start a second PHP web server. If an LTS operator account is needed, use the existing interactive `php artisan lts:bootstrap-superadmin` command and supply operator-selected credentials; this task did not execute it.

## Regression Results

- Platform: icon conflict removed; authenticated dashboard test and Platform panel smoke check pass.
- LTS: panel identity, authorization, Region/Zone, and CMS regression coverage passes in the combined suite.
- Tenant: `/app/login` is registered and returns 200 when the required Tenant context exists; route behavior remains unchanged.
- Public CMS: `/news` returns a rendered empty state rather than the previous missing-table 500 when run against a schema with CMS migrations applied.

## Remaining Risks

- The five existing Composer advisories remain unresolved and could not be refreshed against Packagist during this audit.
- Docker Engine is currently stopped, so the retained PostgreSQL verification database was not rechecked in this pass; its successful PostgreSQL run is from the completed prior verification.
- The public site still has the exact-slug legacy news fallback documented by Task 07; editorial review/import is still needed before that fallback can be removed.
- PostgreSQL verification proves the isolated test schema and focused workflows, not production deployment or production data migration.

## Readiness for Task 08

**READY.** The identified runtime/test regressions are explained and covered, and the relevant schema and flows completed dedicated PostgreSQL verification. Task 08 may proceed as a separate task after the remaining dependency and legacy-content risks are tracked; no Task 08 model or feature was started here.
