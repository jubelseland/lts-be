# Liga Top Skor Release Checklist

This checklist is a release control, not a deployment authorization. Current Task 21-R3 decision is **NO-GO**. Local stabilization, PostgreSQL concurrency, build, and image evidence is recorded below; hosted CI execution, full browser workflows, and remote-script review remain release controls.

## Release Approval

- [ ] Task 21 audit updated with final full-suite summary; release blockers remain open, so approval is withheld.
- [ ] Release owner approves the recorded decision and risk register.
- [ ] Confirm target commit/image digest and environment configuration.
- [ ] Confirm no debug mode, development credentials, or local-only service endpoints are enabled.
- [x] Refresh Composer and npm security audits from a current advisory database; assign disposition/owner to each remaining advisory. Composer reports no advisories; npm's four High Firebase/Firestore/gRPC findings are documented as non-reachable in the shipped runtime, with the application dependency maintainer as owner.

## CI and Image

- [x] Make required tests a CI gate before publishing an image. `.github/workflows/test-only.yml` provides PR/manual/reusable test-only execution, and `.github/workflows/deploy-staging.yml` calls it before the build; GitHub Actions execution has not been observed.
- [ ] Review `.github/workflows/deploy-staging.yml` and the remote deploy script `/srv/platform/scripts/deploy/liga-topskor-staging.sh`; verify it does not run destructive database commands.
- [ ] Verify image revision label and PHP 8.3.36 runtime. Local image PHP 8.3.36 verified; release revision label remains to verify in CI.
- [x] Build with the exact release lockfiles; retain build logs and image digest. Local image build passed; no image was pushed.
- [x] Confirm `php artisan optimize --no-interaction` succeeds in the release image. Local ephemeral image run passed.
- [ ] Confirm container health endpoint `/up` returns HTTP 200 after deployment.

## Database

- [x] Review every pending migration against the production PostgreSQL version/schema. No migration was added in Task 21-R3; disposable PostgreSQL 16.13 has 140/140 repository migrations applied.
- [ ] Take and verify a database backup/snapshot using the hosting process before production migrations.
- [ ] Never run `migrate:fresh` or `db:wipe` against production.
- [ ] Apply only reviewed additive migrations with `php artisan migrate --force` after backup approval.
- [ ] Capture migration status and application health after migration.
- [ ] Treat rollback as an application/image rollback plus a separate deliberate database recovery decision. Do not assume reversing application code reverses data safely.
- [ ] Confirm projections/canonical records can be reconciled or rebuilt according to their domain services where applicable.

## Storage and Queue

- [ ] Verify public media/storage URLs work and storage permissions are correct.
- [ ] Verify PlayerDocument objects remain private and are accessible only through authorized LTS download paths.
- [ ] Confirm queue worker connection, retry/backoff, failed-job monitoring, and process restart behavior.
- [ ] Confirm scheduler is installed only if scheduled tasks are required and verify due tasks.
- [ ] Confirm external notification providers are configured without exposing credentials in logs.

## First LTS Administrator

- [ ] Use the established `lts:bootstrap-superadmin` command/process from Task 04 in a controlled environment.
- [ ] Supply the initial account details through approved secret handling; do not put credentials in source control, tickets, shell history, or this checklist.
- [ ] Verify the account can sign in at `/app/login`, has the intended LTS permissions, and cannot authenticate into Platform or Tenant realms by identity reuse.
- [ ] Rotate or remove bootstrap access according to the operational procedure.

## Cache and Runtime

- [ ] Run the verified production optimization flow for the release image (`php artisan optimize --no-interaction`) during image build or controlled release preparation.
- [ ] Confirm `APP_ENV=production`, `APP_DEBUG=false`, correct `APP_KEY`, PostgreSQL connectivity, storage/cache drivers, and trusted proxy/HTTPS settings.
- [ ] Confirm no request depends on a development-only service or package.
- [ ] Keep cache clearing/rebuild actions coordinated with the deployment process; do not clear shared production cache ad hoc.

## Post-Deploy Health and Smoke

- [ ] Public homepage loads and assets resolve.
- [ ] `/app/login` loads; authenticated LTS admin smoke succeeds.
- [ ] Public competitions, matches, and CMS news load with correct published visibility.
- [ ] Verify one approved public competition/match detail path and relevant standings/statistics output.
- [ ] Verify a restricted PlayerDocument cannot be downloaded anonymously or by an unauthorized LTS account.
- [ ] Verify finance and notifications remain permission-protected.
- [ ] Verify queue/worker health and error logs.
- [ ] Check browser flows at 375 px, 768 px, and 1440 px for public and LTS admin surfaces.
- [ ] Run keyboard focus and accessibility smoke on login, navigation, forms, tables, and dialogs.
- [ ] Monitor HTTP 5xx, failed jobs, database errors, storage errors, and application logs for the agreed observation window.

## Rollback

- [ ] Identify the last known-good immutable image and confirm it can be redeployed.
- [ ] Document who can initiate rollback and how traffic/worker processes are switched.
- [ ] Preserve logs and deployment metadata for diagnosis.
- [ ] Roll back application code/image only after checking schema compatibility with the previous version.
- [ ] Do not automatically roll back database migrations. Restore a verified backup or apply a reviewed forward correction if required.
- [ ] Re-run health checks and authenticated/public smoke flows after rollback.

## Release Record

| Field | Value |
|---|---|
| Release decision | NO-GO pending Task 21 blockers |
| Approved by |  |
| Image digest / revision |  |
| Backup reference |  |
| Migration review evidence |  |
| Deploy script review |  |
| Public/admin smoke evidence |  |
| Rollback owner |  |
| Release timestamp |  |

## Task 21-R Local Evidence

- Target PHP: 8.3.36.
- PostgreSQL release-test database: `liga_top_skor_release_test`; 139 migration rows matched 139 source migrations.
- Local Docker image: `liga-top-skor:task21r-final-20261029`; PHP 8.3.36, optimize pass, `/up` HTTP 200.
- Focused LTS PHPStan: pass for `app/Filament/Lts` and selected LTS services.
- Required PHP 8.3.36 full suite: 3 skipped, 1,232 passed (7,644 assertions), 533.82 sec; skips are explicit PostgreSQL CHECK-constraint-only tests under SQLite. Browser and PostgreSQL concurrency evidence remain open.
- Remote deploy review: blocked because `/srv/platform/scripts/deploy/liga-topskor-staging.sh` is unavailable here.
- CI gate: implemented in workflow source; GitHub Actions run not observed.

## Task 21-R2 Final Gate Closure (2026-10-29)

- Target PHP 8.3.36 full suite rerun: **1,224 passed, 3 skipped, 8 failed (7,548 assertions)**. Release approval remains unchecked.
- Scoped LTS PHPStan rerun, including finance, transfer, and membership services: **38 errors**. The Task 21-R PHPStan PASS is not carried forward as current evidence.
- Disposable PostgreSQL `liga_top_skor_release_test`: PostgreSQL 16.13; 140 repository migrations / 140 applied. This is migration-state evidence only; required concurrency races remain unchecked.
- Fresh Composer audit: 0 advisories. Fresh npm audit: 4 High Firebase/Firestore/gRPC findings; source, production bundle, and final runtime inspection support **NOT RUNTIME-REACHABLE / ACCEPTED RISK** for current runtime. Keep the advisory disposition tracked.
- Fresh frontend build passed. Local image `liga-top-skor:task21r2-final-20261029` built; PHP 8.3.36, optimize passed, and `/up` returned HTTP 200. The image was not pushed.
- Limited GET-only Chromium 155 public smoke at 375×812: `/`, `/news`, `/competitions`, `/matches`, `/clubs` returned HTTP 200 and navigation completed with no uncaught page-error event observed; it used the local Herd database and no writes. Full public/admin browser matrix and live polling remain unchecked because representative disposable fixtures and auth flows were not exercised. CI execution: unchecked; no safe test-only workflow execution path was available. Remote deploy script review: unchecked; the script was unavailable and no SSH was attempted.
- Release decision remains **NO-GO**. No staging/production deployment, image push, commit, or push occurred.

## Task 21-R3 Current Worktree Stabilization (2026-10-29)

- Full PHP 8.3.36 suite: **1,232 passed, 3 skipped, 0 failed (7,644 assertions)** in 1,303.92 sec. Focused regression set: **49 passed (348 assertions)**. The three skips are PostgreSQL-only CHECK constraint tests under SQLite. The R2 log was not retained, so its exact eight historical failure names cannot be fully reconciled one by one.
- Scoped LTS PHPStan including finance, transfer, and membership services: **[OK] No errors**.
- PostgreSQL 16.13 disposable release-test database: **140 source migrations / 140 applied**. Separate-process payment, pending-transfer, and approval races each yielded one success and one invariant-preserving rejection. Partial unique pending-transfer index verified in the PostgreSQL catalog.
- `composer audit --locked --no-interaction`: 0 advisories. `npm audit`: 4 High Firebase/Firestore/gRPC findings remain tracked as an accepted dependency-tree risk; Messaging is used, Firestore application APIs were not found, and gRPC implementation code is not in the inspected browser bundle/runtime image.
- `npm run build` passed. Fresh local image `liga-top-skor:task21r3-final-20261029` built with digest `sha256:b9afa6db8ca736f130772d9978adb6deffdf0e0e51749450cd4acfd599f124e5`; PHP 8.3.36, optimize pass, `/up` HTTP 200. No image was pushed.
- Test-only CI workflow was added and locally YAML-parsed; staging now reuses it before image build. A hosted GitHub Actions execution has not been observed.
- Disposable Chromium smoke covered public pages and login shells at the listed viewport sizes; tested URLs returned HTTP 200 after adding a test-only Tenant fixture. The final home capture had no console/page errors. Authenticated admin workflows, representative CMS/match/result data, full keyboard/accessibility review, and live polling remain unchecked.
- Remote deploy script `/srv/platform/scripts/deploy/liga-topskor-staging.sh` remains unavailable and unreviewed; no SSH was attempted.
- Current result: **PASS WITH RISKS** for local stabilization; release decision **NO-GO** until hosted CI, full browser/auth/live-polling evidence, and remote script review are complete.
