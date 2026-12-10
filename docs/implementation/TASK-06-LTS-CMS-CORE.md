# TASK 06 — LTS CMS Core, Editorial Workflow & Media Management

**Date:** 27 October 2026 (Asia/Bangkok)  
**Result:** PASS WITH RISKS  
**Scope:** Central LTS CMS administration and storage foundation. No public CMS routes or rendering migration, no Platform/Tenant changes, and no future competition/club modules.

## Objective

Implement LTS-owned news categories, articles, pages, banners, galleries/items, and sponsors with publication scheduling, archival, permission checks, reserved page slugs, and controlled public-disk image uploads. The public website continues to use its existing static content until the separately scoped public CMS task.

## Existing Public Content and Migration Inputs

- Public news remains provided by `app/Support/NewsArticles.php` and `HomeController::showNews()` in `app/Http/Controllers/HomeController.php`. The current `/news/{slug}` and `/berita/{slug}` routes and their existing static article payloads were not changed or copied into database records.
- The existing marketing banner remains in `resources/views/components/marketing/banner-slider.blade.php`. The Tenant/SSB `HomeBanner` resource/model is separate academy-owned content and remains untouched.
- Task 07 must review article attribution, image rights, existing slugs, previous/next links, and redirects before importing the legacy articles. No automatic migration or mapping was performed.

## Boundaries

- CMS resources are explicitly registered only with `LtsPanelProvider` and live under `/lts/cms/*`. The registered resources are news categories, news articles, pages, banners, galleries, and sponsors. Gallery items are managed through the Gallery relation manager; they do not have a standalone resource.
- The resources use the existing LTS guard, `LtsUser`, `LtsResource`, and Task 04 permission catalog. They do not use Platform or Tenant authorization.
- No public API, public route, Blade view, or frontend asset was added or modified. No business content was seeded.

## Data Model and Database Changes

The additive migration `database/migrations/2026_10_26_184459_create_lts_cms_tables.php` creates:

| Table | Purpose |
|---|---|
| `news_categories` | Editable, deactivatable article categories with unique slug. |
| `news_articles` | LTS-authored article, primary category, excerpt, TipTap JSON, status, scheduled publication, hero alt text, and SEO metadata. Author is a nullable restricted FK to `lts_users`, set null if that LTS account is removed. |
| `pages` | Generic editorial page with unique slug, TipTap JSON, status, publication time, and SEO metadata. |
| `banners` | Image, alt text, CTA, ordering, activation, and optional start/end schedule. |
| `galleries` | Editorial gallery with unique slug, optional description/cover, status, and publication time. |
| `gallery_items` | Ordered gallery image metadata and caption. Items belong to a gallery with restrictive parent deletion. |
| `sponsors` | Sponsor name, optional website/description/alt text, logo, ordering, activation, and schedule. |

All LTS CMS content IDs are UUIDs. CMS entities use timestamps; no soft-delete or destructive CMS resource action was added. Draft, published, archived, active, inactive, and scheduled states provide retention and visibility controls. Category and gallery-parent foreign keys restrict deletion.

`database/migrations/2026_10_26_184624_create_media_table.php` adds the Spatie Media Library table shape with UUID morph keys (`uuidMorphs('model')`) so it can reference UUID LTS content models. No previous migration-defined `media` table was found. The media migration runs after the CMS tables and is additive.

## Editorial Workflow and Slugs

- `CmsPublicationStatus` defines draft, published, and archived states. A published row with a future `published_at` is displayed as **Terjadwal** in admin tables. `HasCmsPublication::scopePublished()` returns only published rows whose `published_at` is set and is not in the future.
- `CmsEditorialWorkflow` checks the matching LTS manage permission and server-side publication requirements. News requires a non-empty TipTap document and active category; pages require non-empty TipTap content; galleries require at least one gallery item with actual Media Library media. Publishing preserves a future `published_at`, or fills a missing date with now. Archive retains the record.
- Article/page/gallery status is changed through the workflow actions; forms do not expose arbitrary direct status changes. Published slugs are locked in the form. New slugs use `CmsSlugGenerator`, unique database constraints, and lowercase hyphenated validation.
- `ReservedCmsPageSlug` prevents generic pages from taking current or reserved product paths: `news`, `berita`, `competitions`, `competition`, `matches`, `match`, `clubs`, `club`, `gallery`, `about`, `contact`, `lts`, `platform`, `app`, `ssb`, `api`, `storage`, `login`, `login-redirect`, `firebase-messaging-sw`, and `sitemap`.
- `CmsSeoMetadata` defines the future fallback contract: custom SEO title then content title; custom SEO description then editor-controlled excerpt. It does not generate content.
- Banner and sponsor `visible()` scopes require active state and an inclusive current time within optional start/end bounds. Admin forms reject end dates earlier than start dates.

## Permissions

No permission keys or role bundles were added or modified. Resource view and mutation use existing permissions:

| Resource | View | Manage |
|---|---|---|
| News categories and articles | `cms.view` | `cms.news.manage` |
| Pages | `cms.view` | `cms.pages.manage` |
| Banners | `cms.view` | `cms.banners.manage` |
| Galleries and gallery items | `cms.view` | `cms.galleries.manage` |
| Sponsors | `cms.view` | `cms.sponsors.manage` |

The existing LTS resource authorization base allows a manage permission to see its own resource list and rejects record mutations without the matching permission. Gallery item edits are read-only without `cms.galleries.manage`. The CMS view-only permission can see list pages but cannot open create pages. No role-name checks were added to CMS resources.

## Media Handling

- Media uploads use the already-installed Filament Spatie Media Library plugin and `spatie/laravel-medialibrary` 11.23.7. No dependency was added.
- Collections: `hero` (news article), `image` (banner), `cover` (gallery), `media` (gallery item), and `logo` (sponsor); each is single-file.
- `CmsMediaPolicy` sets the explicit `public` disk, a 5,120 KB maximum, and JPEG/PNG/WebP MIME types. SVG and GIF are excluded. No arbitrary rich-text file attachment is enabled.
- Original uploads are retained; no CMS conversion or destructive image optimization is configured. Alt text is required for banners and gallery items; article hero and sponsor alt text remain editable metadata.
- `CmsContentRenderer` delegates TipTap JSON to Filament's `RichContentRenderer` for sanitized HTML output. The renderer is an application helper for the future public rendering task; no view currently consumes CMS content.

## UI Resources

The resources use the existing LTS Filament panel theme and existing forms/tables/actions. They share the `CMS` navigation group. List empty states are truthful; no sample categories, pages, banners, galleries, or sponsors are seeded. Categories and promotional records are deactivated rather than deleted. Articles, pages, and galleries are archived rather than deleted. Gallery items are maintained inline from the gallery editor with order, caption, and alt text.

## Tests and Verification

- `php artisan test --compact tests/Feature/CmsPublicationRulesTest.php` — **29 passed, 62 assertions**. Covers DB slug uniqueness, SEO fallbacks, publication scopes/scheduling, reserved slugs, workflow permissions and requirements, visibility windows, upload policy, LTS-only routes, create-form rendering, gallery editor rendering, author assignment, and read-only CMS list access.
- `php artisan test --compact tests/Feature/LtsAuthorizationTest.php` — **18 passed, 85 assertions**.
- Task 05 regression suites: Administrative Region Provider, LTS Region/Zone, and LTS Region Filament — **9 passed, 42 assertions**.
- Targeted PHPStan analysis over CMS models, workflow, helpers, and Filament resources — **no errors**. Pint was run on Task 06 PHP files.
- `php artisan route:list --path=lts --except-vendor` — CMS routes appear under `/lts/cms/*`; no CMS resource was registered with `/platform` or `/app`.
- Feature tests use the repository's in-memory SQLite configuration and execute migrations there. **POSTGRESQL RUNTIME VERIFICATION = NOT PERFORMED**; no migration was run against the local PostgreSQL database.
- `git diff --check` completed without whitespace errors (Git reported existing CRLF conversion warnings for unrelated dirty files).
- Platform regression tests still report the Task 04 documented Platform navigation group/item icon conflict. The Tenant regression still reports the previously documented missing `/app/login` route assumption. Neither issue was changed by Task 06.

## Composer and Security Audit

No Composer dependency or lockfile change was made for Task 06. The existing lockfile contains Filament 5.7.8, the Filament Media Library plugin 5.7.8, and Spatie Media Library 11.23.7. `composer audit --locked` reports five advisories affecting four already-locked packages: Filament, `league/commonmark`, Livewire, and `symfony/http-foundation`. The CMS task did not introduce or update those packages; the advisories remain an existing dependency risk to handle separately.

## Existing Tenant Location Compatibility

Tenant `HomeBanner`, Tenant locations, and existing text-based addresses were not modified or migrated. The LTS CMS uses a separate `Banner` model and its own Media Library records. No fuzzy matching, static content import, or shared-tenant data conversion occurred.

## Known Risks and Limitations

- The CMS database migrations have not been executed against PostgreSQL in this task; production migration behavior must be checked in a safe PostgreSQL environment before deployment.
- `composer audit --locked` found five existing advisories, including high severity for `league/commonmark`; dependency remediation is outside this CMS implementation and must not be obscured.
- Existing public pages still read static data. CMS content is not visible publicly until Task 07 designs and implements the reviewed public read paths, route aliases, SEO output, and any legacy import.
- Upload policy accepts only the three raster MIME types and preserves originals; image conversions, CDN strategy, and storage retention operations remain future operational decisions.

## Inputs for Task 07

1. Review/approve the legacy news import, attribution, rights, and preservation of `/news/{slug}` and `/berita/{slug}` behavior.
2. Decide public read models and route behavior for News Index/Detail, Home, pages, banners, galleries, and sponsors without introducing route shadowing.
3. Render stored TipTap JSON only through the safe content renderer and resolve SEO title/description fallbacks from record title/excerpt.
4. Define media URL/cache behavior for the public site and verify migrations against PostgreSQL before deployment.
5. Keep the current Tenant/SSB content and Platform panel boundaries intact.

## Commit / Push

NONE
