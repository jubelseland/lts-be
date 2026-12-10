# TASK 07 — Public CMS & Website Integration

**Date:** 27 October 2026 (Asia/Bangkok)  
**Result:** PASS WITH RISKS  
**Scope:** Public read paths and website integration for Task 06 CMS content. No Task 08 sports-domain implementation.

## Objective

Connect LTS-owned CMS content to public news, generic editorial pages, homepage banners/news/gallery/sponsors, SEO metadata, and gallery pages while preserving the existing public brand and the separate Platform and Tenant/SSB contexts.

## Skills Used

- `laravel-specialist`
- `reverse-engineer-anything` (source-first review; no binary reverse engineering)
- `ui-ux-pro-max`
- `web-design-guidelines`
- `security-and-hardening`
- `test-driven-development`
- `verification-before-completion`
- `codebase-memory`

## Existing Public Architecture

- Public pages use Laravel web routes, `HomeController`, Blade views, and the marketing layout at `resources/views/layouts/marketing.blade.php`.
- The existing Plus Jakarta Sans typography, blue/red Liga TopSkor palette, marketing header/footer, and homepage composition remain the visual baseline. The Task 07 views reuse the marketing layout and its existing Vite assets; no frontend dependency or new asset framework was added.
- Academy public detail at `/ssb/{slug}`, Tenant/SSB content, `/app`, Platform, and LTS panel authorization remain separate. CMS public reads are guest web routes; CMS administration remains under `/lts/cms/*` with existing LTS permissions.
- Public news now reads published CMS records. The only static legacy path is an exact-slug compatibility fallback for three reviewed historical article records, documented below.

## Legacy Content Migration

- Reviewed the three records in `app/Support/NewsArticles.php`, their slugs, dates, authors, images, related content, and rich metadata. The schema has no lossless mapping for several legacy fields (including stats, takeaways, tags, and structured sections); no author mapping to `LtsUser` or image-rights evidence was available.
- No import was run and no author, category, media, or ownership data was guessed. This avoids a destructive or misleading import into an unknown database.
- CMS records are authoritative for `/news`, categories, homepage News, and any slug already owned by CMS. An unpublished CMS record cannot fall through to static content. For a CMS-missing slug, only the exact known legacy slug resolves through the temporary static compatibility path. Unknown slugs return 404; the old partial-slug-to-first-article behavior was removed.
- This fallback is temporary migration debt. Before removing it, editorial owners must review legacy fields, attribution, category mapping, and image rights, then approve a controlled import and verify each resulting CMS article. `NewsArticles` should then be removable after route compatibility is proven.
- The old homepage tournament section was removed because its event/slot/status claims had no verified CMS or competition source. No fake competition records were added. Existing SSB marketing content and `/ssb/{slug}` were preserved.

## Public Routes

| Route | Behavior |
|---|---|
| `/news` | Paginated published CMS news index |
| `/news/category/{slug}` | Active category and its published CMS news |
| `/news/{slug}` | Published CMS detail; exact legacy article fallback only when no CMS slug exists |
| `/berita/{slug}` | Permanent redirect to canonical `/news/{slug}` for a published CMS article or known exact legacy slug; otherwise 404 |
| `/gallery` | Paginated published galleries with usable item media |
| `/gallery/{slug}` | Published gallery detail and available image items |
| `/{slug}` | Published generic CMS page, with product/reserved paths rejected |

Specific routes are registered before the generic one-segment CMS resolver. `about` and `contact` were removed from the reserved slug list because there is no conflicting explicit route; product and panel prefixes remain reserved. `/lts` continues to resolve to the LTS panel/login rather than the CMS resolver.

## News

- The public index and category use `NewsArticle::published()`, the active category list, canonical ordering by publication time/creation time, and nine records per page.
- Article details eager-load category, author, and hero media, render excerpt/date/available attribution, and use the existing brand layout with a readable article column.
- The `/berita` alias redirects only for an eligible published CMS article or the three exact reviewed legacy records. Draft, archived, scheduled, and unknown articles do not leak.
- Homepage News shows at most three published CMS articles and links to `/news`. It no longer uses static articles as homepage feed content.

## `/berita` Compatibility

The named `news.legacy` route preserves old links with a 301 to `news.detail`. CMS publication status is checked before redirect. Known legacy articles redirect to their canonical `/news/{slug}` location. Unknown or unpublished slugs return 404.

## CMS Pages

`PublicCmsController::page()` resolves only published `Page` records, rejects reserved slugs, uses the CMS SEO helper, and renders body JSON through `CmsContentRenderer`. `about` and `contact` are now eligible CMS slugs. No Page content was seeded.

## Homepage Integration

- Visible CMS banners with image media: up to five, ordered by configured display order.
- Published CMS news: up to three, newest first.
- Published galleries: up to three with at least one gallery-item media record; gallery item collections are not loaded on the homepage.
- Visible sponsors with logo media: up to eight, ordered by display order.
- Empty collections hide their associated section. The no-banner state preserves the hero's top spacing and does not show empty carousel controls or invented promotions.
- Existing homepage layout and SSB marketing sections remain in place. Only the unverified static tournament section was removed.

## Banners

`Banner::visible()` is the source, requiring active schedule visibility and an image in the CMS `image` collection. The existing visual carousel was adapted rather than replaced with a generic admin-style widget. It has one-slide behavior, pause control, keyboard-visible focus, reduced-motion handling, and no rendered controls when there are no banners. CTA destinations pass the output-time `CmsPublicUrl` HTTP(S)/relative URL policy.

## Galleries

`/gallery` shows published galleries that have gallery-item media. `/gallery/{slug}` renders the published gallery and only items with usable media. Images include alt text and intrinsic dimensions, and non-priority images are lazy loaded. Homepage preview stays limited and does not query the entire image collection for each gallery.

## Sponsors

The homepage displays only visible Sponsor records that have logo media. Names and CMS alt text are escaped; optional external links pass the same safe URL policy and use `rel="noopener noreferrer"` when opened in a new tab. An empty sponsor list omits the section.

## SEO / Canonical

- `CmsSeoMetadata` supplies record title and excerpt fallbacks. News and pages set per-record title/description and canonical URL; article metadata also marks `og:type=article` and emits a CMS hero image when available.
- Index, category, and gallery routes provide stable canonical URLs and page-specific descriptions. The marketing layout also provides site-wide Open Graph defaults.
- Dynamic metadata uses Blade's escaped section output once. A regression test checks script-like metadata remains escaped without double encoding.

## Rich Content Security

- CMS TipTap JSON is rendered only through `CmsContentRenderer` / Filament's `RichContentRenderer`; public templates print the resulting `Htmlable` renderer output and do not mark editor input as raw HTML.
- Normal text, titles, categories, captions, excerpts, alt text, and metadata remain Blade escaped.
- `CmsPublicUrl` accepts relative paths and absolute HTTP(S) URLs, and rejects protocol-relative URLs, backslashes/control or whitespace characters, unsupported schemes, and user-info URLs. It is applied when rendering banner CTAs and sponsor links.
- Only the named CMS media collections are exposed. Tenant private media and Tenant `HomeBanner` content are not queried by these public CMS integrations.

## UI / UX

- Public news, CMS pages, and galleries retain the existing marketing header/footer, brand typography/colors, and existing Vite pipeline.
- News cards, gallery previews, and sponsors use content-driven empty behavior. Article body width is constrained for reading; titles use balanced wrapping and text blocks break safely.
- Navigation labels now link to public News and Gallery rather than the removed unverified tournament section.
- Existing visual tokens were reused; no CSS source, Blade-wide redesign, or new frontend library was introduced. Task 07 did not modify LTS admin resources or the `/lts` visual shell.

## Responsive / Accessibility

- Existing responsive Tailwind breakpoints and gutters are reused. Cards and article media scale to available width; CMS body content uses `break-words` and responsive type sizing.
- Images have alt text fallbacks and intrinsic width/height; feed/gallery images use lazy loading where appropriate. The article hero receives high fetch priority.
- Banner controls have visible labels/focus states, at least 44px interaction sizing, and a reduced-motion path that disables auto-advance. Single/empty banner states avoid confusing controls.
- Source review and responsive 375px browser capture were attempted. Actual visual confirmation was blocked because the configured local PostgreSQL database does not have the Task 06 `news_articles` table yet; see Browser and PostgreSQL sections.

## Browser Verification

- Used the already available REA Playwright browser scenario with Chromium 156 at a 375×812 viewport, Indonesian locale, and reduced motion. No browser or Playwright package was installed.
- Navigating to `http://liga-top-skor.test/news` returned HTTP 500 from the current local site because PostgreSQL reported `relation "news_articles" does not exist`. The exception points to the public CMS pagination query. Therefore this run verifies the environment failure only; it does not count as a successful rendered-page or visual acceptance check.
- No database migration was run against that configured database because it was not established as a safe dedicated test database. The route behavior and view output are covered by in-memory SQLite feature tests.

## Database Changes

Task 07 added no migrations, tables, columns, seed data, or database mutations. It consumes the Task 06 CMS schema: `news_articles`, `news_categories`, `pages`, `banners`, `galleries`, `gallery_items`, `sponsors`, and the existing Media Library table. No LTS CMS content was seeded. The local configured database currently lacks `news_articles`; applying the existing Task 06 migrations in a reviewed safe environment remains a prerequisite to serving these routes there.

## PostgreSQL Verification

**POSTGRESQL RUNTIME VERIFICATION = NOT PERFORMED.** The configured connection reports PostgreSQL, but the database was not confirmed as a dedicated safe test database. Browser observation confirms the CMS table is absent. No migration or write query was issued. SQLite feature tests do not establish PostgreSQL migration compatibility.

## Dependencies Added

**NONE.** Task 07 used existing Laravel, Filament renderer, Media Library, Blade, and Vite dependencies. `composer.json` and `composer.lock` were not changed for Task 07.

## Tests

- `tests/Feature/PublicCmsTest.php`: **10 passed, 66 assertions**.
- `tests/Feature/CmsPublicationRulesTest.php`: **29 passed, 62 assertions**.
- `tests/Feature/LtsAuthorizationTest.php` and `tests/Feature/LtsRegionAuthorizationTest.php`: **24 passed, 96 assertions**.
- `tests/Feature/LtsRegionZoneTest.php`, `tests/Feature/AdministrativeRegionProviderTest.php`, and `tests/Feature/LtsRegionFilamentTest.php`: **9 passed, 42 assertions**.
- Focused LTS panel separation cases: **5 passed, 15 assertions**.
- Combined public CMS/CMS publication/LTS authorization/panel/region/provider run: **69 passed, 2 failed, 264 assertions**. Both failures are existing unrelated regressions: Platform sidebar group/item icon conflict and a test expecting `/app/login` to return 200 although the route returns 404. The Task 04/06 reports document these; no Platform/Tenant code was changed for Task 07.
- `npm run build`: passed. No CSS or JavaScript source was changed.
- `vendor/bin/pint --format agent` was run on the Task 07 PHP controller, related changed support/rule code, and Task 07 tests; it completed successfully.
- `git diff --check`: whitespace verification result recorded after final report creation.

## Composer / Security Status

- No Task 07 dependency or lockfile changes were made.
- `composer audit --locked` reports five advisories across four already-locked packages: `filament/filament` (medium), `league/commonmark` (medium and high), `livewire/livewire` (medium), and `symfony/http-foundation` (severity not reported by Composer). Task 06 recorded the same five advisories before Task 07; this task did not introduce or update those packages.
- Public rich content uses the installed Filament renderer. The existing `league/commonmark` advisory remains a dependency risk documented for separate remediation; no alternate raw-Markdown renderer was introduced.

## Platform Regression

No Platform routes, resources, permissions, or authorization changed. The focused combined run still shows the known `/platform` 500 caused by an icon on navigation group `Operasional Platform` and icons on one or more group items. This is the same Task 04/06 failure and is outside Task 07.

## LTS Admin Regression

CMS public routes do not register CMS resources outside `/lts/cms/*`, and no LTS authorization code was changed. The LTS panel separation checks pass 5/5; the combined authorization tests pass 24/24. `/lts` is not captured by the generic CMS page resolver.

## Tenant / SSB Regression

No Tenant routes, models, private media policy, authorization, or SSB detail behavior were changed. `/ssb/{slug}` remains registered to `HomeController::showSsb`. The existing test assumption that `/app/login` is available still receives 404; it was not fixed as part of this task.

## Legacy Content Remaining

Three old static article records remain in `app/Support/NewsArticles.php` as an exact-known-slug fallback for `/news/{slug}` and `/berita/{slug}` only when no CMS row owns that slug. Their structured legacy fields and media rights still need editorial review and an approved import. The old tournament Blade component remains in source but is no longer included on the homepage. Static SSB academy marketing content remains unchanged and outside this CMS migration.

## Known Risks

- The current local database lacks Task 06 CMS tables, so public CMS routes return 500 until the existing additive CMS migrations are applied in a safe, reviewed environment.
- PostgreSQL runtime migration behavior remains unverified; SQLite tests are not proof of PostgreSQL compatibility.
- The historical news fallback remains temporary until all three records are reviewed/imported and redirects are verified against the resulting CMS rows.
- Legacy image rights/attribution and missing CMS-equivalent metadata require editorial decisions; no content was fabricated to fill those gaps.
- Five pre-existing Composer advisories remain in the lockfile.
- Platform navigation and `/app/login` regression failures remain from earlier tasks.

## Files Changed

Task 07 application/test files:

- `app/Http/Controllers/PublicCmsController.php` (new)
- `app/Http/Controllers/HomeController.php`
- `app/Rules/ReservedCmsPageSlug.php`
- `app/Support/CmsPublicUrl.php` (new)
- `app/Support/NewsArticles.php`
- `routes/web.php`
- `resources/views/layouts/marketing.blade.php`
- `resources/views/landing.blade.php`
- `resources/views/news-detail.blade.php`
- `resources/views/components/marketing/banner-slider.blade.php`
- `resources/views/components/marketing/footer.blade.php`
- `resources/views/components/marketing/header.blade.php`
- `resources/views/components/marketing/news-section.blade.php`
- `resources/views/components/marketing/news-card.blade.php` (new)
- `resources/views/components/marketing/gallery-section.blade.php` (new)
- `resources/views/components/marketing/sponsors-section.blade.php` (new)
- `resources/views/news/index.blade.php` (new)
- `resources/views/news/show.blade.php` (new)
- `resources/views/cms-page.blade.php` (new)
- `resources/views/gallery/index.blade.php` (new)
- `resources/views/gallery/show.blade.php` (new)
- `tests/Feature/PublicCmsTest.php` (new)
- `tests/Feature/CmsPublicationRulesTest.php`
- `docs/implementation/TASK-07-LTS-PUBLIC-CMS.md` (this report)

No Task 07 change was made to Composer manifests, database migrations, CSS/JS source, Platform/Tenant access control, or production data.

## Input for Task 08

- News CMS public reads, category filtering, gallery pages, generic Pages, SEO metadata, media rendering, and public route ownership are now established.
- The three legacy news records need an editorially approved migration/import before the exact static fallback can be removed.
- Task 06 CMS migrations must be checked/applied in a dedicated safe PostgreSQL environment before deployment.
- Future sports-domain routes should reserve their prefixes before adding generic CMS Page slugs and retain the existing route ordering discipline.
- Public Competition, Match, Club, Team, and standings content was not created and must come from its own authorized domain models in a later task.

## Commit / Push

NONE
