# TASK 01 — Existing LTS System Audit

**Audit date:** 2026-10-26 (Asia/Bangkok)  
**Scope:** Read-only audit of `C:\Users\USER\Documents\Jubleseland\liga-top-skor`.  
**Result:** PASS WITH RISKS. The checked-out source is a Laravel/Filament football academy management app, with a limited academy tournament submodule and an LTS-themed public marketing site. It is not a complete LTS competition operations system.

## Audit method and limitations

Inspected source, migrations, route declarations, models, Filament resources, configuration, package inventory, views, tests, deployment files, and Git state. Direct repository evidence takes precedence over the codebase-memory index and documentation. The index snapshot predates this audit and excludes migrations; it is not used to assert implementation.

`php artisan route:list --except-vendor` and `php artisan migrate:status` did not return within 10 seconds; both were interrupted. Runtime-expanded routes, live schema, applied migrations, and production data state are **UNKNOWN**. No `.env` secret values were read. Tests were not run. The folder and pre-existing LTS docs indicate LTS, but `README.md`, models, migrations, API, and admin resources describe SIMS-SSB; source is the implementation authority for this audit.

## A. Executive Summary

The app is a Laravel 13 monolith on PHP 8.3.36, with Filament v5 tenant and platform panels, Blade/Livewire/Alpine, PostgreSQL, Sanctum APIs, and custom tenant-scoped RBAC. Implemented academy operations include students, squads, personnel, training, attendance, leaves, tuition finance, announcements, marketplace, and payment/BTN lifecycle operations. Tournament, tournament team, roster, and scalar match-score CRUD also exist.

Strong areas include tenant-scoped CRUD, student documents and registration review, squad membership/promotion, training/attendance, finance/payment flows, authorization, and feature tests for these domains. Evidence is in `app/Actions`, `Services`, `Models`, `Policies`, `Filament/App/Resources`, `routes/api/pwa`, migrations, and `tests/Feature`.

The main risk is a product/model mismatch. Current master records are academy `Tenant`, `Squad`, and tenant-local `Student`. There is no verified LTS club registry, cross-club player identity, competition registration flow, competition groups/brackets, event-based match model, derived standings/scorers/discipline, or public sports API. Public LTS news and academy profile pages are largely static PHP data.

`Squad` and `TournamentTeam` are potentially overlapping but distinct: the tournament team has its own name and optional squad link, and training sessions can target either. Do not merge them based on names alone.

## B. Technology Stack

| Component | Verified evidence |
|---|---|
| Backend | Laravel `13.30.1` installed; `composer.json` requires `^13.0` |
| PHP | `~8.3.36` in Composer and PHP `8.3.36` Docker image; not PHP 8.4 |
| Database | `.env.example` selects `pgsql`; `docker-compose.yml` declares PostgreSQL 16. Live connection unknown |
| Admin | Filament `5.7.8`; `/platform` panel and `/app` panel in `app/Providers/Filament/*PanelProvider.php` |
| Frontend | Blade, Livewire/Alpine, Tailwind 4, Vite 8; no separate SPA found in this checkout |
| API/Auth | Laravel routes and Sanctum `4.3.3` |
| Authorization | Custom Role/Permission tables, models, middleware, policies and `UserRole`; no Spatie permission package in direct dependencies |
| Queue/cache/session | `.env.example`: database queue, file cache and session; config fallbacks are sync/file |
| Storage/push | Local filesystem default; S3 Flysystem adapter used in selected flows; Firebase Admin SDK `8.5.0`, push tokens and messaging service-worker route |
| Deployment | Docker Apache image, Node 22 build stage, GitHub `deploy-staging.yml`; Octane `2.19.1` dependency |

Installed direct package versions were read with `composer show --direct`; JS requirements are in `package.json` and `package-lock.json`.

## C. Repository Architecture

- `app/Models`, `Policies`, `Enums`, `Events`, `Listeners`, `Jobs`, `Notifications`, `Observers`: domain records and framework integration.
- `app/Actions`, `Services`, `Repositories`, `Queries`, `DTOs`, `Contracts`, `Support`: business operations/support; Filament resources also contain domain-specific behavior.
- `app/Filament/App`: academy operations. `app/Filament/Platform`: platform users, tenants, deployment/payment control pages.
- `app/Http/Controllers/Api/V1` and `routes/api*`: PWA/mobile API. `app/Http/Controllers` and `routes/web.php`: public web, exports, notifications and files.
- `resources/views`, `resources/js`, `resources/css`: public Blade pages/components, Filament overrides, and Vite assets.
- `database/migrations`, factories, seeders; `tests/Feature`, `Unit`, `Integration`.
- `README.md` and existing documentation describe SIMS-SSB. This audit did not treat documentation as proof of working features.

## D. Database Inventory

Live/applied schema is **UNKNOWN**. Below is the migration-defined table inventory. Most current domain tables use UUID identifiers; inspect each definition before migration work.

| Area | Migration-defined tables |
|---|---|
| Platform/tenant | `platform_users`, `tenants`, `tenant_settings`, `attendance_settings`, `home_banners`, `tenant_locations`, `platform_settings`, `deployment_mode_changes` |
| Identity/access | `users`, `roles`, `permissions`, `user_roles`, `role_permissions`, `personal_access_tokens`, `password_resets`, `passkeys` |
| Academy people | `employees`, `coach_profiles`, `students`, `student_guardians`, `student_documents`, `canonical_identities`, `identity_phones`, `tenant_admin_contact_phones` |
| Age groups/training | `age_classes`, `squads`, `student_squad_memberships`, `coach_squad_assignments`, `squad_progression_rules`, `promotion_runs`, `training_periods`, `training_schedule_templates`, `training_sessions`, `calendar_events` |
| Tournament | `tournaments`, `tournament_teams`, `tournament_rosters`, `tournament_matches` |
| Attendance/leave | `student_attendance_entries`, `employee_attendance_entries`, `coach_attendance_entries`, `student_leave_requests`, `employee_leave_requests` |
| Reports/health | `player_reports`, `achievement_types`, `player_achievements`, `health_partners`, `injuries`, `injury_referrals` |
| Academy finance | `bill_types`, `billing_rules`, `student_fee_overrides`, `finance_bills`, `scholarships`, `scholarship_bill_types`, `student_scholarships`, `finance_payment_attempts`, `finance_payments`, `payment_methods` |
| Communications | `announcements`, `announcement_targets`, `notifications`, `user_push_tokens` |
| Marketplace | `marketplace_categories`, `marketplace_products`, `marketplace_product_variants`, `marketplace_product_sizes`, `marketplace_product_variant_sizes`, `marketplace_orders`, `marketplace_order_items`, `marketplace_favorites`, `marketplace_carts`, `marketplace_cart_items`, `marketplace_qris` |
| BTN lifecycle | `tenant_btn_giro_destinations`, `tenant_btn_giro_destination_versions`, `btn_payer_identities`, `btn_va_lifecycle_accounts`, `btn_va_lifecycle_operations`, `btn_credential_ownership_confirmations`, `btn_provider_state_changes`, `btn_payment_events`, `btn_va_inquiries` |
| Framework | `failed_jobs`, `job_batches`, `jobs`; conversion migrations also create replacement tables such as `users_new` and `student_attendance_entries_new` |

### Tournament schema and relationships

Evidence: `database/migrations/2026_08_31_000400_create_tournament_schedule_tables.php` and `app/Models/Tournament*.php`.

- `tournaments`: UUID PK; required tenant, name, date range, string status; optional age class, location, notes; tenant/status/date index and timestamps.
- `tournament_teams`: UUID PK; tenant, tournament, name; optional `squad_id`; tenant/tournament index and timestamps.
- `tournament_rosters`: UUID PK; tenant, team, student, assigning user and assignment timestamp; optional jersey/position/notes; unique `(tournament_team_id, student_id)` and timestamps.
- `tournament_matches`: UUID PK; tenant, tournament, one tournament team, free-text `opponent`, match date; nullable location, `score_for`, `score_against`, `result`, notes; tenant/tournament/date index and timestamps.
- No soft deletes appear in these four definitions. No opponent FK, group/round/bracket, venue, line-up, referee, match event, goal/card/substitution table appears in the inspected migration set.
- Child rows repeat `tenant_id` separately from parent FKs. No composite tenant-consistency constraint is shown in this migration. App validation may exist, but it needs review before tenant imports or reshaping.
- Tournament belongs to tenant and optional age class, and has teams/matches. TournamentTeam belongs to tournament and optional squad, and has rosters/matches. Roster belongs to team/student/assigning user. Match belongs to tournament/team only.

Later migrations remove/normalize columns and replace tables (examples: student `player_number`, employee type, old user identity fields, attendance table rebuild). Preserve history and inspect the applied migration state before any change.

## E. Existing Module Inventory

| Domain/module | Status | Evidence and notes |
|---|---|---|
| Platform users, tenants, settings, deployment | VERIFIED | `PlatformPanelProvider`, `app/Filament/Platform`, models and migrations. These are academy platform concepts, not LTS region/zone management |
| LTS clubs and club officials | NOT FOUND | Model/migration/route/resource searches for club/profile/official synonyms; current primary organization is `Tenant` |
| Academy student/player, guardians and documents | VERIFIED | `Student`, `StudentDocument`, migration, `StudentResource`, registration actions/API |
| LTS player screening/eligibility/ID card | PARTIAL | Academy registration review and documents exist; competition eligibility/screening was not found |
| Player history | PARTIAL | Squad membership history and promotion runs exist; no cross-club career history |
| Player club transfer | NOT FOUND | Transfer/pindah-club search found no player transfer entity, workflow or API; squad/financial uses of “transfer” are not equivalent |
| Tournament | PARTIAL | Tenant tournament with age class/date/status and Filament CRUD; no LTS public/API use found |
| Tournament participants/roster | PARTIAL | TournamentTeam and TournamentRoster records; no separate club registration approval/payment workflow |
| League seasons/categories/groups/brackets | NOT FOUND | Synonym search in models, migrations, routes and resources found no format engine |
| Match/result | PARTIAL | TournamentMatch stores one team, free-text opponent and nullable scores/result; no explicit match state/result workflow found |
| Match events/lineups/referees | NOT FOUND | No event/goal/card/substitution/official model, table, API or resource found |
| Standings/scorer/discipline | NOT FOUND | No calculation or persisted statistic implementation found; no automatic calculation claim |
| Academy finance | VERIFIED | Bills, attempts, payments, scholarships, payment methods, actions/services/API/tests |
| Competition fees | NOT FOUND | Tournament model has no finance relationship or fee workflow found |
| Announcement/banner | VERIFIED | DB models, Filament, API and tests; mostly academy PWA content |
| Public articles | LEGACY / PARTIAL | `app/Support/NewsArticles.php` returns static PHP arrays; controller renders detail, no article CMS model/resource/API found |
| Public LTS site | PARTIAL | Home, academy and article pages exist; tournament display is marketing content, not live competition data |
| Notifications | VERIFIED / PARTIAL | Database notifications, API, push tokens, Firebase package/service worker; provider delivery not runtime checked |
| Friendly/exhibition match operations | NOT FOUND | Search found marketing mentions, no operational match type/workflow/entity |

## F. Admin Dashboard Inventory

Source verifies two Filament panels: `platform` at `/platform`, `ssb` at `/app`. Runtime-expanded routes were unavailable. App resource families include:

- **Identity/tenant:** users, roles, tenant profile/settings; platform tenants/users.
- **Students:** students, age classes, squads, documents, guardians, scholarships, membership history, attendance and leaves.
- **Personnel:** employees, coaches, attendance and leaves.
- **Training:** training periods/sessions, schedules, promotion runs, calendar events; bulk schedule page.
- **Tournament:** tournaments, tournament teams/rosters, tournament matches.
- **Finance:** bill types/rules, bills, payment attempts/payments, scholarships/overrides, payment methods.
- **Reports/health:** player reports/achievements, injuries/referrals, health partners.
- **Content/commerce:** announcements, banners, notifications, marketplace categories/products/orders/QRIS.
- **Platform operations:** BTN provider/merchant records and deployment mode pages.

Declared navigation groups include `Siswa`, `Personel`, `Latihan`, `Turnamen`, `Keuangan`, `Manajemen Konten`, and `Toko Merchandise`. Many resources declare view and CRUD permission keys. No LTS competition operations dashboard/resources are evidenced beyond academy tournament CRUD.

## G. API Inventory

`routes/api.php` loads auth and shared/student/coach/employee route files inside `v1`; normal Laravel API registration supplies `/api`, so declarations correspond to `/api/v1/...` if registered conventionally. Runtime route expansion was not available.

| Family | Source and behavior |
|---|---|
| Auth | `routes/api/auth.php`: login/forgot/reset, logout/me, passkey login/register/list/delete. Sanctum, tenant and API access protect authenticated operations; login/passkey routes are throttled |
| Shared PWA | `routes/api/pwa/shared.php`: academy profile/contacts, banners, push tokens, announcements, marketplace, notifications; Sanctum + tenant + API access |
| Student | `routes/api/pwa/student.php`: student profile/docs, registration, attendance/leave, bill/payment and related operations; feature tests include these contracts |
| Coach | `routes/api/pwa/coach.php`: coach profile/photo/password, sessions, attendance and student attendance; includes `role:pelatih` |
| Employee | `routes/api/pwa/employee.php`: employee profile/attendance/leave functions |
| BTN | `routes/btn.php`: inbound `/snap/v1/transfer-va/inquiry` and `/payment`; dedicated authenticators/services exist |
| LTS public sports API | **NOT FOUND**: no tournament/fixture/result/standing/scorer route found |

`routes/web.php` declares `/`, `/ssb/{slug}`, `/berita/{slug}`, `/news/{slug}`, and authenticated exports, imports, receipts, push-token and notification routes. Both news paths call `showNews`; only `/berita/{slug}` is explicitly named `news.detail`. No LTS frontend API consumer was found. No endpoint-without-consumer conclusion is made beyond source-inspected LTS features.

## H. Public Frontend Inventory

- `/`: `resources/views/landing.blade.php`; marketing sections include hero, academy discovery-style UI, tournament marketing section, and news.
- `/berita/{slug}` and `/news/{slug}`: `news-detail.blade.php`; data comes from static `NewsArticles` PHP arrays.
- `/ssb/{slug}`: `ssb-detail.blade.php`; profiles are hardcoded arrays with a tenant lookup/overlay fallback in `HomeController`.
- Reusable Blade components include banner slider, news/tournament sections, header/footer, hero and motion components.
- No public data-backed LTS competition, fixture, results, table, scorer, discipline, match, club registry, or player registry page/API consumer found.
- Metadata exists in views, but full dynamic sports SEO/social metadata completeness was not established.

## I. Existing Business Flows

**Academy/student:**
```mermaid
flowchart LR
 Tenant --> Student --> Guardian
 Student --> Documents
 Student --> RegistrationReview
 Student --> SquadMembership --> AgeClass
```
Evidence: student/guardian/document/membership models, registration actions and Filament relations.

**Tournament:**
```mermaid
flowchart LR
 Tenant --> Tournament --> TournamentTeam --> Roster[TournamentRoster]
 Squad -. optional .-> TournamentTeam
 Student --> Roster
 Tournament --> TournamentMatch
 TournamentTeam --> TournamentMatch
 TournamentMatch --> OpponentText[opponent text]
 TournamentMatch --> Scores[score_for / score_against / result]
```
Evidence: tournament models, resource files and migration. No group/bracket/registration lifecycle is proven.

**Verification:**
```mermaid
flowchart LR
 Student --> registration_status
 Student --> StudentDocuments
 registration_status --> AdminReview
```
This is academy admission review, not LTS competition eligibility.

**Result/statistics:** match has nullable scalar scores/result. No event-driven goals/cards or standings/scorer computation was found.

**Academy finance:**
```mermaid
flowchart LR
 Tenant --> BillType --> BillingRule
 Student --> FinanceBill --> PaymentAttempt --> FinancePayment
 PaymentMethod --> PaymentAttempt
 FinancePayment --> OptionalBTN
```
Evidence: finance models/actions/services/migrations and PWA routes. It is not tournament finance.

**Public content:**
```mermaid
flowchart LR
 HomeBanner --> PWA
 Announcement --> PWA
 NewsArticles[Static PHP arrays] --> NewsBlade
 StaticAcademyArrays --> AcademyBlade
 TenantLookup -. optional overlay .-> AcademyBlade
```
Evidence: `HomeController`, `NewsArticles`, Blade views and shared PWA routes. News is not managed via CMS evidence.

## J. Roles & Permissions

`app/Enums/UserRole.php` defines `admin`, `pelatih`, `siswa`. `SystemRoleSeeder` creates tenant roles; admin receives the permission catalog, coach a baseline, student none by default. A development second-tenant seeder also creates `official`, so that role is scenario-specific, not an enum-defined global role. Custom `Role`, `Permission`, `UserRole`, and `RolePermission` models/migrations implement RBAC. Platform auth uses separate `PlatformUser`/guard. API uses Sanctum plus `tenant`, `api-access`, and role middleware; resources/policies use `hasRole` and `hasPermission` checks.

A complete effective role-to-route matrix cannot be established without runtime route expansion, actual seed state and deployed assignments. Do not infer effective deployed permissions from seeder code alone.

## K. Status / State Inventory

Enums in `app/Enums`: `BtnCredentialOwnerType`, `BtnPaymentEventProcessingStatus`, `BtnVaOperationStatus`, `BtnVirtualAccountStatus`, `CanonicalIdentityKind`, `DeploymentMode`, `MarketplaceCategoryType`, `PaymentRecipientRoute`, `PaymentRoutePurpose`, `PaymentRouteStatus`, `PhoneClaimStatus`, `UserRole`.

Other states are string columns/constants, including tournament status, student `registration_status`/`player_status`, training session state, finance/payment states, marketplace order status and injury workflow states. An exhaustive values list and persisted values require schema/data inspection; actual database state is unknown. Historical migrations show status/value normalization, so do not normalize without profiling stored values.

## L. Duplication and Legacy Findings

1. **TournamentTeam vs Squad — overlap, not proven duplicate.** TournamentTeam has its own name and optional squad link; sessions/templates may reference either. Their distinct participation vs training purpose should be confirmed before merging.
2. **TournamentMatch vs schedule — distinct currently.** Match is a tournament record; `TrainingScheduleTemplate`/`TrainingSession` represent training plans/instances.
3. **Student vs LTS player — related, different scope.** Student is tenant-local and has admission/player status, guardian and documents; cross-club identity is absent.
4. **Public news vs announcement — separate.** Static PHP news feeds public pages; DB announcements serve admin/PWA workflows.
5. **HomeBanner vs public marketing banner — partial overlap.** DB banner is an academy PWA module; public marketing component is not shown consuming it.
6. **AgeClass vs competition category — not equivalent by evidence.** Tournament optionally references an academy AgeClass; no per-competition category model found.
7. **Dead-code conclusion — UNKNOWN.** README/docs identify SIMS-SSB and marketing contains sample-like LTS records, but active tests/resources/models exist. No broad deletion/dead-code recommendation is evidence-backed.

## M. Technical Debt and Risk Priorities

| Priority | Finding | Evidence / impact |
|---|---|---|
| CRITICAL (scope blocker) | Product/repository identity mismatch | README/source describe SIMS-SSB while folder and dirty documents reference LTS; Task 02 must confirm intended backend/repository relationship |
| HIGH | Tournament model is not an LTS competition engine | Free-text opponent, no registration structure/events/statistics; reuse would not preserve club identity or event provenance |
| HIGH | Public editorial/profile content is mainly hardcoded | `HomeController` and `NewsArticles` PHP arrays; CMS edits require code changes |
| HIGH | Tenant id repeated without shown composite parent-tenant constraints | Tournament child rows can be structurally inconsistent unless application validation covers every path |
| MEDIUM | Mixed string and enum state modeling | Status migration/data mapping needs profiling |
| MEDIUM | Stale/mixed docs and pre-existing dirty tree | Plans are not implementation evidence; preserve user changes |
| MEDIUM | Runtime schema and route state unknown | Artisan inspection timed out; report is source-only |
| LOW | News alias is inconsistently named | `/news/{slug}` has no explicit route name while `/berita/{slug}` is named; runtime usage unknown |

## N. Data / Migration Risks

- Do not equate Tenant/Squad/Student/TournamentTeam with Club/Team/Player/Registration without a mapping and deduplication strategy.
- `tournament_rosters` uniqueness is team/player, not competition-wide. Tenant consistency is not encoded as composite constraints in the inspected migration.
- Opponent is text; historical scores are nullable and no final-state flag is visible. No safe automatic opponent normalization/stat derivation can be assumed.
- Historical migrations remove fields and rebuild tables. Check applied state, backup, row counts, UUID mappings, and rollback feasibility before changing schema.
- Canonical identity/phone registry is concurrency-sensitive; PostgreSQL integration tests explicitly require a separate test database. They were not run.
- Finance/BTN records model academy bills and payment lifecycles; repurposing them for competition fees could conflate recipient/ownership/reconciliation semantics.

## O. Existing vs Target Gap

| Area | Existing | Target gap / recommendation |
|---|---|---|
| Platform | Tenant/platform administration | Add LTS region/zone/venue; keep platform separate |
| Club | Academy tenant records | New LTS club/official registry; decide tenant mapping |
| Player | Tenant-local student | New/master LTS identity, eligibility, ID and transfer/history mapping |
| Competition | Tenant tournament, participants, roster | Major redesign/new registration, category and format workflow |
| Match | Team + text opponent + scalar result | Major redesign for paired fixture, line-up, officials, event stream |
| Statistics | Not found | New derived standings/scorer/discipline after event/result source defined |
| Finance | Student bills, payments, BTN | Separate competition finance or explicit integration boundary |
| CMS | Banners/announcements DB; public news static | Adapt content primitives; add purpose-built LTS editorial records |
| Public site | Marketing, academy and static news | Add data-backed competition/fixture/result/table/scorer/club/player pages |
| Notifications | DB + Firebase/PWA | Adapt when competition workflows exist |

## P. Module Classification

| Module | Classification | Reason | Confidence |
|---|---|---|---|
| Platform/Filament shell | KEEP | Platform and tenant panels implemented | HIGH |
| Academy operations | KEEP (separate domain) | Substantial functioning source/tests, outside LTS competition core | HIGH |
| Student to LTS player identity | MAJOR REFACTOR | Tenant-local records do not establish cross-club LTS master identity | HIGH |
| Squad/TournamentTeam | ADJUST | Distinct but overlapping representation needs product boundary decision | HIGH |
| Tournament/competition | MAJOR REFACTOR | Tenant-scoped and format/registration-light | HIGH |
| TournamentMatch | MAJOR REFACTOR | Text opponent and scalar score fields are insufficient for target stats | HIGH |
| Academy finance/BTN | KEEP + ADJUST boundary | Mature academy billing; separate competition finance needed | HIGH |
| Static public news arrays | DEPRECATE CANDIDATE | Duplicate target CMS role; preserve/migrate content only after URL and usage review | HIGH |
| Announcement/HomeBanner | ADJUST | Existing PWA features, different public LTS CMS contract | MEDIUM |
| LTS event/stats/public sports modules | NEW REQUIRED | No implementation found after source searches | HIGH |

## Q. Dependency Map

```mermaid
flowchart TD
 Platform --> Club --> Player --> Registration
 Competition --> Registration --> Roster
 Competition --> Fixture --> Match --> Events
 Club --> Fixture
 Match --> Result --> Standings --> PublicSite
 Events --> ScorersDiscipline --> PublicSite
 Registration --> CompetitionFinance
 CMS --> PublicSite
```

Only current chain verified: Tenant → Student/Squad → TournamentTeam/Roster → TournamentMatch. Separate current chain: Tenant → Student finance bill → payment attempt/payment → optional BTN lifecycle. All remaining diagram edges represent target dependencies. Establish club/player/competition semantics before migration; define match events/results before derived statistics; finalize contracts before public consumers.

## R. Recommended Task 02 Input

1. This checkout is Laravel 13/PHP 8.3.36 academy software even though its folder and pre-existing LTS documents suggest Liga Top Skor. Confirm whether this is the intended backend or a separate product base.
2. Existing tournament records are academy-owned. Team is optional squad-linked; roster is students; match has one team plus free-text opponent and nullable score/result.
3. No verified LTS club master, cross-club player identity/transfer, competition registration, groups/brackets, event stream, standings/scorers/discipline, competition finance, or public sports API/pages exist in this source snapshot.
4. Public news/profile data currently comes from static PHP arrays with tenant overlay fallback, not an LTS CMS.
5. Preserve academy billing, RBAC, PWA and BTN domains; do not casually repurpose them.
6. Before design, establish intended repository/backend relationship and safe runtime migration/schema state. Runtime Artisan inspection stalled; no DB was queried.
7. Preserve pre-existing Git changes/untracked docs; they were not overwritten.

## Final response requirements

- **Files changed:** this report only; no application source, routes, migrations, UI or dependencies changed.
- **Database changes:** none.
- **Commands that mutated project state:** none; the report was created because the task explicitly requested it.
- **Tests:** not run; none added.
- **Repository state:** existing user changes preserved.

> Task 01 was performed as a read-only audit of application behavior. No feature implementation, refactor, migration, deletion, deployment, commit, or push was performed.

---

## S. UI Architecture Audit

This section is a source-level audit; no browser session or rendered page was used. Runtime visual behavior may differ with installed Filament assets, viewport, data, and browser settings.

### Panels and themes

- `app/Providers/Filament/AppPanelProvider.php` registers the `ssb` panel at `/app`, brand name `SIMS-SSB`, custom login, custom sidebar logo, user menu in sidebar, collapsible desktop sidebar, 18rem expanded/4rem collapsed widths, database notifications, navigation search and several render hooks. It disables Filament's topbar and injects a custom page toolbar at `PAGE_START`, sidebar control at `SIDEBAR_LOGO_BEFORE`, account footer at `USER_MENU_AFTER`, and Vite JS at `BODY_END`.
- The academy panel loads `resources/css/filament/ssb/theme.css`. This is a 5,465-line custom stylesheet layered on Filament and Guava Calendar styles. It contains global panel shell, sidebar, widgets, forms, tables, modals, profile, and notification overrides.
- `app/Providers/Filament/PlatformPanelProvider.php` registers panel id/path `platform` at `/platform`, separate `platform` auth guard and brand name `Akademi Platform`. It discovers platform resources and sets Filament primary color to `Color::Sky`. `resources/css/filament/admin/theme.css` is five lines: imports Filament's base theme and login CSS and registers source globs; Vite builds it as an input. However, the Platform provider does not call `viteTheme()` or directly register this CSS in the inspected source, so whether this asset is active at runtime is **UNKNOWN**. The Platform provider does not use the SSB theme's Liga TopSkor primary-color override.
- `resources/css/filament/login.css` contains shared/custom login styling. The App panel renders a custom login view (`resources/views/filament/auth/layout/login.blade.php`); Platform uses the generic admin theme/login CSS. Thus there are distinct panel-level implementations, not a demonstrated unified theme layer.

### Public and shared layouts

- `resources/views/layouts/marketing.blade.php` is the shared public layout: locale/title/meta, favicon and app icons, Google Fonts preconnect and Plus Jakarta Sans stylesheet, preload/prefetch links, reduced-motion gate, Vite assets, skip link, then `@yield('content')`.
- `resources/views/landing.blade.php`, `resources/views/news-detail.blade.php`, and `resources/views/ssb-detail.blade.php` extend the marketing layout. Public header/footer and sections are Blade components under `resources/views/components/marketing/`.
- `resources/views/layouts/app.blade.php` is a minimal Livewire/Filament component layout: Filament styles/scripts, `resources/css/app.css`, `resources/js/app.js`, slot, and Livewire notifications. It is not the Filament panel shell itself.
- Public layout uses a custom link-based navbar and inline SVG icons. Admin uses Filament Heroicons, with Font Awesome 6.7.2 CSS injected into the academy panel by `AppPanelProvider`.

### CSS, Tailwind and Vite

- Tailwind CSS v4 is wired through `@tailwindcss/vite` in `vite.config.js`; no `tailwind.config.*` file was found. `resources/css/app.css` imports Tailwind and Filament package component styles, declares `@source` globs and an `@theme` block.
- Vite inputs in `vite.config.js`: `resources/css/app.css`, `resources/js/app.js`, `resources/js/filament-firebase-messaging.js`, `resources/js/landing.js`, Filament admin/SSB theme CSS, `resources/js/ssb-tour.js`, `resources/js/ssb-google-map-picker.js`, and `resources/js/training-session-calendar.js`.
- Public page typography uses `font-marketing`, Plus Jakarta Sans, while `app.css` declares a separate `--font-sans` token with Instrument Sans fallback. No project-local font files were found. The marketing layout explicitly loads Plus Jakarta Sans; an independent local load for Instrument Sans is not established by these files.
- `resources/css/app.css` combines shared theme values and extensive landing animation rules; the 5,465-line SSB theme also contains duplicated brand values and extensive product-specific overrides. Admin theme is much thinner. This is a split theme architecture with duplicated values rather than a single shared token package.

### JavaScript, motion and theme configuration

- `resources/js/app.js` starts Alpine and registers the `howItWorks` carousel behavior; Vite dependencies include Alpine.js.
- `resources/js/landing.js` mounts `section-reveal`, smooth scrolling and a custom WebGL splash cursor. `section-reveal.js` uses `IntersectionObserver`; `smooth-scroll.js` uses Lenis. `resources/js/ssb-tour.js` uses Driver.js. Package dependencies also include Firebase JS for notifications.
- `resources/js/landing/smooth-scroll.js` sets Lenis `respectReducedMotion: true`; `section-reveal.js`, `app.js`, the marketing layout and relevant panel CSS check reduced-motion preferences. The splash canvas and other decorative animation are custom code, not a general motion library.
- Filament theme configuration is split between PHP provider settings (`Color::Sky` on Platform; Vite theme on SSB) and CSS token overrides. Academy panel calls `->font(null, null, null, [])`; Platform has no matching custom font declaration in the inspected provider. Runtime computed font behavior is therefore not asserted.

## T. Existing Design Tokens

The repo has partial formal color/font tokens, but no complete design-token layer for dimensions or semantic states. Several color tokens are repeated in `resources/css/app.css`, `resources/css/filament/ssb/theme.css`, and `resources/css/filament/admin/theme.css`; actual Blade/CSS also uses literal values and Tailwind palette utilities.

| Token area | Verified values/patterns | Formality and caveat |
|---|---|---|
| Brand colors | Primary/deep blue `#293B91`; dark navy `#1E2A68`; light blue `#E8EEFF`; secondary/LTS red `#C91D2E`; light red `#FDEBED`; dark `#172033`; muted `#64748B`; white `#FFFFFF` | Declared in `@theme` in app/SSB/admin CSS; several aliases repeat the same color (`primary`/`deep-blue`, `secondary`/`liga-red`) |
| Additional palette | `paper #f6f3ee`, `ink #16141c`, `pitch #1a2744`, `sage #4a6fa5`, `moss #2e3f66`, `mist #f0eded`, `mute #404945`, `line #c0c9c3`, `sea #cfe8f6` | Declared in `resources/css/app.css`; public layout uses paper/ink/pitch. Some legacy-named color values do not follow their conventional semantic color names (for example sage is blue-toned) |
| Panel shell colors | SSB body `#f4f5f7`/mobile `#f8fafc`; cards white; borders frequently `#e2e8f0`/`#e5e7eb`; dashboard cards have per-tone CSS variables | Defined in `resources/css/filament/ssb/theme.css`; not all are aliases to app-level tokens |
| Platform primary | Filament `Color::Sky` | Differs from the public/SSB LTS blue/red tokens |
| Typography | `--font-marketing`: Plus Jakarta Sans, system sans fallbacks; `--font-sans`: Instrument Sans, system sans fallbacks | Declared in app CSS. Marketing view directly loads Plus Jakarta Sans from Google Fonts; local Instrument Sans load not established |
| Text scale | Tailwind utility classes seen from `text-[10px]`, `text-xs`, `text-sm`, base, `text-lg` through `text-5xl`; headings often use custom line heights/tracking | Usage is identifiable, but no custom semantic type scale beyond font-family tokens was found |
| Spacing | Tailwind spacing utilities; repeated examples `px-4 sm:px-6 lg:px-8`, section `py-20 sm:py-28`, card `p-6 sm:p-8`, grid gaps 4/6/8; admin CSS uses rem/clamp values | No product-owned spacing scale beyond Tailwind defaults and repeated local values |
| Radius | Tailwind `rounded-lg/xl/2xl/3xl/full`; public cards often `rounded-3xl`, capsule controls `rounded-full`; custom `rounded-[2.5rem]` also occurs | No named radius tokens; visual radius varies by component |
| Borders/shadows | Slate borders (`border-slate-200/80` etc.), `shadow-xs` through `shadow-2xl`, custom rgba shadows and panel card shadows | Mostly utility/class literals and panel CSS rather than a shared token set |
| Containers | Public most often `max-w-7xl`; section headings `max-w-3xl`; some content `max-w-6xl` | Repeated utility usage, not centralized component configuration |
| Breakpoints | Public utilities `sm:`, `md:`, `lg:`, `xl:`; SSB CSS media queries include 639px, 767px, 1023px, and min 640/1024px | Mixed Tailwind breakpoint utilities and explicit CSS thresholds; no project-specific breakpoint token file |
| Status colors | Green/emerald for open/success, blue for ongoing/info, slate for completed/neutral, amber for waiting/warning, red/rose for danger across examples | Values are set per widget/resource or marketing component. A unified semantic status palette was not found |

**Assessment:** these repeated values are evidence of an emerging visual language, not a fully centralized design system. Spacing, radii, shadows, status colors and many surface/text colors remain component-level decisions.

## U. Dashboard UI Pattern Inventory

The recommendations describe a future disposition only; no UI is changed here.

| Pattern | Implementation evidence | Reuse status | Later direction |
|---|---|---|---|
| Application shell | `AppPanelProvider`, custom `page-toolbar`, sidebar hooks, `resources/css/filament/ssb/theme.css`; Platform panel uses its own Filament provider/theme | Strongly reusable within SSB panel; platform shell remains framework-default | PRESERVE academy shell; STANDARDIZE panel tokens and shared shell rules |
| Sidebar | Filament navigation groups; custom logo, collapse control, user card/footer; responsive off-canvas CSS in SSB theme | Reusable via panel provider/render hooks | PRESERVE layout; STANDARDIZE naming/icons between panels |
| Topbar | Academy topbar is explicitly disabled; replacement toolbar is rendered at page start. Platform has no `topbar(false)` customization | Not shared across panels | PRESERVE academy's functional toolbar; STANDARDIZE only if product needs both panel experiences aligned |
| Navigation groups | Provider groups plus resource-level groups: `Data Master`, `Siswa`, `Personel`, `Latihan`, `Turnamen`, `Keuangan`, `Manajemen Konten`, `Toko Merchandise`, `Akun & Akses` | Reusable Filament conventions; labels are repeated per resource/provider | STANDARDIZE group naming and module grouping later |
| Breadcrumbs/page heading | Filament page/resource headers; no project-wide custom breadcrumb component found | Filament framework pattern | PRESERVE defaults; STANDARDIZE page heading/description/action placement |
| Search | Global search configured in app panel; custom toolbar opens global-search-modal by event/Ctrl+K; SSB theme hides Filament's default global-search container | Reusable but custom split between plugin/provider and toolbar | PRESERVE keyboard shortcut; IMPROVE discoverability and consistent search affordance |
| Statistics | `Dashboard` mounts `SsbOperationsSnapshot`; summary widgets use `resources/views/filament/app/widgets/module-summary-stats.blade.php` and `theme.css` card classes; multiple resource-specific stats widgets | Reusable widgets and partial card CSS, but several implementations | PRESERVE snapshot/card pattern; STANDARDIZE metric card API, spacing and tones |
| Cards/sections | Filament `Section`/Widget/schema defaults plus custom dashboard/widget Blade and extensive SSB overrides | Built-ins reusable; custom dashboard layouts locally reusable | PRESERVE readable white surfaces; STANDARDIZE border/radius/shadow |
| Tables, filters, search | Filament tables, e.g. `StudentsTable.php` with searchable columns and filters for squad, age, registration/player status; resource-specific declarations | Framework patterns reusable; filter composition is per-resource | PRESERVE data table foundation; STANDARDIZE filter/search toolbar and mobile behavior |
| Forms | Filament schemas/components; student form split into `Students/Schemas/StudentForm.php`; other resources define local form schemas | Components reusable; field layouts mostly per-resource | PRESERVE Filament form conventions; STANDARDIZE section/column rhythm and helper copy |
| Tabs | Filament schema tabs/profile tabs exist; SSB theme styles `.ssb-profile-tabs` | Reusable where data profile needs them; not a universal app tab pattern | PRESERVE useful profile tabs; STANDARDIZE selected/focus states |
| Modals | Filament Action modal schema (e.g. `DeploymentModeSettings.php`); SSB theme has responsive modal sizing and calendar modal overrides | Framework reusable; custom styles scoped to specific workflows | PRESERVE action modal pattern; IMPROVE consistent width/long-form handling |
| Buttons | Filament button/action components; public CTA classes are inline in header/sections/details | Admin reusable via framework, public styles not a shared component | PRESERVE keyboard/focus-capable components; STANDARDIZE public CTA variants |
| Badges/status | Filament badges/resource-specific state maps; dashboard tones; public tournament/news badge classes inline/data-configured | Some framework reuse, palette duplicated | STANDARDIZE semantic status colors/labels across modules |
| Notifications | Filament database notifications customized in `resources/views/vendor/filament-notifications/database-notifications.blade.php`; custom trigger, push and polling | Reusable admin infrastructure | PRESERVE notification workflow; IMPROVE panel consistency and empty/loading visual alignment |
| Empty states | Filament defaults plus explicit copy in Platform history pages (`BtnProviderHistory`, `DeploymentModeHistory`, `BtnMerchantConfirmations`) | Mixed default/custom; no global custom empty-state component found | STANDARDIZE actionable empty-state copy and CTA affordance |
| Loading states | Livewire `wire:loading` on dashboard widgets, chart `is-loading` rules in SSB theme, custom notification loading spinner | Reusable platform primitives; specific visuals scattered | STANDARDIZE skeleton/spinner and no-data/loading distinction |
| Pagination | Filament table pagination; Platform history pages explicitly set 10/25/50 (`paginated([10,25,50])`) | Framework feature reusable; no public editorial pagination found | PRESERVE framework pagination; STANDARDIZE page-size choices |

## V. Spacing & Layout Audit

- **Public page gutters:** repeated `px-4 sm:px-6 lg:px-8` or `px-4 sm:px-6 md:px-8` inside `max-w-7xl` wrappers (for example landing, news and academy detail pages). Header uses fixed overlay with `p-4 md:py-5 md:px-8`.
- **Public max width:** `max-w-7xl` dominates section/page content. Some banner content uses `max-w-6xl`; headings use `max-w-3xl`.
- **Public section spacing:** ranges are per section; examples include tournament section `py-20 sm:py-28`, news `mt-12 sm:mt-16`, academy details `py-12 md:py-16` with `space-y-16 sm:space-y-20`. No shared section component enforces these values.
- **Public card padding/gaps:** article cards use `p-6 sm:p-7`; academy information cards use `p-6 sm:p-8`; card grids commonly use `gap-6` or `gap-8`, but bespoke promotional cards vary (including `p-8 sm:p-12`).
- **Academy desktop shell:** `resources/css/filament/ssb/theme.css` sets `.fi-main-ctn` margin `1rem 1rem 1rem 0`, main padding block `1.5rem 2rem` and inline `clamp(1.25rem, 2.5vw, 2.5rem)`, header spacing and content gap `1.25rem`.
- **Academy mobile shell:** at max-width 1023px, sidebar becomes fixed/off-canvas and main uses `padding: 1.25rem clamp(0.75rem, 3vw, 1.5rem) 1.5rem`. At max-width 767px table body can scroll horizontally and toolbar/actions wrap. At max-width 639px toolbar can wrap to full-width rows.
- **Potential inconsistency:** at max-width 1023px, another collapsed-sidebar rule sets main horizontal padding to `clamp(0.15rem, 0.5vw, 0.5rem)` when sidebar is not open. That is much tighter than the normal mobile gutter and is a source-verified edge case to review in a later UI pass.
- **Forms/table density:** largely inherited from Filament component sizing; form sections/table density vary by resource overrides and per-resource field/table definitions. No project-wide density token was found.

## W. Public Website Pattern Inventory

| Piece | Evidence | Later disposition |
|---|---|---|
| Navbar | `components/marketing/header.blade.php`; fixed max-width shell, logo, desktop capsule nav, login CTA | PRESERVE recognizable brand/nav structure; STANDARDIZE focus, active state, and cross-page behavior |
| Mobile navigation | Alpine-controlled overlay/drawer in same header, `md:hidden` trigger and close control | PRESERVE responsive drawer; IMPROVE consistency/accessibility if navigation grows |
| Hero | `hero-orbit`, `hero-sky`, banner slider and layered image/sky components | PRESERVE visual identity; IMPROVE motion restraint and ensure copy/layout works at all widths |
| Homepage sections | `landing.blade.php` composes features/academy discovery/tournament/news and reusable section components | PRESERVE modular sections; STANDARDIZE section title/gutter rhythm |
| Academy discovery cards | Search/filter UI and repeated card markup in `landing.blade.php` | IMPROVE/standardize as reusable club cards when backed by club records |
| Tournament section | `components/marketing/tournaments-section.blade.php`, static PHP-in-view array, filters, heavy photo cards, CTA links to `/app/login` | REPLACE LATER as a static content/data pattern; retain brand styling selectively when wired to real competition data |
| News section | `components/marketing/news-section.blade.php`, data-driven card loop, line-clamped title/summary, category/date badges | PRESERVE card hierarchy; STANDARDIZE card component/data contract and link to CMS/index |
| Buttons | Inline Tailwind classes, red/blue gradients, round capsule/rounded-2xl variants in views | STANDARDIZE primary/secondary/text CTA variants |
| Footer | `components/marketing/footer.blade.php`, animated columns/wordmark and component classes in global CSS | PRESERVE recognizable footer; IMPROVE motion preference and simplify reuse if appropriate |
| News detail | `news-detail.blade.php`: article content, media, metadata, related and previous/next links | PRESERVE editorial composition; STANDARDIZE with future news index/category templates |
| Academy detail | `ssb-detail.blade.php`: long profile with numbered sections, cards, maps, gallery-like images and CTA | IMPROVE/standardize as a real club profile; currently tied to academy profile and hardcoded content |
| Motion components | Section reveal, smooth scroll, splash cursor, sky/cloud, card hover; CSS in `app.css` and JS modules | IMPROVE/standardize motion usage; preserve reduced-motion handling already present |

## X. Component Reuse Inventory

Search covered `resources/views/components`, public views, Filament views/resources, relevant CSS and JS. “NOT FOUND” means no dedicated reusable component for the target concept was found; equivalent local markup may exist.

| Target component | Existing reusable implementation | Status |
|---|---|---|
| Page heading | Filament page headers; repeated public headings/eyebrows inline in each section/page | PARTIAL; no general public heading component |
| Section heading | Repeated heading markup in sections; `headline-clouds` is decorative, not a heading component | PARTIAL; reusable heading component NOT FOUND |
| CTA | Filament button component; public CTAs are repeated inline class strings | PARTIAL; public CTA component NOT FOUND |
| News card | Loop in `components/marketing/news-section.blade.php`; the section renders cards but there is no separately invoked generic card component | PARTIAL |
| Competition card | Cards exist only inside `components/marketing/tournaments-section.blade.php` and its static array | PARTIAL; generic competition-card component NOT FOUND |
| Match card | No data-backed match card or reusable match component found | NOT FOUND |
| Club card | Academy cards are inline in `landing.blade.php`; `ssb-detail` is a page, not a card component | PARTIAL; generic club-card component NOT FOUND |
| Image/media card | `banner-slider` is reusable for banners/images; news/tournament/academy media-card markup is local | PARTIAL; generic media-card component NOT FOUND |
| Badges | Filament badge columns and repeated inline Tailwind badges in public views | PARTIAL; shared brand badge component NOT FOUND |
| Pagination | Filament table pagination; news detail has previous/next links | PARTIAL; public listing pagination component NOT FOUND |
| Tabs | Filament tabs/profile styles and tournament filter buttons; no shared public tabs component found | PARTIAL |
| Filters | Filament table filters and inline homepage/tournament filters | PARTIAL; shared public filter bar NOT FOUND |
| Empty states | Filament defaults and per-page empty-state text in Platform pages | PARTIAL; common project empty-state component NOT FOUND |

## Y. Responsive Audit

Findings are source-based; actual render verification was not performed.

| Finding | Classification | Evidence |
|---|---|---|
| Public responsive navigation | GOOD | Desktop nav hidden below `md`; Alpine mobile overlay/menu in `components/marketing/header.blade.php` |
| Public content grids | GOOD | Feature/news/tournament/academy grids switch from one column to two/three/five via `sm`/`md`/`lg`/`xl` classes |
| Academy sidebar | GOOD | SSB CSS makes sidebar sticky/collapsible at >=1024 and off-canvas/fixed <=1023; page toolbar toggle and overlay exist |
| Academy tables | GOOD / NEEDS STANDARDIZATION | At <=767, table body permits touch horizontal scrolling and toolbars/actions wrap. Some resource columns also have their own mobile-hidden behavior |
| Breakpoints | NEEDS STANDARDIZATION | Utilities use named Tailwind breakpoints; theme has custom 639/767/1023 media cutoffs and min-width overrides |
| Mobile academy page padding | RISK | A collapsed-sidebar <=1023px rule reduces inline main padding to as little as 0.15rem; separate standard mobile padding is 0.75–1.5rem |
| Long titles | RISK / UNKNOWN in rendering | News cards line-clamp title/summary and tournament location; some other headings/hero titles use overflow-hidden reveal wrappers without a universal long-title rule. CMS-length content is not currently proven |
| Images | GOOD / NEEDS STANDARDIZATION | Many images use `object-cover`, fixed/aspect dimensions, lazy loading, and responsive positioning; chosen crop is per-view and static |
| Public horizontal overflow | NEEDS STANDARDIZATION | Tournament filter bar explicitly uses `overflow-x-auto`, `max-w-full`, `whitespace-nowrap`; academy panel clips layout x-overflow and gives tables their own scroll container. No automated viewport scan was run |
| Motion/accessibility | GOOD with review need | `prefers-reduced-motion` checks and skip link exist; numerous reveal, shimmer, parallax and cursor effects still need rendered accessibility review |

## Z. Public Page Gap

| Future page | Status | Evidence |
|---|---|---|
| Home | EXISTS | `/` → `landing.blade.php` |
| News Index | PARTIAL | Homepage news section lists static articles; no dedicated index route/page |
| News Category | NOT FOUND | No category route/filter page; category labels are article data |
| News Detail | EXISTS | `/berita/{slug}` and `/news/{slug}` → `news-detail.blade.php` |
| Competition Index | PARTIAL | Homepage tournament marketing section with static cards/filter; not a data-backed index |
| Competition Detail | NOT FOUND | No public route/page backed by Tournament records |
| Competition Matches | NOT FOUND | No public competition fixture list |
| Competition Results | NOT FOUND | No public result page |
| Competition Standings | NOT FOUND | No standings page/calculation |
| Competition Top Scorers | NOT FOUND | No scorer page/data source |
| Competition Teams | PARTIAL | Tournament cards mention teams/slots in static copy; no competition participant/team listing page |
| Matches Index | NOT FOUND | No public match index |
| Match Detail | NOT FOUND | No public match detail |
| Clubs Index | PARTIAL | Homepage academy discovery UI and detail routes exist; its content is not an LTS club registry |
| Club Detail | PARTIAL | `/ssb/{slug}` academy detail page, with static profiles and tenant fallback |
| Gallery | PARTIAL | Gallery-like image section exists inside hardcoded academy detail content; no gallery index or CMS-backed album |
| About | PARTIAL | Homepage feature/about-style marketing sections; dedicated About route/page not found |
| Contact | PARTIAL | Public footer/contact links or academy profile contact details; dedicated LTS contact page not found |
| Generic CMS Page | NOT FOUND | No page model/resource/slug route found |

## AA. Design Baseline Recommendation

These are audit recommendations only. Future admin LTS should align with the SSB/tenant dashboard baseline where it is strong; the public site may remain more editorial while sharing brand typography, colors, spacing discipline, radii, controls, and finish.

### Preserve

- Academy shell's clear sidebar groups, account identity area, responsive off-canvas navigation, keyboard-triggered search, database notifications, and dashboard operations snapshot (`AppPanelProvider`, `page-toolbar`, `SsbOperationsSnapshot`).
- Filament's consistent resource/table/form/action primitives for operational data.
- Public blue/red brand colors, recognizable logo/header, editorial image-led cards, content hierarchy, responsive max-width containers, and reduced-motion/skip-link foundation.
- Well-bounded Blade sections and components for header/footer/banner/news/tournament presentation.

### Standardize

- Formalize existing repeated brand colors, type roles, page/section heading, content gutters, radii, borders, shadows, button variants, badges/status colors, empty states, loading states and responsive breakpoints. Values exist but many are repeated as literals or ad hoc classes.
- Align Platform primary color (`Color::Sky`) with the shared brand if product confirms both panels are one product; align icons because academy uses Heroicons plus externally injected Font Awesome and public uses inline SVG.
- Standardize dashboard stats cards and tables/filter toolbar across resources; unify panel page gutters, especially the collapsed-sidebar tiny-padding case.
- Provide shared public UI patterns for headings, CTA, cards, badges, filters and pagination after data/page requirements are established.

### Improve

- Make public card and detail-page patterns support future dynamic content lengths and media metadata; source currently has inconsistent title truncation and image crop behavior.
- Review reveal/motion density, keyboard/focus states and reduced-motion behavior in a rendered accessibility pass. Source contains positive reduced-motion mechanisms but many bespoke effects.
- Improve alignment between static public sections and the admin-managed CMS once actual content models and publishing workflows are defined.
- Clarify whether platform and tenant app shell differences are purposeful; preserve different operational contexts while sharing visual tokens and interaction patterns.

### Replace Later

- Replace static tournament records/filter cards and `/app/login` placeholder CTAs with competition-backed pages once the competition domain exists; this recommendation concerns data/interaction, not a proposed visual redesign.
- Replace hardcoded public editorial/academy profile data with CMS/club records after URL and content migration requirements are known.
- Replace the fragmented repeated theme declarations with a shared token source if later UI implementation confirms no build/runtime compatibility constraint.

**Baseline:** one product, one design system, multiple modules is not fully achieved today. The public marketing site and academy panel share recognizable Liga Top Skor blue/red values, but Platform uses Sky blue, typography setup differs, and many dimensions/status colors are local overrides. This is a future standardization finding, not permission to alter UI in Task 01.

## UI Addendum Completion

**UI AUDIT RESULT:** PASS WITH RISKS.  
**FILES CHANGED:** Only `docs/audits/TASK-01-LTS-EXISTING-SYSTEM-AUDIT.md` (this requested addendum).  
**APPLICATION SOURCE CHANGED:** NONE.
