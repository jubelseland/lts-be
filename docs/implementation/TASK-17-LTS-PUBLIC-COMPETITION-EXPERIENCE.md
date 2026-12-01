# TASK 17 — LTS Public Competition Experience

## Result

**PASS WITH RISKS**

The requested public read pages are implemented. Focused football, CMS, and panel-boundary tests pass. Browser scanning covered the three public index pages at mobile and desktop widths, but not populated detail pages. The Composer lockfile currently reports security advisories, and three older cross-surface regression tests fail for unrelated baseline expectations.

## Skills Used

- `reverse-engineer-anything` — inspected the existing public layout, navigation, CMS route order, domain models, result lifecycle, standings/statistics projections, and assets.
- `laravel-specialist` — implemented Laravel routes, read services, controller validation, scopes, pagination, and feature tests.
- `ui-ux-pro-max`, `web-design-guidelines`, and `impeccable` — reviewed the incumbent design system, responsive patterns, page hierarchy, labels, focus styles, tables, and empty states. The public site’s existing visual language was retained.
- `security-and-hardening` — checked visibility rules, query inputs, player privacy, and protected document access.
- `test-driven-development` and `verification-before-completion` — wrote the feature tests before route/page implementation and verified focused regressions before reporting.
- `documentation-and-adrs` — recorded the implementation decisions and limits in this report. No separate ADR was needed for this read-only page layer.

## Public Visibility Rules

- `Competition::publiclyVisible()` includes Registration, Active, Completed, and Cancelled; Draft is excluded.
- `CompetitionMatch::publiclyVisible()` excludes Draft matches and requires a publicly visible parent competition.
- Public participant lists and scorer eligibility use `CompetitionEntry::approved()`.
- Inactive clubs are excluded from `/clubs`, but a club detail remains reachable if an approved entry links it to a public competition. Its detail only shows public competition participation and public club fields.
- Results use Completed matches with a confirmed `MatchResult`. Live and awaiting-result pages show “Hasil belum resmi” without displaying provisional scores. Penalty tallies remain separate from the regular-time score.

## Route Architecture

Domain-based controllers were used as selected:

- `PublicCompetitionController`
- `PublicMatchController`
- `PublicClubController`

The public GET routes are registered before `/news` and the generic CMS `/{slug}` resolver. `php artisan route:list --path=competitions --except-vendor` confirms the public competition routes and the separate `/lts/competitions` Filament routes. Public match identifiers use the existing UUID; no Match slug or public JSON API was added.

## Competition Index

`/competitions` lists public competitions, paginates 12 records per page, and shows competition type, status, season, dates, operational region/zone, category count, and approved participant count. No sample competition data was seeded.

## Competition Detail

`/competitions/{competition:slug}` and its Matches, Results, Standings, Top Scorers, and Teams tabs share one responsive detail shell. The overview shows competition identity, category selection, approved teams, and a small upcoming/recent match preview. Each panel has an honest empty state.

## Category Switching

Category state is carried as `?category={slug}`. The slug is resolved only among that competition’s visible categories. Invalid and cross-competition categories return 404. Without a selection, the first active category in model order is used; completed/cancelled competitions can fall back to the first category with public data.

Standings group selection uses a validated group UUID scoped to the selected category. Canonical URLs retain the selected category and group; unrelated query parameters are omitted.

## Matches

Competition match lists use the canonical `CompetitionMatch` model, exclude Draft matches, and paginate 15 records. Upcoming matches sort first; when previews include past matches they are ordered newest first, with undated matches last. Cards show participants or readable unresolved bracket labels, match number, status, kickoff, venue, and group/round context.

## Results

Results are limited by the model’s `withOfficialResult()` scope to Completed matches with confirmed results. The page displays the base score, decision method, and a separate penalty tally when applicable. Draft/unconfirmed results are not rendered.

## Standings

The UI reads `CompetitionStanding` rows and displays their rank, W/D/L, goals, goal difference, and points. Grouped categories stay partitioned by group. The `is_tied` projection flag is displayed as “Setara”; the public layer does not recalculate table values.

## Top Scorers

The UI reads `CompetitionPlayerStatistic` projections for approved participants. It does not count match events. A SQL `RANK()` over projected goal totals preserves equal sporting ranks. The page displays player name/photo when available, entry, club, goals, and own goals only as secondary information.

## Teams

The Teams tab lists only approved `CompetitionEntry` records, retaining each entry’s own display name separately from its parent Club. It includes the Club identity/logo and group assignment when present. It does not publish full rosters.

## Global Matches

`/matches` filters public matches by competition, category, status, and date, using server-side validation and pagination. Draft status is not an allowed filter. Unknown sort parameters are ignored; invalid status input returns a validation error.

## Match Detail

`/matches/{match}` uses the existing match UUID. Draft matches and matches under Draft competitions return 404. Detail shows competition, category, group/round, participants, match number, kickoff, venue, status, and an official result only when confirmed. No live timeline, polling, or real-time update path was added.

## Clubs

`/clubs` lists active clubs with server-side name search and pagination of 24. `/clubs/{club:slug}` shows public-safe club identity, region/zone, approved competition entries, and matches derived through those entries. Recent completed matches sort newest first; upcoming matches sort earliest first. Contact email, phone, tenant linkage, and private integration fields are not rendered.

## Data Privacy

Top scorer pages display player names and optional photos only. DOB, student linkage, email, phone, verification/membership notes, admin notes, document names, and private document paths are omitted. The existing player-document download remains behind `auth:lts`; the new feature test verifies an anonymous request redirects to LTS authentication.

## Projection Read Boundary

Controllers and Blade views do not rebuild standings, count match events, derive official scores from events, or mutate domain state. They read `CompetitionStanding`, `CompetitionPlayerStatistic`, and confirmed `MatchResult` data through small public read services and model scopes. No public GET performs a write.

## SEO / Canonical

Competition, Match, and Club pages define titles, descriptions, canonical URLs, and the existing layout’s Open Graph metadata. Category and group state is represented in competition canonicals. Match list filters and club search are excluded from canonical URLs so arbitrary filter parameters do not create canonical variants.

## UI / UX

New pages reuse the existing marketing layout, Plus Jakarta Sans, LTS blue/red identity, content widths, and control styles. Reusable football components cover status badges, competition cards, match cards, and club cards. The public header’s desktop and mobile navigation and the footer now include Kompetisi, Pertandingan, and Klub. Homepage content and CSS/JS assets were not changed.

## Responsive / Accessibility

Source review confirms responsive grids, wrapping/word-breaking for long names, scroll containers for standings and scorer tables, mobile-sized controls, visible form labels, semantic headings/breadcrumbs/tables, captions, pagination landmarks, keyboard focus styles, and status text that does not rely on color alone. Small eyebrow labels were removed from the new pages, and empty-state headings were balanced after the browser scan.

## Security

Public routes are GET-only. Query inputs are validated, categories and groups are scoped to their parent records, and all public match queries require a visible competition. No player profile, private document, finance, transfer, or mutation endpoint was added.

## Performance / Query Strategy

Competition index, teams, results, standings, top scorers, global matches, club index, and club entries use server-side pagination. Relationship data used by cards/tables is eager-loaded. Match previews are bounded, and club match pages query through the existing entry relationships rather than creating a redundant Club–Match relationship.

## Database Changes

**NONE.** No migration, schema change, seed data, or projection rebuild was added.

## Tests

- `tests/Feature/PublicCompetitionExperienceTest.php`: **11 passed, 97 assertions**. Covers visibility, category scoping/defaults, official results and separate penalties, no provisional scores, projection reads/privacy, approved entries, group standings/ties, tied scorer ranks, safe filters, club history and match ordering, UUID detail routes, no player routes, and private-document authentication.
- CMS/publication and LTS panel/projection regressions: **96 passed, 2 skipped, 371 assertions** across `PublicCmsTest`, `CmsPublicationRulesTest`, `LtsPanelSeparationTest`, `LtsStandingsTest`, `LtsPlayerStatisticsTest`, and `LtsMatchResultTest`.
- Cross-surface check: **21 passed, 3 failed, 155 assertions** across `MarketingSiteTest`, `PlatformTenantAuthorizationTest`, and `FilamentDashboardRegressionTest`. Failures are outside Task 17’s changed behavior: the marketing test expects legacy homepage article content and a 200 response from a route that now redirects permanently; the Filament regression expects `x-on:click="markAll()"` in the existing SSB notification template. No source in those assertions was changed for Task 17. These failures were left untouched.
- PHP formatting: Pint passed for Task 17 PHP files. It was run with explicit file paths to avoid reformatting the many unrelated pre-existing dirty files in the shared workspace.

## Browser Verification

The bundled Impeccable browser detector rendered `/competitions`, `/matches`, and `/clubs` at 390×844 and 1280×800. It confirmed the empty-state layouts and navigation on both widths. Populated competition, match, and club detail pages were not browser-scanned because the local app had no seeded public records. The detector’s remaining warnings are baseline/tooling findings: the red contrast warning belongs to the visible Laravel Debugbar overlay; the Plus Jakarta Sans warning and mobile cream-background warning come from the existing marketing layout and brand baseline. The detector’s placeholder contrast finding disappeared after a build and an explicit higher-contrast placeholder color.

This is limited browser verification, not a claim that every state or interaction was exercised.

## Frontend Build

`npm run build` passed after the Blade changes. No JavaScript or CSS source was edited and no dependency was installed; the generated `public/build` artifacts are ignored by Git.

## Dependencies

**NONE added.** No frontend package or backend dependency changed.

## Composer Security Status

`composer audit --locked --no-interaction` reports **9 advisories affecting 5 locked packages**: `filament/filament`, `league/commonmark`, `livewire/livewire`, `phpoffice/phpspreadsheet`, and `symfony/http-foundation`. Composer files were not changed by Task 17; the advisories require a separate dependency review.

## CMS Regression

`PublicCmsTest` and `CmsPublicationRulesTest` pass. The existing generic CMS catch-all remains last in `routes/web.php`. In the broader marketing check, two legacy `MarketingSiteTest` expectations fail as noted above; this report does not attribute them to the new routes.

## Platform / Tenant Boundaries

`LtsPanelSeparationTest` and `PlatformTenantAuthorizationTest` passed. New pages are public GET routes; no Platform/Tenant roles, user tables, permissions, or middleware were changed. The SSB notification-template failure in the broader cross-surface run is unrelated and remains unchanged.

## Known Risks

- Populated detail states and keyboard interaction were not browser-scanned; source-level checks and server-rendered feature tests cover those paths.
- Nine advisories are present in the locked dependency graph; no unrelated package update was attempted.
- The three older cross-surface test failures listed above remain unresolved.
- Regional boundaries and historical competition data follow the current Task 05/08 domain state; no new historical data policy or data migration was introduced.

## Files Changed

- `routes/web.php`
- `app/Models/Competition.php`
- `app/Models/CompetitionCategory.php`
- `app/Models/CompetitionMatch.php`
- `app/Http/Controllers/PublicCompetitionController.php`
- `app/Http/Controllers/PublicMatchController.php`
- `app/Http/Controllers/PublicClubController.php`
- `app/Services/PublicCompetitionReadService.php`
- `app/Services/PublicMatchReadService.php`
- `app/Services/PublicClubReadService.php`
- `resources/views/components/marketing/header.blade.php`
- `resources/views/components/marketing/footer.blade.php`
- `resources/views/components/football/` (status badge, competition, match, and club cards)
- `resources/views/competitions/` (index, shared detail shell, and tab partials)
- `resources/views/matches/` (index and detail)
- `resources/views/clubs/` (index and detail)
- `tests/Feature/PublicCompetitionExperienceTest.php`
- `docs/implementation/TASK-17-LTS-PUBLIC-COMPETITION-EXPERIENCE.md`

No CSS/JS, migration, Composer, or unrelated existing source file was changed for Task 17.

## Input for Task 18

Task 18 can build the Match Monitor on the current `/matches/{uuid}` page and public match cards. It owns the decision on provisional live score display, event timeline, and any polling or realtime behavior. Task 17 added no live update infrastructure.

## Commit / Push

**NONE**

Task 17 is complete. Task 18 has not started.
