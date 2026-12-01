# TASK 21 — LTS Final Audit & Release Readiness

**Audit date:** 2026-10-29  
**Scope:** source and local disposable validation only; no production access, deployment, commit, or push.  
**Decision:** **NO-GO**

**Current worktree addendum:** Task 21-R3 (2026-10-29) restored the full suite and scoped LTS PHPStan to green and completed disposable PostgreSQL concurrency checks. The release decision remains **NO-GO** because the full authenticated/browser regression matrix, an executed GitHub Actions run, and review of the remote deployment script are still outstanding. See the dated R3 addendum below; earlier sections retain historical results.

## Executive Result

The release container builds with the locked dependencies, Laravel production optimization succeeds, the container reports PHP 8.3.36, and its `/up` endpoint returns HTTP 200. A fresh migration chain also succeeded against the explicitly created disposable PostgreSQL database `liga_top_skor_release_test`; focused LTS/public tests pass after correcting a PostgreSQL-invalid penalty fixture.

Release is **NO-GO** because the final SQLite suite ended with 45 failures, 3 skipped, and 1,187 passed. Static analysis reports more than 1,000 app-wide errors, including 122 in focused LTS UI/service files. Browser/responsive verification was not performed, and staging deployment calls a remote script not present in this repository. The release gate is not met.

The paragraph above records the original Task 21 audit result. The dated R/R2/R3 sections below supersede it for later worktree evidence.

## Scope Audited

Reviewed Task 01–20 implementation/architecture reports and inspected the current Laravel source, migrations, routes, panel providers, services, tests, composer/npm lock state, Dockerfile, Compose config, and staging workflow. Coverage includes panel/auth realm separation, LTS RBAC, football/result/standings/statistics/finance/notification/transfer services, public CMS/competition routes, private player document access, PostgreSQL schema and focused runtime behavior, dependency advisories, frontend build, Docker production image, and release automation.

The codebase-memory index was stale (indexed 2026-10-26) and did not cover much of the untracked Task 08–20 source. Structural conclusions were therefore verified against source directly.

The host CLI used for tests is PHP 8.4.23 while `composer.json` requires `~8.3.36`; `composer check-platform-reqs` therefore fails the PHP version requirement on the host. The Docker image uses the pinned PHP 8.3.36 runtime and passed build/runtime smoke. Host test results must be repeated in the target PHP runtime before release.

## Skills Used

`using-superpowers`, `codebase-memory`, `reverse-engineer-anything` (source repository inspection), `laravel-specialist`, `laravel-filament`, `postgres-best-practices`, `security-and-hardening`, `requesting-code-review` (self-review; no reviewer agent was available under the active delegation restriction), `playwright-cli`, `web-design-guidelines`, `ui-ux-pro-max`, `docker-build-strategies`, `docker-compose-patterns`, `systematic-debugging`, `test-driven-development`, and `verification-before-completion`.

## Architecture Audit

Source retains three separate application realms: `/platform` uses `PlatformUser` and the platform guard; `/lts` uses `LtsUser` and the LTS guard; `/app` serves tenant/SSB operations and the tenant `User`. Panel providers and authentication configuration keep the realm boundaries separate. Focused `LtsPanelSeparationTest` and `LtsAuthorizationTest` passed. Same-email cross-realm non-sharing is covered by the auth separation tests; no shared-identity fallback was found in the inspected guards/providers.

## Auth Realm Separation

**PASS (focused source/tests).** LTS panel/provider is distinct from Platform and tenant providers. LTS routes/resources are registered under the LTS panel. Authentication separation tests passed in the focused set. Full browser login flows were not exercised.

## RBAC Audit

**PASS (focused source/tests).** LTS permissions are checked via LTS permission catalog/policies and resource access, with focused authorization coverage passing. No Platform or Tenant role/permission system was intentionally changed in Task 21.

## Domain Source-of-Truth Audit

Inspected service and model boundaries for canonical competition results, standings/statistics projections, match event snapshots, finance records, player-club membership, and transfer lifecycle. Focused suites for MatchResult, standings, statistics, finance, friendly matches, and transfers passed on SQLite; PostgreSQL focused coverage passed except for one invalid penalty test fixture, which was corrected and then passed independently. Concurrency/race stress was **NOT PERFORMED**; it cannot be inferred from sequential tests.

## Legacy Separation

The three panel/guard separation is retained. Legacy TenantLocation and SSB/Platform flows were not migrated or rewritten. The existing broad suite contains known cross-surface expectations that are stale or fail under the current implementation; they must be triaged independently before claiming full regression readiness.

## Privacy Audit

Focused public CMS/competition and player-document security tests passed. Source review confirms player document downloads are routed through an authenticated LTS controller/service rather than a public static route. Public read services expose curated competition/match/club views. A comprehensive adversarial IDOR/XSS/upload penetration test was **NOT PERFORMED**.

## CMS Security

Publication workflow and public CMS publication rules tests passed. Rich-content sanitizer and upload behavior received source-level review only; a full payload corpus/browser verification was **NOT PERFORMED**.

## Player Document Security

`LtsPlayerDocumentSecurityTest` passed in the focused suite. Private storage/download path is covered at the application test level. Production storage ACL and web-server deny rules were not exercised against a deployed host.

## Public Route Audit

Public CMS, competition, match, and club controllers/read services are separated by domain. Focused public CMS and public competition tests passed. Route/browser smoke for real public content was **NOT PERFORMED** because the local Herd database is not the isolated audit database and no browser session was safely provisioned against the disposable database.

## PostgreSQL Fresh Migration

**PASS.** `php artisan migrate:fresh --force --no-interaction` ran with explicit `DB_CONNECTION=pgsql` against only the newly created disposable `liga_top_skor_release_test` database. It completed the repository migration chain successfully. Catalog inspection after migration recorded 139 migration rows and 130 public tables. No destructive command targeted an existing application or production database.

One accidental `php artisan migrate:status` inspection used the local default `.env` database before the audit environment was fully pinned. It was read-only and did not execute migrations or write data. All subsequent DB commands explicitly targeted the disposable release-test DB or SQLite memory. No default DB data was changed.

## PostgreSQL Constraints

PostgreSQL enforced the match penalty score check that SQLite does not enforce. The first focused PostgreSQL run exposed that the `MatchLiveSnapshotTest` fixture had a 3–1 base score with a 5–4 penalty score. The fixture was corrected to a 1–1 base score (penalties remain 5–4), matching the domain rule and existing factory convention. The isolated PostgreSQL snapshot suite then passed 9 tests / 63 assertions. Other focused PostgreSQL tests passed in the earlier run.

## PostgreSQL Behavior Tests

**PASS after targeted correction.** Focused behavior run: 145 tests passed; the sole failure was the invalid penalty fixture described above. After correction, the isolated PostgreSQL snapshot tests passed 9/9. SQLite-focused suite passed 146 tests / 640 assertions before the final full-suite rerun. No claim is made that SQLite proves PostgreSQL compatibility.

## Concurrency Verification

**NOT PERFORMED.** No parallel transaction/load test was run for player transfers, payments, roster/group assignment, or projections. Release owners should add or run PostgreSQL concurrency tests before accepting workloads where simultaneous writes can occur.

## Full Test Suite

The final post-fix full run reported **45 failed, 3 skipped, 1,187 passed (7,356 assertions), 1,294.27 seconds**. Failures span BTN Snap/VA fixtures, marketing expectations, SSB dashboard/notification markup, calendar tenant isolation expectations, employee/student exports and imports, canonical web route/API expectations, phone normalization, student phase/account naming, and team listing. Task 17 had already recorded stale marketing and SSB notification assertions. These remain unexplained as a complete set and block release. The run used host PHP 8.4.23 rather than the required PHP 8.3.36 runtime, so it is not a final target-runtime suite pass.

## Known Legacy Test Reconciliation

The suite configuration referenced `tests/Filament`, which does not exist. Removed that empty suite entry from `phpunit.xml`; panel coverage remains in `tests/Feature`. This fixed test discovery so the suite could run. Existing unrelated test failures were not broadly rewritten.

## PHPStan

**FAIL / existing debt.** App-wide `vendor/bin/phpstan analyse --no-progress --memory-limit=1G` reports over 1,000 errors. Focused `app/Filament/Lts` reports 55 errors and selected LTS service files report 67 errors, including component namespace/return types, model/collection narrowing, generic annotations, and Filament deprecation/API findings. No broad cleanup was attempted in this release audit.

## Pint

**PASS (changed PHP file only).** `vendor/bin/pint tests/Feature/MatchLiveSnapshotTest.php --format agent` passed. Whole-worktree Pint was not run because the existing worktree contains extensive unrelated Task 01–20 PHP changes.

## Frontend Build

**PASS.** `npm run build` passed with Vite 8.3.5. Docker's frontend stage also built production assets. `npm audit` still reports four high advisories in the Firebase → Firestore → `@grpc/grpc-js` dependency branch. The application imports Firebase app/messaging only; Firestore/gRPC were not present in the inspected messaging bundle. This supports a non-reachability assessment for the current shipped frontend bundle, not removal of the dependency-tree advisory.

## Laravel Production Optimization

**PASS in production image.** `php artisan optimize --no-interaction` succeeded in an ephemeral container with production environment and a dummy app key. Config, events, routes, views, Blade icons, Filament metadata, and settings caches completed.

## Docker Build

**PASS.** `docker build -t liga-top-skor:task21-audit-final-20261029 .` completed with the final lockfiles. The image runtime reports PHP **8.3.36**. Build includes Composer no-dev install, optimized autoload, Vite build, package discovery, Filament assets, and storage symlink creation.

The Dockerfile's `php artisan storage:link || true` previously could mask failures in the preceding `&&` build chain due shell operator precedence. Replaced it with `php artisan storage:link --force`; the image build passed after this correction.

## Container Runtime Smoke

**PASS (health endpoint only).** The disposable image started and `GET /up` returned HTTP 200. No authenticated pages or DB-backed route was called.

## CI/CD Audit

`.github/workflows/deploy-staging.yml` builds and pushes an immutable image, checks revision/PHP version, then invokes `/srv/platform/scripts/deploy/liga-topskor-staging.sh` on the remote host. That deployment script is not in this repository, so its migration, backup, rollback, and destructive-command behavior could not be audited. The workflow does not run the full test suite as a required build gate. **Staging release remains blocked until the remote script is reviewed and CI test gates are added/verified.** No SSH/deployment was run.

## Environment / Secrets Audit

`.env` is ignored and excluded from the Docker build context; only `.env.example` is tracked. Targeted secret-pattern review did not expose secret values. Runtime configuration must still be checked in the actual deployment environment. No credentials are included in this report.

## Composer Security Audit

Targeted Composer updates were made within existing constraints; no new direct package was intentionally added by Task 21. Updated locked packages include:

| Package | Before | After |
|---|---:|---:|
| `league/commonmark` | 2.10.0 | 2.10.4 |
| `livewire/livewire` | 4.4.3 | 4.4.8 |
| `phpoffice/phpspreadsheet` | 5.9.0 | 5.10.0 |
| `symfony/http-foundation` | 7.4.18 | 7.4.22 |
| `symfony/mime` | 7.4.18 | 7.4.22 |

Compatible transitive packages also moved. These address the high advisories found in the initial audit for CommonMark, PhpSpreadsheet, HttpFoundation and Livewire, plus a medium Symfony Mime advisory. No broad `composer update` was run. `composer validate --no-check-publish --no-interaction` passed with existing exact-version constraint warnings. Final `composer audit --locked` reports one medium Filament MFA management reauthentication advisory (CVE-2026-104181, GHSA-7m6h-rg42-m449; affected through 5.8.2). The inspected application does not enable Filament MFA. This is recorded as a residual advisory, not silently suppressed.

Composer audit's live Packagist refresh timed out once; its local advisory cache returned the final single medium advisory. Re-run the audit from a network with a fresh advisory database before release.

## Frontend Dependency Audit

`npm audit` reports four high findings under the Firebase server-side gRPC dependency chain. Vite/Tailwind-related locked packages were updated within existing ranges (`vite` 8.0.16→8.3.5, `@tailwindcss/vite` and `tailwindcss` 4.3.0→4.3.3, `laravel-vite-plugin` 3.1.0→3.2.0), addressing the dev-tool findings; no direct dependency declarations changed. `npm ls --depth=0` and production build passed. Do not use the audit tool's suggested Firebase downgrade without a separate compatibility change review.

## Security Advisory Decisions

- Composer high advisories: patched through targeted compatible lock updates and regression-tested.
- Filament MFA medium advisory: MFA app-management feature is not enabled in inspected source; keep version stable to avoid an unreviewed Filament minor migration. Reassess on next supported Filament patch and rerun audit.
- NPM Firebase/gRPC high findings: current app bundle imports app/messaging, not Firestore; bundled artifact inspection found no gRPC code. Keep as a tracked dependency risk and verify with SBOM/reachability tooling before production acceptance.

## Public Browser Verification

**NOT PERFORMED.** No public content route was exercised in a browser against the disposable PostgreSQL fixture.

## LTS Admin Browser Verification

**NOT PERFORMED.** No authenticated admin browser session was provisioned against the disposable database.

## Responsive Review

**NOT PERFORMED.** 375 px, 768 px, and 1440 px browser viewport review remains outstanding.

## Accessibility Review

Source-level UI review only; no keyboard/screen-reader or automated accessibility browser run. **NOT PERFORMED as a release verification.**

## Performance Review

No production-sized query benchmark, N+1 profiling, or live polling load test was run. **NOT PERFORMED.** The Vite build completed; this is not a performance acceptance test.

## End-to-End Football Workflow

Focused tests cover the main service workflows across entry/roster/group/match/result/standings/statistics. Public competition flow and panel boundaries passed focused tests. No single browser-driven end-to-end tournament lifecycle was executed. Full release-level E2E status: **NOT PERFORMED**.

## Finance / Notification Verification

Focused finance and notification behavior tests passed on SQLite and PostgreSQL in the selected suite. Concurrency and production notification delivery were not verified. Full end-to-end result: **PARTIAL**.

## Friendly / Transfer Verification

Focused friendly workflow and player transfer tests passed. Concurrent transfer conflict behavior and end-to-end UI flow were not stress/browser tested. Full release-level status: **PARTIAL**.

## Deployment Readiness

Image build, optimization, and `/up` health smoke pass. Deployment readiness is **BLOCKED** by full-suite failures pending reconciliation, static-analysis debt, unreviewed remote deploy script, dependency advisories requiring owner acceptance, and missing browser/responsive checks. No production access/deployment occurred.

## Release Blockers

1. Reconcile the 45 full-suite failures and obtain a clean core regression gate in the target PHP 8.3.36 runtime.
2. Review the remote staging deployment script for backup/migration/rollback safety.
3. Run browser smoke for public pages and authenticated `/lts` flows at desktop/tablet/mobile widths.
4. Resolve or formally disposition LTS static analysis errors before treating static quality as accepted.
5. Refresh Composer/npm advisory status from a working network and document ownership/acceptance for residual findings.

## Accepted Risks

No release-blocking risk is accepted in order to change the decision. For follow-up tracking only: the non-enabled Filament MFA medium advisory and currently non-bundled Firebase/gRPC chain remain documented; neither is treated as proof of no exposure.

## Changes Made During Task 21

- `phpunit.xml`: removed the empty suite entry for nonexistent `tests/Filament`.
- `Dockerfile`: removed failure-masking `|| true` and made storage symlink creation explicit with `--force`.
- `tests/Feature/MatchLiveSnapshotTest.php`: made penalty fixture consistent with PostgreSQL result constraint (1–1 base score, 5–4 shootout).
- `composer.lock`: targeted compatible updates listed above; no direct Composer dependency declaration added by this task.
- `package-lock.json`: targeted compatible Vite/Tailwind build dependency refresh; `package.json` unchanged by Task 21.
- This report and the release checklist.

## Release Checklist

See [`docs/releases/LTS-RELEASE-CHECKLIST.md`](../releases/LTS-RELEASE-CHECKLIST.md).

## Final Recommendation

**NO-GO.** Container and PostgreSQL focused gates are useful evidence, but they do not override unresolved full-suite failures, static analysis debt, missing browser verification, and the unreviewed remote deployment script. Do not deploy until release blockers are closed and this report is refreshed with the resulting evidence.

## Remediation Round (2026-10-29)

Task 21-R preserves the original audit above as the baseline and records the new evidence here. No production or staging deployment, SSH session, image push, commit, or push was performed.

### Full Suite on PHP 8.3.36

The exact Herd PHP CLI used was PHP **8.3.36**. The first target-runtime full run reported **43 failed, 3 skipped, 1,189 passed (7,370 assertions)**. After triage and focused corrections, the final full run passed: **3 skipped, 1,232 passed (7,644 assertions), 533.82 seconds, exit 0**. The three skips are PostgreSQL-only CHECK-constraint tests in `LtsPlayerStatisticsTest` (two) and `PhoneRegistryTest` (one); each explicitly skips when the connection is not PostgreSQL. Tests use SQLite in-memory with `APP_ENV=testing`; this is not PostgreSQL proof.

### Failure Reconciliation

The 43 first-run failures were grouped by shared causes. Original failures reconciled during this round include:

| Root cause | Classification | Disposition |
|---|---|---|
| BTN lifecycle test fixtures omitted immutable deployment/provider snapshots | `TEST ENVIRONMENT DEFECT` | Fixtures now construct valid snapshots; lifecycle suite passes. |
| Calendar test harness expected exceptions to escape Livewire; resource allowed cross-tenant record resolution | `ACTUAL PRODUCTION DEFECT` | Record access and event resolution now use the tenant/team-scoped query; tests assert 404 and access denial. |
| Public marketing, sidebar, tenant profile, and PWA tests asserted removed branding, routes, or unnormalized phone values | `STALE TEST` | Expectations now follow current canonical copy, routes, and phone normalization. |
| Student export tests read column zero (student code) as the name | `STALE TEST` | Tests read the name column at index one; exported sheet structure is unchanged. |
| AgeClass form closure imported an unresolved `Get` class | `ACTUAL PRODUCTION DEFECT` | Correct Filament schema utility import added; focused workflow test passes. |
| Coach profile test expected team and age-class identifiers omitted by the current privacy-minimized DTO | `STALE TEST` | Test asserts names and confirms identifiers remain absent. |
| Attendance export assertions used the wrong sheet columns/status representation | `STALE TEST` | Assertions now address the documented status and session-status columns. |
| Employee/import fixtures reused a phone already present in the seeded identity registry | `TEST ENVIRONMENT DEFECT` | Import fixture uses a unique phone value. |
| Notification test asserted the former `markAll()` markup and obsolete CSS selectors | `STALE TEST` | It now checks the confirmation action in the current header and current layout selectors. |
| Injury copy and generated usernames had moved to canonical spelling/underscore format | `STALE TEST` | Assertions follow `cidera` and underscore usernames. |
| Legacy tournament resources are explicitly not discovered; their database module is retired | `NON-APPLICABLE / DEAD TEST` | Route smoke expects 404 for the disabled pages. |
| Training-session fixture used a random academic period that did not include its chosen date | `TEST ENVIRONMENT DEFECT` | Period dates are pinned around the tested sessions. |
| Player report/employee import fixtures collided with registered phone values or expected pre-normalized values | `TEST ENVIRONMENT DEFECT` / `STALE TEST` | Fixtures use unique identities and assert canonical E.164 output. |
| The old Injury Referral resource remained discoverable after a migration removed its table | `ACTUAL PRODUCTION DEFECT` | Resource discovery is disabled; its obsolete direct route returns 404 rather than querying a dropped table. |

Other marketing, sidebar, account, BTN, region, and football paths were corrected in focused suites. No assertion was changed to restore obsolete product behavior.

### LTS PHPStan

**PASS** for `app/Filament/Lts`, the selected LTS services, and `WilayahAdministrativeRegionProvider` with no ignores or baseline additions. The exact command covered the LTS resource tree plus the zone, notification, user-management, authorization, address validation, and administrative provider services. App-wide legacy PHPStan debt remains outside this focused release scope and is not represented as clean.

### PostgreSQL

The explicitly named disposable database remains `liga_top_skor_release_test`; the separate `ssb` database/container was not used. Read-only catalog inspection confirmed **139 migration rows for 139 repository migrations** on PostgreSQL 16. The original fresh migration and PostgreSQL domain evidence remain in the audit above; no schema migration was added in this remediation round.

### Concurrency Verification

**NOT PERFORMED.** No independent PostgreSQL process/service race test was completed for 600,000 Rupiah invoice overpayment or simultaneous pending player transfers. Existing transaction/row-lock source and sequential tests do not replace this evidence.

### CI Gate

`.github/workflows/deploy-staging.yml` now has a PHP 8.3.36/PostgreSQL 16 test job with locked Composer installation, the applicable test suite, and the LTS PHPStan scope. The image build depends on that job; deployment remains downstream of the build. Test DB values are disposable service values, not application/production secrets. The workflow source was reviewed, but no GitHub Actions run was triggered or observed, so the CI execution result remains unverified.

### Remote Deployment Script Review

**BLOCKED.** `/srv/platform/scripts/deploy/liga-topskor-staging.sh` is not present or mounted in this environment. No SSH was attempted. Supply that exact script for review before release; its migration, backup, rollback, and destructive-command behavior cannot be inferred from the caller workflow.

### Composer Security

The targeted Composer update moved the Filament stack to **5.8.4**. `composer show filament/filament` confirmed the installed version and `composer audit --locked --no-interaction` returned **No security vulnerability advisories found** on the remediation run. This replaces the previous medium Filament MFA advisory disposition; the app does not enable Filament MFA.

### Frontend Dependency Security

`npm audit` still reports **four High findings** through the Firebase → Firestore → `@grpc/grpc-js` tree. The application source imports Firebase app/messaging and contains no Firestore API use. The `@grpc/grpc-js` server code is not present in the inspected production browser bundle, and the release runtime image has no `node_modules`; the dependency tree exists in the build stage. Current evidence classifies the reported server-side gRPC paths as not reachable from the shipped browser feature/runtime. Owner: application dependency maintainer; mitigation: do not add Firestore use without a targeted dependency review and refresh the audit after Firebase publishes a safe compatible dependency path. This is tracked, not suppressed.

### Browser, Responsive, and Accessibility Verification

**NOT PERFORMED.** No Playwright CLI/package or disposable authenticated browser session was available. Public-content, LTS authenticated workflows, 375/768/1440 viewport behavior, keyboard flow, dialog focus, and live-polling transitions remain release blockers. No test data was written to the local `.env` database.

### Frontend Build and Docker Runtime

`npm run build` passed after lockfile updates. The release image was rebuilt locally as `liga-top-skor:task21r-final-20261029`; its runtime reports PHP **8.3.36**. `php artisan optimize --no-interaction` completed all framework/Filament caches in an ephemeral production-configured container, and `GET /up` returned **HTTP 200**. The runtime image contains no Node dependency directory. No image was pushed.

### Security / Privacy Corrections

The calendar event-click path now re-resolves events through the selected tenant/team query and the resource denies cross-tenant record access. Coach profile expectations now preserve the current privacy-minimized identifier-free DTO. The stale injury-referral route is no longer registered against a dropped table. Focused tests passed for these areas.

### Final Gate Status

Task 21-R remains **NO-GO**. The PHP 8.3.36 full suite and local image runtime gates pass, but hard release blockers remain: PostgreSQL finance/transfer concurrency evidence; public and authenticated LTS browser coverage including responsive/accessibility checks; an observed successful CI workflow run; and review of `/srv/platform/scripts/deploy/liga-topskor-staging.sh`. The npm advisory is recorded as non-reachable for the shipped runtime based on bundle/runtime inspection; it remains an owned dependency risk.

## Final Gate Closure — Task 21-R2 (2026-10-29)

Task 21-R2 is a fresh verification pass against the current worktree. It does not replace the historical Task 21 / 21-R results above. No application source was changed during this pass. The current worktree contains changes from later local work, including PHP and view changes after the prior 1,232-pass baseline; the current test results supersede that baseline for release readiness.

| Gate | Previous status | Action and current evidence | New status |
|---|---|---|---|
| PostgreSQL finance concurrency | Not performed | PostgreSQL 16.13 `liga_top_skor_release_test` is the disposable target and has 140/140 migration records applied. No independent-process payment race was successfully executed; row-lock source and sequential tests are not concurrency evidence. | **UNVERIFIED** |
| PostgreSQL pending transfer / approval concurrency | Not performed | No independent-process duplicate-pending or competing-approval race completed. Membership/transfer outcomes therefore remain unverified under concurrent writes. | **UNVERIFIED** |
| Public and authenticated browser flows | Not performed | A limited GET-only public index smoke was run in Chromium 155 at 375×812: `/`, `/news`, `/competitions`, `/matches`, `/clubs` returned HTTP 200 and browser navigation completed; no uncaught page-error event was observed. It used the existing local Herd database without writes, not representative disposable fixtures. Detail pages, privacy payload review, LTS login/auth realm boundaries, other required viewports, overflow, keyboard/accessibility, and full public flows were not exercised. | **BLOCKED** |
| Live polling | Not performed | No controlled LIVE → AWAITING_RESULT → COMPLETED browser state transition was run. | **BLOCKED** |
| CI execution | Workflow source contained a test gate; successful run unobserved | `gh` is unavailable, the workflow file has local uncommitted changes, and its staging path proceeds from tests to image push and remote deployment without a safe test-only dispatch. No run was triggered. | **BLOCKED** |
| Remote staging deploy script | Blocked | `/srv/platform/scripts/deploy/liga-topskor-staging.sh` is not in the repository or mounted environment. No SSH configuration/host alias is present; no SSH was attempted. | **BLOCKED** |
| Full suite on target PHP | Previous baseline: 1,232 passed, 3 skipped, 0 failed | `php83 artisan test --compact` used PHP 8.3.36 and reported **1,224 passed, 3 skipped, 8 failed (7,548 assertions)** in 700.79 seconds. Failures include sidebar footer variables and dashboard/notification stylesheet/view expectations in the current worktree. | **FAIL** |
| LTS PHPStan | Previous report recorded PASS for its scoped set | `php83 vendor/bin/phpstan analyse app/Filament/Lts app/Services/CompetitionFinanceService.php app/Services/PlayerTransferService.php app/Services/PlayerClubMembershipService.php --memory-limit=1G --no-progress` reported **38 errors**. App-wide analysis reported 1,000+ errors. | **FAIL** |
| Composer security | 0 advisories | `composer audit --locked --no-interaction`: no security vulnerability advisories found. | **PASS** |
| NPM security | 4 High findings | `npm audit` still reports four High findings under `firebase@12.19.0` → Firestore → `@grpc/grpc-js@1.9.16`. Source imports only Firebase app/messaging; no Firestore import was found. gRPC and Firestore implementation code were not found in the production bundle; the `firebase/firestore` text in the messaging bundle is a Firebase compat registry identifier. The runtime image has neither `node_modules` nor Node. Current browser messaging uses Firebase Messaging APIs. | **NOT RUNTIME-REACHABLE (ACCEPTED RISK)** |
| Frontend build | Pass | Fresh `npm run build` with Vite 8.3.5 completed successfully. | **PASS** |
| Docker / runtime | Pass | Fresh local image `liga-top-skor:task21r2-final-20261029`, image ID `sha256:f606bdaa9592a1aacac723e005465549e1da96b38294e5623d3f1afb9251f75e`; runtime reports PHP 8.3.36. `php artisan optimize --no-interaction` passed in an ephemeral production-configured container; `GET /up` returned HTTP 200. Image was not pushed. | **PASS** |
| PostgreSQL migrations | 139/139 at prior audit | PostgreSQL 16.13 disposable database now has **140 source migrations / 140 applied**, including the additive Platform remember-token migration. The local `lts_db` was not used for race tests or browser fixture writes during this pass. | **PASS (MIGRATION STATE ONLY)** |

### Final release decision

**NO-GO.** The four required gates remain open: PostgreSQL races are unverified, browser coverage is blocked, successful CI execution is unobserved, and the remote deployment script is unavailable for review. The target-PHP full suite and required scoped PHPStan run also fail in the current worktree. Do not deploy, push an image, commit, or start Task 22. Operator evidence still required: a deterministic PostgreSQL race run; representative disposable browser flows at 375×812, 768×1024, and 1440×900 including live polling and privacy checks; a successful non-deploying CI test run; and the actual remote script contents for review.

### Task 21-R3 Current Worktree Stabilization (2026-10-29)

#### Result

**PASS WITH RISKS.** The full PHP 8.3.36 suite and required scoped LTS PHPStan are green. PostgreSQL 16.13 migration state and the requested finance/transfer concurrency invariants were checked on the disposable `liga_top_skor_release_test` database. The release decision remains **NO-GO** until the outstanding browser, hosted-CI, and remote-deploy-script gates are closed. No deployment, SSH, image push, commit, or push occurred.

#### Worktree test and analysis reconciliation

- `php83 artisan test --compact`: **1,232 passed, 3 skipped, 0 failed (7,644 assertions)**; 1,303.92 seconds. The three skips are PostgreSQL-only CHECK constraint tests under the SQLite test connection. The slower duration than the earlier 533.82-second baseline is recorded as a runtime risk, not a failure.
- Focused regression run: **49 passed, 348 assertions**, covering sidebar mascot rendering, dashboard/notification view contracts, LTS football foundation, and player transfer behavior.
- The previously documented sidebar/footer and dashboard/notification failures were stale test expectations: the view fixture omitted `displayName`/`identifier`, selectors referenced the old SSB-only CSS scope, and notification tests referenced a moved view. Tests were updated to match the current shared panel chrome and view location; application views/CSS were not changed for these fixes.
- The R2 full-run log was not retained, so the exact identity of all eight historical failed cases cannot be reconstructed from evidence. Current full suite is green; this report does not claim a one-to-one historical failure mapping.
- The scoped command including LTS Filament, finance, transfer, and membership services now reports **[OK] No errors**. Larastan union inference from `findOrFail()` was narrowed with `whereKey()->firstOrFail()`; immutable date assignments now parse to `CarbonImmutable` to match the model casts.

#### PostgreSQL and migration evidence

- PostgreSQL **16.13** disposable database: **140 source migrations / 140 applied**.
- Finance race: two separate PostgreSQL backend PIDs attempted simultaneous Rp400,000 payments against a Rp600,000 invoice. One succeeded and one was rejected for exceeding the remaining balance. Final invoice/payment totals were Rp600,000/Rp400,000 with one payment.
- Transfer-request race: two separate backend PIDs attempted pending transfer requests for the same player. One succeeded and one was rejected; one pending request remained.
- Transfer-approval race: two separate backend PIDs attempted to decide the same pending request. One succeeded and one was rejected; one approved transfer remained, with one active membership and no overlapping active membership pair.
- PostgreSQL catalog inspection confirmed the unique partial index `player_transfers_one_pending_per_player` on `player_id` with predicate `status = 'pending'`. Service races verified the service-level invariants; they did not deliberately bypass the service to force an index violation.
- Browser fixtures were added only to `liga_top_skor_release_test`; the Herd/local application database was not used.

#### Safe test-only CI

- Added `.github/workflows/test-only.yml`, callable from PRs, manual dispatch, or as a reusable workflow. It uses read-only repository permission, PHP 8.3.36, PostgreSQL 16.13, locked Composer installation, the test suite, and scoped PHPStan. It contains no image publishing, SSH, or deployment step.
- `.github/workflows/deploy-staging.yml` now calls that reusable test job before its existing downstream build/deploy jobs.
- YAML parsing succeeded locally. No `gh` or `actionlint` executable was available and no hosted GitHub Actions run was observed; the workflow still requires a real hosted run for execution evidence.

#### Dependency, build, and image checks

- `composer audit --locked --no-interaction`: **0 advisories**.
- `npm audit`: the previously recorded **4 High** advisories remain under Firebase/Firestore/gRPC. Firebase Messaging is imported by `resources/js/filament-firebase-messaging.js`; no application Firestore API use was found. The inspected production bundle does not contain `@grpc/grpc-js` implementation code, and the runtime image has no `node_modules` or Node runtime. Keep this tracked as an accepted dependency-tree risk; do not treat it as fixed.
- `npm run build`: passed (Vite 8.3.5). No frontend source was changed for this task.
- Fresh local Docker build `liga-top-skor:task21r3-final-20261029`: passed; image digest `sha256:b9afa6db8ca736f130772d9978adb6deffdf0e0e51749450cd4acfd599f124e5`. Runtime PHP 8.3.36; optimize completed; `/up` returned HTTP 200. Image not pushed.

#### Browser smoke and remaining gate

- Isolated browser container connected only to disposable PostgreSQL test data, with `APP_ENV=testing` and HTTP asset URLs. `/`, `/news`, `/competitions`, `/matches`, `/clubs`, `/app/login`, `/lts/login`, and `/lts` returned HTTP 200 after a disposable Tenant fixture was added. The initial `/app/login` 404 was caused by the intentionally empty Tenant table in the test database; the route itself is registered and responds 200 with the fixture.
- Chromium smoke covered `/` at 375×812, 768×1024, and 1440×900; `/news` at 375×812; `/competitions` at 768×1024; and `/lts/login` at 375×812. The final 375×812 home capture had no console or page errors. LTS login rendered labeled email/password fields and a submit action.
- This is a limited page/render smoke only. It did not authenticate into tenant/LTS/platform dashboards, seed representative CMS/competition/match/result data, exercise keyboard/dialog flows, verify live polling, or validate every public route and responsive table state. Those remain open release gates.
- `/srv/platform/scripts/deploy/liga-topskor-staging.sh` remains unavailable; no SSH was attempted. Its migration/backup/rollback behavior still needs operator review.

#### Final R3 decision

**PASS WITH RISKS / RELEASE NO-GO.** Stabilization evidence is green for the full suite, focused LTS PHPStan, PostgreSQL migrations/concurrency, Composer, frontend build, and local image health. Do not deploy or start Task 22 until the hosted test-only workflow has run successfully, the representative authenticated/browser and live-polling matrix is complete, and the actual remote deploy script has been reviewed.
